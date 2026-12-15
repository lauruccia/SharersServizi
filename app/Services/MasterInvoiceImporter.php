<?php

namespace App\Services;

use App\Models\Dealer;
use App\Models\MasterInvoiceImport;
use App\Models\ProductionRow;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use PhpOffice\PhpSpreadsheet\IOFactory;
use RuntimeException;

/**
 * Import dell'invito a fatturare di Optima a Effepi (formato "Effepi Telefonia.xlsx", ottobre 2026):
 * DEALER, IdGruppo, IdCtr, DataStipula, IdClt, RagioneSociale, Bus_Con, TipoCtr, # SIM, Totale a Ctr, Note.
 * Le righe negative sono storni (Disdetta Cliente, Switch Prevalente...) e restano negative.
 */
class MasterInvoiceImporter
{
    public const REQUIRED = ['DEALER', 'IdCtr', 'TipoCtr', 'Totale a Ctr'];

    /**
     * Ogni riga va nel mese della sua DataStipula (la data che fa fede, come nel ReportDealer):
     * un invito con contratti di settembre e ottobre li distribuisce da solo nei due mesi.
     * Le righe già caricate con un invito precedente (stesso contratto, tipo, importo e nota) si saltano,
     * così ricaricare lo stesso file o un invito che si sovrappone non raddoppia il fatturato.
     * Il mese dell'import è solo informativo: il più recente tra le DataStipula, se non indicato.
     */
    public function import(string $path, string $filename, ?Carbon $month, User $user): MasterInvoiceImport
    {
        $rows = $this->read($path);
        if (! $rows) {
            throw new RuntimeException('Il file non contiene righe.');
        }
        $latest = collect($rows)->pluck('signed_at')->filter()->max();
        $month = ($month ?? ($latest ? Carbon::parse($latest) : now()->subMonth()))->copy()->startOfMonth();

        return DB::transaction(function () use ($rows, $filename, $month, $user) {
            // Righe già presenti, contate per chiave: una riga uguale nel file nuovo consuma un'occorrenza.
            $existing = [];
            DB::table('master_invoice_rows')
                ->whereIn('contract_id', array_values(array_unique(array_filter(array_column($rows, 'contract_id')))))
                ->get()->each(function ($r) use (&$existing) {
                    $key = self::key((array) $r);
                    $existing[$key] = ($existing[$key] ?? 0) + 1;
                });

            // Dealer: prima dal contratto già importato col ReportDealer, poi dal nome.
            $byContract = ProductionRow::query()->whereIn('contract_id', array_filter(array_column($rows, 'contract_id')))
                ->pluck('dealer_id', 'contract_id');
            $byName = Dealer::query()->get(['id', 'business_name'])
                ->mapWithKeys(fn ($d) => [Str::lower(trim($d->business_name)) => $d->id]);

            $total = 0;
            $skipped = 0;
            $undated = 0;
            $insert = [];
            foreach ($rows as $r) {
                $key = self::key($r);
                if (($existing[$key] ?? 0) > 0) {
                    $existing[$key]--;
                    $skipped++;

                    continue;
                }
                $undated += $r['signed_at'] ? 0 : 1;
                [$type, $consumer] = ProductionImporter::classifyService($r['contract_type']);
                $insert[] = $r + [
                    'month' => $r['signed_at'] ? Carbon::parse($r['signed_at'])->startOfMonth()->toDateString() : $month->toDateString(),
                    'dealer_id' => $byContract[$r['contract_id']] ?? $byName[Str::lower($r['dealer_name'])] ?? null,
                    'service_type' => in_array($type, ['sim', 'luce', 'gas', 'fibra'], true) ? $type : 'altro',
                    'is_consumer' => $r['is_consumer'] ?? $consumer,
                ];
                $total += $r['amount_cents'];
            }
            if (! $insert) {
                throw new RuntimeException('Tutte le '.$skipped.' righe del file erano già state caricate: nessuna modifica.');
            }

            $import = MasterInvoiceImport::query()->create([
                'month' => $month->toDateString(), 'filename' => $filename, 'user_id' => $user->id,
                'rows_count' => count($insert), 'total_cents' => $total,
            ]);
            foreach (array_chunk($insert, 500) as $chunk) {
                DB::table('master_invoice_rows')->insert(array_map(fn ($row) => $row + ['master_invoice_import_id' => $import->id], $chunk));
            }
            $import->skipped = $skipped;
            $import->undated = $undated;

            return $import;
        });
    }

