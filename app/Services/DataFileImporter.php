<?php

namespace App\Services;

use App\Models\DataImport;
use App\Models\Dealer;
use App\Models\FidelityCard;
use App\Models\FidelityMovement;
use App\Models\Setting;
use App\Models\SharersPurchase;
use App\Models\SharersSite;
use App\Models\SharersSiteOrder;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Import di acquisti Sharers, Fidelity Card e movimenti punti da Excel o CSV, con le colonne scelte dal back office
 * (Effepi non ha ancora indicato il formato dei file). Le colonne scelte si ricordano per il file successivo.
 * Ricaricare lo stesso file non raddoppia i dati.
 */
class DataFileImporter
{
    /** Tipo di file => pagina, titolo, colonne (etichetta, obbligatoria). */
    public const KINDS = [
        'sharers' => ['area' => 'sharers', 'title' => 'Acquisti dei dealer su Sharers', 'fields' => [
            'dealer' => ['Dealer (nome del negozio)', true],
            'date' => ['Data dell\'acquisto', true],
            'amount' => ['Importo', true],
            'shipping' => ['Spese di trasporto comprese nell\'importo (si tolgono)', false],
            'reference' => ['Numero ordine o fattura', false],
        ]],
        'sharers-siti' => ['area' => 'sharers', 'title' => 'Clienti che hanno aderito, con il loro sito', 'fields' => [
            'customer' => ['Cliente', true],
            'site' => ['Sito', true],
            'date' => ['Data di adesione', false],
            'subscribers' => ['Iscritti al sito', false],
        ]],
        'sharers-ordini-siti' => ['area' => 'sharers', 'title' => 'Ordini prodotti dai siti', 'fields' => [
            'site' => ['Sito', true],
            'date' => ['Data dell\'ordine', true],
            'amount' => ['Importo', true],
            'reference' => ['Numero ordine', false],
        ]],
        'fidelity-carte' => ['area' => 'fidelity', 'title' => 'Fidelity Card vendute', 'fields' => [
            'dealer' => ['Negozio', true],
            'number' => ['Numero carta', true],
            'customer' => ['Cliente', false],
            'type' => ['Tipo (fisica o digitale)', false],
            'date' => ['Attivata il', false],
            'status' => ['Stato (attiva o no)', false],
        ]],
        'fidelity-movimenti' => ['area' => 'fidelity', 'title' => 'Punti emessi e riscattati', 'fields' => [
            'number' => ['Numero carta', true],
            'date' => ['Data del movimento', true],
            'issued' => ['Punti emessi', false],
            'redeemed' => ['Punti riscattati', false],
            'points' => ['Punti in una colonna sola (negativi = riscattati)', false],
            'reference' => ['Riferimento del movimento', false],
        ]],
    ];

    public function __construct(private readonly OperatorContractImporter $files) {}

    /** @return array<int, string> */
    public function headers(string $path): array
    {
        return $this->files->headers($path);
    }

    /** Colonne dell'ultimo file dello stesso tipo, ritrovate per nome. @return array<string, int> */
    public function savedMap(string $kind, array $headers): array
    {
        $saved = json_decode((string) Setting::get('data_import.'.$kind), true) ?: [];

        return array_filter(array_map(fn ($name) => ($i = array_search($name, $headers, true)) === false ? null : $i, $saved), fn ($i) => $i !== null);
    }

