<?php

namespace App\Services;

use App\Models\CompensationOperator;
use App\Models\Dealer;
use App\Models\OperatorContract;
use App\Models\OperatorContractImport;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Reader\Csv;
use RuntimeException;

/**
 * Import dei contratti di un altro operatore da Excel o CSV, con le colonne scelte dall'admin
 * (il formato dei file non è noto in anticipo). Le colonne scelte restano salvate sull'operatore per l'import successivo.
 * I contratti già importati per lo stesso operatore (stesso codice contratto) si saltano.
 */
class OperatorContractImporter
{
    public const FIELDS = [
        'dealer' => 'Dealer (nome del negozio)',
        'signed_at' => 'Data di stipula',
        'contract_id' => 'Codice contratto',
        'product' => 'Tipo di prodotto',
        'quantity' => 'Quantità (es. numero di SIM)',
        'amount' => 'Importo indicato dall\'operatore',
    ];

    /** @return array<int, array<int, mixed>> */
    public function grid(string $path): array
    {
        try {
            $reader = IOFactory::createReaderForFile($path);
            $reader->setReadDataOnly(true);
            if ($reader instanceof Csv) {
                $first = (string) fgets(fopen($path, 'r'));
                $reader->setDelimiter(substr_count($first, ';') > substr_count($first, ',') ? ';' : ',');
            }

            return $reader->load($path)->getActiveSheet()->toArray(null, true, false, false);
        } catch (\Throwable $e) {
            throw new RuntimeException('Il file non è un foglio Excel/CSV leggibile ('.$e->getMessage().').');
        }
    }

    /** @return array<int, string> intestazioni della prima riga */
    public function headers(string $path): array
    {
        return array_map(fn ($h) => trim((string) $h), $this->grid($path)[0] ?? []);
    }

    /**
     * @param  array{dealer: int, signed_at: int, contract_id: ?int, product: ?int, product_fixed: ?string, quantity: ?int, amount: ?int}  $map
     */
    public function import(CompensationOperator $operator, string $path, string $filename, array $map, User $user): OperatorContractImport
    {
        $grid = $this->grid($path);
        $header = array_map(fn ($h) => trim((string) $h), array_shift($grid) ?? []);
        $get = fn (array $line, string $k) => isset($map[$k]) && $map[$k] !== null ? $line[$map[$k]] ?? null : null;

        $dealers = Dealer::query()->get(['id', 'business_name'])->mapWithKeys(fn ($d) => [self::key($d->business_name) => $d->id]);
        $existing = $operator->contracts()->whereNotNull('contract_id')->pluck('contract_id')->flip();

        return DB::transaction(function () use ($operator, $grid, $header, $get, $map, $dealers, $existing, $filename, $user) {
            $import = OperatorContractImport::query()->create(['compensation_operator_id' => $operator->id, 'filename' => $filename, 'user_id' => $user->id]);
            $rows = [];
            $skipped = 0;
            foreach ($grid as $line) {
                $dealer = trim((string) $get($line, 'dealer'));
                $date = ReportDealerReader::parseDate($get($line, 'signed_at'));
                if ($dealer === '' || ! $date) {
                    continue;
                }
                $contract = trim((string) $get($line, 'contract_id'));
                if ($contract !== '' && isset($existing[$contract])) {
                    $skipped++;

                    continue;
                }
                $existing[$contract] = true;
                $amount = $get($line, 'amount');
                $rows[] = [
                    'compensation_operator_id' => $operator->id, 'operator_contract_import_id' => $import->id,
                    'dealer_id' => $dealers[self::key($dealer)] ?? null, 'dealer_name' => Str::limit($dealer, 250, ''),
                    'contract_id' => $contract !== '' ? Str::limit($contract, 60, '') : null, 'signed_at' => $date->toDateString(),
                    'product' => $map['product_fixed'] ?? CompensationOperator::productFrom((string) $get($line, 'product')),
                    'quantity' => max(1, (int) ($get($line, 'quantity') ?: 1)),
                    'reported_cents' => $amount === null || $amount === '' ? null : MasterInvoiceImporter::cents($amount),
                ];
            }
            if (! $rows) {
                throw new RuntimeException($skipped ? "Tutti i $skipped contratti del file erano già stati importati." : 'Nessuna riga valida: controlla le colonne di dealer e data.');
            }
            foreach (array_chunk($rows, 500) as $chunk) {
                OperatorContract::query()->insert($chunk);
            }
            Dealer::activateLine('operators', array_column($rows, 'dealer_id'));
            $import->update(['rows_count' => count($rows), 'unmatched_count' => collect($rows)->whereNull('dealer_id')->count()]);
            // Le colonne scelte si ricordano per nome, così il prossimo file dello stesso operatore è già impostato.
            $operator->update(['mapping' => collect($map)->map(fn ($v, $k) => $k === 'product_fixed' ? $v : ($v === null ? null : ($header[$v] ?? null)))->all()]);
            $import->skipped = $skipped;

            return $import;
        });
    }

    public static function key(string $text): string
    {
        return preg_replace('/[^a-z0-9]/', '', Str::lower(Str::ascii($text)));
    }
}
