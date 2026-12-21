<?php

namespace App\Services;

use App\Models\Order;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

/**
 * Ordini del portale pronti per il programma di fatturazione di Effepi.
 *
 * Due viste degli stessi dati: una riga per ordine (riepilogo, per caricarli a mano) e una riga per
 * articolo con i dati del cliente ripetuti (il formato che quasi tutti i programmi accettano in import).
 * Imponibile e IVA: ordini art. 74 fuori campo IVA, gli altri con prezzi IVA compresa e scorporo
 * all'aliquota di config('effepi.invoicing').
 */
class OrderInvoiceExport
{
    public const ORDER_HEADER = [
        'Numero ordine', 'Data ordine', 'Tipo', 'Ragione sociale', 'Partita IVA', 'Codice SDI', 'PEC', 'Sede legale',
        'Email', 'Agente', 'Imponibile', 'IVA', 'Totale', 'Trasporto', 'Trattamento IVA', 'Pagamento',
        'Stato pagamento', 'Pagato il', 'Già esportato il', 'Da controllare',
    ];

    public const LINE_HEADER = [
        'Numero ordine', 'Data ordine', 'Tipo', 'Ragione sociale', 'Partita IVA', 'Codice SDI', 'PEC', 'Sede legale',
        'Email', 'Descrizione', 'Quantità', 'Prezzo unitario', 'Importo', 'Aliquota IVA %', 'Natura IVA',
        'Imponibile', 'IVA', 'Totale riga', 'Pagamento', 'Stato pagamento', 'Pagato il',
    ];

    /**
     * Ordini del periodo (per data ordine), con i filtri della pagina.
     *
     * @param  array{from: Carbon, to: Carbon, only_new?: bool, only_paid?: bool, type?: ?string}  $filters
     */
    public function query(array $filters): Builder
    {
        return Order::query()
            ->with(['items', 'dealer', 'agent.user'])
            ->notCancelled() // gli ordini annullati non si fatturano
            ->whereDate('order_date', '>=', $filters['from']->toDateString())
            ->whereDate('order_date', '<=', $filters['to']->toDateString())
            ->when($filters['only_new'] ?? false, fn ($q) => $q->whereNull('invoice_exported_at'))
            ->when($filters['only_paid'] ?? false, fn ($q) => $q->where('payment_status', 'pagato'))
            ->when($filters['type'] ?? null, fn ($q, $type) => $q->where('type', $type))
            ->orderBy('order_date')->orderBy('id');
    }

    /**
     * Righe fiscali di un ordine: gli articoli più il trasporto, ognuno con imponibile e IVA.
     *
     * @return list<array{description: string, quantity: int, unit_price: float, amount: float, rate: float, nature: ?string, taxable: float, vat: float}>
     */
    public function lines(Order $order): array
    {
        $lines = [];
        foreach ($order->items as $item) {
            $lines[] = $this->line($order, $item->description, (int) $item->quantity, (float) $item->unit_price, (float) $item->amount);
        }
        if ((float) $order->shipping_cost > 0) {
            $lines[] = $this->line($order, 'Spese di trasporto', 1, (float) $order->shipping_cost, (float) $order->shipping_cost);
        }

        return $lines;
    }

    /** @return array{taxable: float, vat: float, total: float} */
    public function totals(Order $order): array
    {
        $lines = $this->lines($order);
        $taxable = round(array_sum(array_column($lines, 'taxable')), 2);
        $vat = round(array_sum(array_column($lines, 'vat')), 2);

        return ['taxable' => $taxable, 'vat' => $vat, 'total' => round($taxable + $vat, 2)];
    }

    public function isArt74(Order $order): bool
    {
        return in_array($order->type, (array) config('effepi.invoicing.art74_types', []), true);
    }

    /** Cosa manca per poter fatturare l'ordine senza sorprese. */
    public function warnings(Order $order): array
    {
        $dealer = $order->dealer;
        $warnings = [];
        if (! $dealer) {
            $warnings[] = 'ordine senza dealer collegato';
        } else {
            if (! $dealer->vat_number) {
                $warnings[] = 'manca la partita IVA';
            }
            if (! $dealer->sdi_code && ! $dealer->pec) {
                $warnings[] = 'mancano codice SDI e PEC';
            }
            if (! $dealer->legal_address && ! $dealer->operating_address) {
                $warnings[] = 'manca la sede legale';
            }
        }
        if ($order->shipping_cost === null) {
            $warnings[] = 'trasporto da quantificare';
        }
        $totals = $this->totals($order);
        if (abs($totals['total'] - (float) $order->total) > 0.01) {
            $warnings[] = 'il totale delle righe non torna con quello dell\'ordine';
        }

        return $warnings;
    }