    /**
     * @param  array<string, ?int>  $map  campo => indice di colonna
     * @return array{import: DataImport, updated: int, unmatched: int, unknown_cards: int}
     */
    public function import(string $kind, string $path, string $filename, array $map, bool $vatIncluded, User $user): array
    {
        $grid = $this->files->grid($path);
        $header = array_map(fn ($h) => trim((string) $h), array_shift($grid) ?? []);
        $lines = array_map(fn (array $line) => array_map(fn ($i) => $i === null ? null : ($line[$i] ?? null), $map)
            + array_fill_keys(array_keys(self::KINDS[$kind]['fields']), null), $grid);

        return DB::transaction(function () use ($kind, $lines, $filename, $vatIncluded, $user, $map, $header) {
            $import = DataImport::query()->create(['kind' => $kind, 'filename' => Str::limit($filename, 250, ''), 'user_id' => $user->id]);
            $result = match ($kind) {
                'sharers' => $this->sharers($import, $lines, $vatIncluded),
                'sharers-siti' => $this->sites($import, $lines),
                'sharers-ordini-siti' => $this->siteOrders($import, $lines),
                'fidelity-carte' => $this->cards($import, $lines),
                'fidelity-movimenti' => $this->movements($import, $lines),
            } + ['updated' => 0, 'unmatched' => 0, 'unknown_cards' => 0];
            if (! $result['rows'] && ! $result['updated']) {
                throw new RuntimeException(match (true) {
                    $result['unknown_cards'] > 0 => 'Nessuna carta del file è nel portale: carica prima il file delle carte.',
                    $result['skipped'] > 0 => 'Le righe del file erano già state caricate: nessuna modifica.',
                    default => 'Nessuna riga valida: controlla le colonne scelte.',
                });
            }
            $import->update(['rows_count' => $result['rows'], 'skipped_count' => $result['skipped']]);
            Setting::put('data_import.'.$kind, json_encode(array_map(fn ($i) => $header[$i] ?? null, array_filter($map, fn ($i) => $i !== null)), JSON_UNESCAPED_UNICODE));

            return ['import' => $import] + $result;
        });
    }

    /** Un ordine con più righe diventa un acquisto solo; un numero d'ordine già caricato per lo stesso negozio si salta. */
    private function sharers(DataImport $import, array $lines, bool $vatIncluded): array
    {
        $dealers = $this->dealers();
        $rows = [];
        foreach ($lines as $n => $line) {
            $name = Str::limit(trim((string) $line['dealer']), 250, '');
            $date = ReportDealerReader::parseDate($line['date']);
            if ($name === '' || ! $date || trim((string) $line['amount']) === '') {
                continue;
            }
            $cents = self::taxable(MasterInvoiceImporter::cents($line['amount']) - MasterInvoiceImporter::cents($line['shipping']), $vatIncluded);
            $reference = Str::limit(self::text($line['reference']), 80, '');
            $key = $reference !== '' ? OperatorContractImporter::key($name).'|'.mb_strtolower($reference) : 'riga'.$n;
            if (isset($rows[$key])) {
                $rows[$key]['taxable_cents'] += $cents;

                continue;
            }
            $dealer = $dealers[OperatorContractImporter::key($name)] ?? null;
            $rows[$key] = ['data_import_id' => $import->id, 'dealer_id' => $dealer?->id, 'dealer_name' => $name, 'agent_id' => $dealer?->productsAgentId(),
                'purchased_at' => $date->toDateString(), 'reference' => $reference !== '' ? $reference : null, 'taxable_cents' => $cents, 'created_at' => now(), 'updated_at' => now()];
        }

        $sign = fn ($r) => OperatorContractImporter::key($r['dealer_name']).'|'.($r['reference'] !== null
            ? 'n'.mb_strtolower($r['reference']) : substr((string) $r['purchased_at'], 0, 10).'|'.$r['taxable_cents']);
        $existing = DB::table('sharers_purchases')->get(['dealer_name', 'reference', 'purchased_at', 'taxable_cents'])->countBy(fn ($r) => $sign((array) $r))->all();
        [$rows, $skipped] = $this->fresh(array_values($rows), $existing, $sign);
        foreach (array_chunk($rows, 500) as $chunk) {
            SharersPurchase::query()->insert($chunk);
        }
        foreach (collect($rows)->whereNotNull('dealer_id')->groupBy('dealer_id') as $id => $group) {
            // Chi compra è già rivenditore: se non era segnato, lo è dal primo acquisto.
            Dealer::query()->whereKey($id)->whereNull('sharers_since')->update(['sharers_since' => $group->min('purchased_at')]);
        }
        Dealer::activateLine('sharers', array_column($rows, 'dealer_id'));

        return ['rows' => count($rows), 'skipped' => $skipped, 'unmatched' => collect($rows)->whereNull('dealer_id')->pluck('dealer_name')->unique()->count()];
    }