    /** Chiave per riconoscere una riga già caricata: contratto, tipo, data, importo e nota (gli storni hanno nota e segno diversi). */
    public static function key(array $row): string
    {
        return implode('|', [
            $row['contract_id'] ?? '', Str::upper((string) ($row['contract_type'] ?? '')),
            substr((string) ($row['signed_at'] ?? ''), 0, 10), (int) ($row['amount_cents'] ?? 0),
            Str::lower(trim((string) ($row['note'] ?? ''))),
        ]);
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function read(string $path): array
    {
        try {
            $reader = IOFactory::createReaderForFile($path);
            $reader->setReadDataOnly(true);
            $grid = $reader->load($path)->getActiveSheet()->toArray(null, true, false, false);
        } catch (\Throwable $e) {
            throw new RuntimeException('Il file non è un foglio Excel/CSV leggibile ('.$e->getMessage().').');
        }

        $header = array_map(fn ($h) => trim((string) $h), array_shift($grid) ?? []);
        $col = array_flip($header);
        $missing = array_values(array_diff(self::REQUIRED, $header));
        if ($missing) {
            throw new RuntimeException('Non sembra un invito a fatturare Optima → Effepi: mancano le colonne '.implode(', ', $missing).'.');
        }
        $get = fn (array $line, string $name) => isset($col[$name]) ? $line[$col[$name]] ?? null : null;

        $rows = [];
        foreach ($grid as $line) {
            $dealer = trim((string) $get($line, 'DEALER'));
            $amount = $get($line, 'Totale a Ctr');
            if ($dealer === '' && ($amount === null || $amount === '')) {
                continue;
            }
            $segment = strtoupper(trim((string) $get($line, 'Bus_Con')));
            $rows[] = [
                'dealer_name' => $dealer !== '' ? $dealer : 'Senza dealer',
                'group_id' => self::text($get($line, 'IdGruppo')),
                'contract_id' => self::text($get($line, 'IdCtr')),
                'signed_at' => ReportDealerReader::parseDate($get($line, 'DataStipula'))?->toDateString(),
                'customer_id' => self::text($get($line, 'IdClt')),
                'customer_name' => self::text($get($line, 'RagioneSociale')),
                'is_consumer' => $segment === '' ? null : $segment !== 'BUSINESS',
                'contract_type' => self::text($get($line, 'TipoCtr')) ?? '',
                'sims' => max(0, (int) $get($line, '# SIM')),
                'amount_cents' => self::cents($amount),
                'note' => self::text($get($line, 'Note')),
            ];
        }

        return $rows;
    }

    /** "5.60 €", "1.234,50 €", "-15,00", 5.6 → centesimi. */
    public static function cents(mixed $value): int
    {
        if (is_int($value) || is_float($value)) {
            return (int) round($value * 100);
        }
        $text = preg_replace('/[^\d,.\-]/', '', (string) $value);
        if ($text === '' || $text === '-') {
            return 0;
        }
        $comma = strrpos($text, ',');
        $dot = strrpos($text, '.');
        if ($comma !== false && ($dot === false || $comma > $dot)) {
            $text = str_replace(['.', ','], ['', '.'], $text); // 1.234,50
        } else {
            $text = str_replace(',', '', $text); // 1,234.50 o 5.60
        }

        return (int) round((float) $text * 100);
    }

    private static function text(mixed $value): ?string
    {
        if ($value === null) {
            return null;
        }
        if (is_float($value) && floor($value) === $value) {
            $value = (int) $value;
        }
        $text = trim((string) $value);

        return $text === '' ? null : $text;
    }
}
