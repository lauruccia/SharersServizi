<?php

namespace App\Services;

use App\Models\Dealer;
use App\Models\OptimaDealerInvite;
use App\Models\ProductionRow;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Reader\Csv;
use RuntimeException;
use Smalot\PdfParser\Parser;

/**
 * Import degli inviti a fatturare di Optima ai dealer.
 * - PDF: il layout Optima ("Spett.le ...", "mese Ottobre 2026 pari a € 1065", "ID Invito a Fatturare", poi le righe
 *   Dealer · Id Ctr · Data Stipula · Id Cliente · Ragione Sociale · Bus-Con · Tipo Contratto · TotaleACtr · Note).
 * - Excel o CSV: le stesse colonne, anche con più dealer nello stesso file (il mese si indica nel modulo).
 * Ricaricare l'invito dello stesso dealer e mese sostituisce quello precedente.
 */
class OptimaDealerInviteImporter
{
    private const MONTHS = ['gennaio' => 1, 'febbraio' => 2, 'marzo' => 3, 'aprile' => 4, 'maggio' => 5, 'giugno' => 6,
        'luglio' => 7, 'agosto' => 8, 'settembre' => 9, 'ottobre' => 10, 'novembre' => 11, 'dicembre' => 12];

    /** Intestazioni accettate (in minuscolo, senza spazi né simboli) → campo. */
    private const COLUMNS = [
        'dealer' => 'dealer', 'idctr' => 'contract_id', 'datastipula' => 'signed_at', 'idcliente' => 'customer_id', 'idclt' => 'customer_id',
        'ragionesociale' => 'customer_name', 'buscon' => 'segment', 'tipocontratto' => 'contract_type', 'tipoctr' => 'contract_type',
        'totaleactr' => 'amount', 'totale' => 'amount', 'importo' => 'amount', 'note' => 'note',
    ];

    /**
     * @return array<int, OptimaDealerInvite>
     */
    public function import(string $path, string $filename, ?Carbon $month, User $user): array
    {
        $ext = Str::lower(pathinfo($filename, PATHINFO_EXTENSION));
        $groups = $ext === 'pdf' ? [$this->readPdf($path)] : $this->readSheet($path);

        return DB::transaction(function () use ($groups, $month, $filename, $ext, $user) {
            $out = [];
            foreach ($groups as $g) {
                $invMonth = ($g['month'] ?? $month)?->copy()->startOfMonth();
                if (! $invMonth) {
                    throw new RuntimeException('Indica il mese dell\'invito: nel file non c\'è.');
                }
                if (! $g['rows']) {
                    throw new RuntimeException("Nessuna riga di contratto trovata per {$g['dealer']}.");
                }
                $dealerId = $this->dealerId($g['dealer'], array_column($g['rows'], 'contract_id'));

                // Stesso dealer e stesso mese: il nuovo invito sostituisce il vecchio.
                OptimaDealerInvite::query()->where('month', $invMonth->toDateString())
                    ->where(fn ($q) => $dealerId ? $q->where('dealer_id', $dealerId) : $q->whereNull('dealer_id')->where('dealer_name', $g['dealer']))
                    ->get()->each->delete();

                $invite = OptimaDealerInvite::query()->create([
                    'month' => $invMonth->toDateString(), 'dealer_id' => $dealerId, 'dealer_name' => $g['dealer'],
                    'invite_number' => $g['invite_number'] ?? null, 'filename' => $filename, 'format' => $ext,
                    'rows_count' => count($g['rows']), 'total_cents' => array_sum(array_column($g['rows'], 'amount_cents')),
                    'declared_cents' => $g['declared_cents'] ?? null, 'user_id' => $user->id,
                ]);
                $invite->rows()->createMany(array_map(function ($r) {
                    [$type, $consumer] = ProductionImporter::classifyService($r['contract_type']);

                    return $r + ['service_type' => $type, 'is_consumer' => $r['is_consumer'] ?? $consumer];
                }, $g['rows']));
                $out[] = $invite;
            }

            return $out;
        });
    }

    /** Il dealer: dai contratti già importati col ReportDealer, altrimenti dal nome. */
    private function dealerId(string $name, array $contracts): ?int
    {
        $byContract = ProductionRow::query()->whereIn('contract_id', array_filter($contracts))->whereNotNull('dealer_id')
            ->pluck('dealer_id')->countBy()->sortDesc()->keys()->first();
        if ($byContract) {
            return (int) $byContract;
        }
        $key = self::key($name);

        return Dealer::query()->get(['id', 'business_name'])->first(fn ($d) => self::key($d->business_name) === $key)?->id;
    }

    private static function key(string $text): string
    {
        return preg_replace('/[^a-z0-9]/', '', Str::lower(Str::ascii($text)));
    }

    /** @return array{dealer: string, month: ?Carbon, invite_number: ?string, declared_cents: ?int, rows: array} */
    public function readPdf(string $path): array
    {
        try {
            $text = (new Parser)->parseFile($path)->getText();
        } catch (\Throwable $e) {
            throw new RuntimeException('Il PDF non si riesce a leggere ('.$e->getMessage().').');
        }

        return $this->parsePdfText($text);
    }