    /** Un sito già presente si aggiorna con i dati nuovi del file (cliente, adesione, iscritti). */
    private function sites(DataImport $import, array $lines): array
    {
        $dealers = $this->dealers();
        $sites = SharersSite::query()->get()->keyBy('site');
        $rows = $updated = $skipped = 0;
        foreach ($lines as $line) {
            $site = SharersSite::normalize($line['site']);
            $name = Str::limit(trim((string) $line['customer']), 190, '');
            if ($site === '' || $name === '') {
                continue;
            }
            $data = array_filter([
                'customer_name' => $name,
                'dealer_id' => ($dealers[OperatorContractImporter::key($name)] ?? null)?->id,
                'joined_at' => ReportDealerReader::parseDate($line['date'])?->toDateString(),
                'subscribers' => trim((string) $line['subscribers']) === '' ? null : max(0, self::points($line['subscribers'])),
            ], fn ($v) => $v !== null);
            if ($existing = $sites->get($site)) {
                $changed = $existing->fill($data)->isDirty();
                $existing->save();
                $changed ? $updated++ : $skipped++;

                continue;
            }
            $sites->put($site, SharersSite::query()->create($data + ['site' => $site, 'data_import_id' => $import->id]));
            $rows++;
        }

        return ['rows' => $rows, 'updated' => $updated, 'skipped' => $skipped];
    }

    private function siteOrders(DataImport $import, array $lines): array
    {
        $rows = [];
        foreach ($lines as $line) {
            $site = SharersSite::normalize($line['site']);
            $date = ReportDealerReader::parseDate($line['date']);
            if ($site === '' || ! $date || trim((string) $line['amount']) === '') {
                continue;
            }
            $rows[] = ['data_import_id' => $import->id, 'site' => $site, 'ordered_at' => $date->toDateString(), 'number' => Str::limit(self::text($line['reference']), 80, '') ?: null,
                'amount_cents' => MasterInvoiceImporter::cents($line['amount']), 'created_at' => now(), 'updated_at' => now()];
        }
        $sign = fn ($r) => $r['site'].'|'.($r['number'] !== null ? 'n'.mb_strtolower($r['number']) : substr((string) $r['ordered_at'], 0, 10).'|'.$r['amount_cents']);
        $existing = DB::table('sharers_site_orders')->get(['site', 'ordered_at', 'number', 'amount_cents'])->countBy(fn ($r) => $sign((array) $r))->all();
        [$rows, $skipped] = $this->fresh($rows, $existing, $sign);
        foreach (array_chunk($rows, 500) as $chunk) {
            SharersSiteOrder::query()->insert($chunk);
        }

        return ['rows' => count($rows), 'skipped' => $skipped];
    }

    /** Una carta già presente si aggiorna con i dati nuovi del file (cliente, negozio, tipo, stato). */
    private function cards(DataImport $import, array $lines): array
    {
        $dealers = $this->dealers();
        $cards = FidelityCard::query()->get()->keyBy('number');
        $rows = $updated = $skipped = 0;
        foreach ($lines as $line) {
            $number = Str::limit(self::text($line['number']), 60, '');
            $name = Str::limit(trim((string) $line['dealer']), 250, '');
            if ($number === '' || $name === '') {
                continue;
            }
            $data = array_filter([
                'dealer_id' => ($dealers[OperatorContractImporter::key($name)] ?? null)?->id,
                'dealer_name' => $name,
                'customer_name' => Str::limit(trim((string) $line['customer']), 190, '') ?: null,
                'type' => trim((string) $line['type']) === '' ? null : self::cardType((string) $line['type']),
                'activated_at' => ReportDealerReader::parseDate($line['date'])?->toDateString(),
                'active' => trim((string) $line['status']) === '' ? null : self::isActive($line['status']),
            ], fn ($v) => $v !== null);
            if ($card = $cards->get($number)) {
                $changed = $card->fill($data)->isDirty();
                $card->save();
                $changed ? $updated++ : $skipped++;

                continue;
            }
            $cards->put($number, FidelityCard::query()->create($data + ['number' => $number, 'data_import_id' => $import->id, 'type' => 'fisica', 'active' => true]));
            $rows++;
        }

        return ['rows' => $rows, 'updated' => $updated, 'skipped' => $skipped,
            'unmatched' => $cards->whereNull('dealer_id')->pluck('dealer_name')->unique()->count()];
    }