    /** Riga per ordine. */
    public function orderRows(Collection $orders): array
    {
        $rows = [self::ORDER_HEADER];
        foreach ($orders as $order) {
            $t = $this->totals($order);
            $rows[] = [
                ...$this->customer($order),
                $order->agent?->user?->name ?? $order->agent_name ?? '',
                $t['taxable'], $t['vat'], $t['total'],
                $order->shipping_cost === null ? 'da quantificare' : (float) $order->shipping_cost,
                $this->vatTreatment($order),
                $order->paymentLabel(),
                $order->isPaid() ? 'pagato' : 'in attesa',
                $order->paid_at?->format('d/m/Y') ?? '',
                $order->invoice_exported_at?->format('d/m/Y H:i') ?? '',
                implode('; ', $this->warnings($order)),
            ];
        }

        return $rows;
    }

    /** Riga per articolo, con i dati dell'ordine ripetuti: è il formato da import. */
    public function lineRows(Collection $orders): array
    {
        $rows = [self::LINE_HEADER];
        foreach ($orders as $order) {
            foreach ($this->lines($order) as $l) {
                $rows[] = [
                    ...$this->customer($order),
                    $l['description'], $l['quantity'], $l['unit_price'], $l['amount'], $l['rate'], $l['nature'] ?? '',
                    $l['taxable'], $l['vat'], round($l['taxable'] + $l['vat'], 2),
                    $order->paymentLabel(), $order->isPaid() ? 'pagato' : 'in attesa', $order->paid_at?->format('d/m/Y') ?? '',
                ];
            }
        }

        return $rows;
    }

    /** Excel con due fogli: Ordini (riepilogo) e Righe (per l'import). */
    public function xlsx(Collection $orders): Spreadsheet
    {
        $book = new Spreadsheet;
        $this->fill($book->getActiveSheet()->setTitle('Ordini'), $this->orderRows($orders), ['K', 'L', 'M', 'N']);
        $this->fill($book->createSheet()->setTitle('Righe'), $this->lineRows($orders), ['L', 'M', 'P', 'Q', 'R']);
        $book->setActiveSheetIndex(0);

        return $book;
    }

    public function xlsxResponse(Collection $orders, string $name)
    {
        $book = $this->xlsx($orders);

        return response()->streamDownload(fn () => (new Xlsx($book))->save('php://output'), $name,
            ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet']);
    }

    /** CSV per Excel in italiano: separatore ";" e decimali con la virgola, una riga per articolo. */
    public function csvResponse(Collection $orders, string $name)
    {
        $rows = $this->lineRows($orders);

        return response()->streamDownload(function () use ($rows) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            foreach ($rows as $row) {
                fputcsv($out, array_map(fn ($v) => is_float($v) ? number_format($v, 2, ',', '') : $v, $row), ';');
            }
            fclose($out);
        }, $name, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    private function line(Order $order, string $description, int $quantity, float $unitPrice, float $amount): array
    {
        if ($this->isArt74($order)) {
            return [
                'description' => $description, 'quantity' => $quantity, 'unit_price' => $unitPrice, 'amount' => $amount,
                'rate' => 0.0, 'nature' => (string) config('effepi.invoicing.art74_nature', 'N2.2'), 'taxable' => $amount, 'vat' => 0.0,
            ];
        }
        $rate = (float) config('effepi.invoicing.vat_rate', 22);
        $taxable = round($amount / (1 + $rate / 100), 2);

        return [
            'description' => $description, 'quantity' => $quantity, 'unit_price' => $unitPrice, 'amount' => $amount,
            'rate' => $rate, 'nature' => null, 'taxable' => $taxable, 'vat' => round($amount - $taxable, 2),
        ];
    }

    private function customer(Order $order): array
    {
        $d = $order->dealer;

        return [
            $order->number, $order->order_date->format('d/m/Y'), $order->typeLabel(),
            $d?->business_name ?? $order->business_name, $d?->vat_number ?? '', $d?->sdi_code ?? '', $d?->pec ?? '',
            $d?->legal_address ?: ($d?->operating_address ?? ''), $d?->email ?: $order->customer_email,
        ];
    }

    private function vatTreatment(Order $order): string
    {
        return $this->isArt74($order)
            ? 'Fuori campo IVA art. 74 ('.config('effepi.invoicing.art74_nature', 'N2.2').')'
            : 'IVA '.rtrim(rtrim(number_format((float) config('effepi.invoicing.vat_rate', 22), 2, ',', ''), '0'), ',').'% compresa nel prezzo';
    }

    private function fill($ws, array $rows, array $moneyCols): void
    {
        $ws->fromArray($rows, null, 'A1', true);
        $last = $ws->getHighestColumn();
        $ws->getStyle('A1:'.$last.'1')->getFont()->setBold(true);
        $ws->freezePane('A2');
        foreach (range('A', $last) as $col) {
            $ws->getColumnDimension($col)->setAutoSize(true);
        }
        foreach ($moneyCols as $col) {
            $ws->getStyle($col.'2:'.$col.max(2, count($rows)))->getNumberFormat()->setFormatCode('#,##0.00');
        }
    }
}