    /** Il testo estratto dal PDF Optima → dealer, mese, ID invito, totale dichiarato e righe. */
    public function parsePdfText(string $text): array
    {
        $flat = trim(preg_replace('/\s+/u', ' ', $text));

        if (! preg_match('/Spett\.?le\s+(.+?)\s+Oggetto/u', $flat, $m)) {
            throw new RuntimeException('Non sembra un invito a fatturare Optima: manca "Spett.le ...".');
        }
        $dealer = trim($m[1]);
        $month = null;
        if (preg_match('/mese\s+([a-zà]+)\s+(\d{4})/iu', $flat, $mm) && isset(self::MONTHS[Str::lower($mm[1])])) {
            $month = Carbon::create((int) $mm[2], self::MONTHS[Str::lower($mm[1])], 1)->startOfDay();
        }
        $number = preg_match('/ID Invito a Fatturare:\s*(\d+)/iu', $flat, $mn) ? $mn[1] : null;
        $declared = preg_match('/pari a €\s*(-?[\d.]+(?:,\d{1,2})?)/u', $flat, $md) ? MasterInvoiceImporter::cents($md[1]) : null;

        // Le righe stanno tra l'intestazione della tabella e "Di seguito i dati per la fatturazione".
        $start = mb_stripos($flat, 'TotaleACtr Note');
        $end = mb_stripos($flat, 'Di seguito i dati per la fatturazione');
        $body = mb_substr($flat, $start === false ? 0 : $start + 15, $end === false ? null : $end - ($start === false ? 0 : $start + 15));

        $pattern = '/(?<![\d\/])(\d+) (\d{2}\/\d{2}\/\d{4}) (\d+) (.+?) (CONSUMER|BUSINESS) ([A-Z][A-Z0-9_]*) (-?\d{1,3}(?:\.\d{3})*,\d{2})/u';
        preg_match_all($pattern, $body, $found, PREG_SET_ORDER | PREG_OFFSET_CAPTURE);
        $rows = [];
        foreach ($found as $i => $f) {
            // Nota: il testo tra l'importo e la riga dopo, senza il nome del dealer e l'intestazione ripetuta a ogni pagina.
            $from = $f[0][1] + strlen($f[0][0]);
            $to = isset($found[$i + 1]) ? $found[$i + 1][0][1] : strlen($body);
            $note = substr($body, $from, $to - $from);
            $note = str_ireplace([$dealer, 'Dealer Id Ctr Data StipulaId ClienteRagione Sociale Bus-Con Tipo Contratto TotaleACtr Note'], '', $note);
            $note = trim(preg_replace('/\s+/u', ' ', $note));
            $rows[] = [
                'contract_id' => $f[1][0], 'signed_at' => Carbon::createFromFormat('d/m/Y', $f[2][0])->toDateString(),
                'customer_id' => $f[3][0], 'customer_name' => trim($f[4][0]), 'is_consumer' => $f[5][0] === 'CONSUMER',
                'contract_type' => $f[6][0], 'amount_cents' => MasterInvoiceImporter::cents($f[7][0]), 'note' => $note !== '' ? Str::limit($note, 250, '') : null,
            ];
        }

        return ['dealer' => $dealer, 'month' => $month, 'invite_number' => $number, 'declared_cents' => $declared, 'rows' => $rows];
    }

    /** Excel o CSV: una riga per contratto, raggruppate per dealer. */
    public function readSheet(string $path): array
    {
        try {
            $reader = IOFactory::createReaderForFile($path);
            $reader->setReadDataOnly(true);
            if ($reader instanceof Csv) {
                $reader->setDelimiter(str_contains((string) fgets(fopen($path, 'r')), ';') ? ';' : ',');
            }
            $grid = $reader->load($path)->getActiveSheet()->toArray(null, true, false, false);
        } catch (\Throwable $e) {
            throw new RuntimeException('Il file non è un foglio Excel/CSV leggibile ('.$e->getMessage().').');
        }
        $header = array_map(fn ($h) => self::COLUMNS[self::key((string) $h)] ?? null, array_shift($grid) ?? []);
        $col = array_flip(array_filter($header));
        foreach (['dealer', 'contract_id', 'contract_type', 'amount'] as $need) {
            if (! isset($col[$need])) {
                throw new RuntimeException('Mancano colonne dell\'invito Optima: servono almeno Dealer, Id Ctr, Tipo Contratto e TotaleACtr.');
            }
        }
        $get = fn ($line, $k) => isset($col[$k]) ? $line[$col[$k]] ?? null : null;
        $groups = [];
        foreach ($grid as $line) {
            $dealer = trim((string) $get($line, 'dealer'));
            $amount = $get($line, 'amount');
            if ($dealer === '' || $amount === null || $amount === '') {
                continue;
            }
            $segment = Str::upper(trim((string) $get($line, 'segment')));
            $groups[$dealer] ??= ['dealer' => $dealer, 'month' => null, 'rows' => []];
            $groups[$dealer]['rows'][] = [
                'contract_id' => self::text($get($line, 'contract_id')),
                'signed_at' => ReportDealerReader::parseDate($get($line, 'signed_at'))?->toDateString(),
                'customer_id' => self::text($get($line, 'customer_id')),
                'customer_name' => self::text($get($line, 'customer_name')),
                'is_consumer' => $segment === '' ? null : $segment !== 'BUSINESS',
                'contract_type' => self::text($get($line, 'contract_type')) ?? '',
                'amount_cents' => MasterInvoiceImporter::cents($amount),
                'note' => self::text($get($line, 'note')),
            ];
        }
        if (! $groups) {
            throw new RuntimeException('Il file non contiene righe.');
        }

        return array_values($groups);
    }

    private static function text(mixed $value): ?string
    {
        if (is_float($value) && floor($value) === $value) {
            $value = (int) $value;
        }
        $text = trim((string) $value);

        return $text === '' ? null : $text;
    }
}