    private function movements(DataImport $import, array $lines): array
    {
        $cards = FidelityCard::query()->pluck('id', 'number');
        $rows = [];
        $unknown = [];
        foreach ($lines as $line) {
            $number = self::text($line['number']);
            $date = ReportDealerReader::parseDate($line['date']);
            $points = self::points($line['points']);
            $issued = abs(self::points($line['issued'])) + max(0, $points);
            $redeemed = abs(self::points($line['redeemed'])) + max(0, -$points);
            if ($number === '' || ! $date || (! $issued && ! $redeemed)) {
                continue;
            }
            if (! isset($cards[$number])) {
                $unknown[$number] = true;

                continue;
            }
            $rows[] = ['data_import_id' => $import->id, 'fidelity_card_id' => $cards[$number], 'moved_at' => $date->toDateString(), 'issued' => $issued, 'redeemed' => $redeemed,
                'reference' => Str::limit(self::text($line['reference']), 80, '') ?: null, 'created_at' => now(), 'updated_at' => now()];
        }
        $sign = fn ($r) => implode('|', [$r['fidelity_card_id'], substr((string) $r['moved_at'], 0, 10), $r['issued'], $r['redeemed'], mb_strtolower((string) $r['reference'])]);
        $existing = DB::table('fidelity_movements')->get(['fidelity_card_id', 'moved_at', 'issued', 'redeemed', 'reference'])->countBy(fn ($r) => $sign((array) $r))->all();
        [$rows, $skipped] = $this->fresh($rows, $existing, $sign);
        foreach (array_chunk($rows, 500) as $chunk) {
            FidelityMovement::query()->insert($chunk);
        }

        return ['rows' => count($rows), 'skipped' => $skipped, 'unknown_cards' => count($unknown)];
    }

    /** Toglie le righe già presenti: una riga uguale nel file consuma un'occorrenza già caricata. */
    private function fresh(array $rows, array $existing, callable $sign): array
    {
        $new = [];
        foreach ($rows as $row) {
            $key = $sign($row);
            if (($existing[$key] ?? 0) > 0) {
                $existing[$key]--;
            } else {
                $new[] = $row;
            }
        }

        return [$new, count($rows) - count($new)];
    }

    /** @return array<string, Dealer> nome semplificato => dealer; i nomi uguali di due dealer non si abbinano da soli */
    private function dealers(): array
    {
        return Dealer::query()->get()->groupBy(fn (Dealer $d) => OperatorContractImporter::key($d->business_name))
            ->filter(fn ($g, $key) => $key !== '' && $g->count() === 1)->map->first()->all();
    }

    /** Imponibile: scorpora l'IVA se l'importo la comprende. */
    public static function taxable(int $cents, bool $vatIncluded): int
    {
        return $vatIncluded ? (int) round($cents / (1 + (float) config('effepi.invoicing.vat_rate', 22) / 100)) : $cents;
    }

    public static function cardType(string $value): string
    {
        return preg_match('/digit|virtual|app|smart/i', $value) ? 'digitale' : 'fisica';
    }

    private static function isActive(mixed $value): bool
    {
        return ! preg_match('/^(no|n|0|false|falso)$|non att|disatt|inatt|blocc|chius|annull|scad|sospes/i', trim((string) $value));
    }

    private static function points(mixed $value): int
    {
        return (int) round(MasterInvoiceImporter::cents($value) / 100);
    }

    /** Numeri lunghi letti da Excel come decimali: "8001234567890", non "8.0012345678E+12". */
    private static function text(mixed $value): string
    {
        return trim(is_float($value) && floor($value) === $value ? number_format($value, 0, '', '') : (string) $value);
    }
}
