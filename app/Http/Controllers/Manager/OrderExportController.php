<?php

namespace App\Http\Controllers\Manager;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\Order;
use App\Services\OrderInvoiceExport;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

/**
 * Ordini da fatturare (16/12/2026): il back office sceglie il periodo, controlla l'anteprima e scarica
 * l'Excel o il CSV per il programma di fatturazione; gli ordini scaricati risultano "esportati".
 */
class OrderExportController extends Controller
{
    public function index(Request $request, OrderInvoiceExport $export)
    {
        $filters = $this->filters($request);
        $orders = $export->query($filters)->get();

        return view('manager.orders-export', [
            'filters' => $filters,
            'orders' => $orders,
            'export' => $export,
            'totals' => [
                'taxable' => round($orders->sum(fn (Order $o) => $export->totals($o)['taxable']), 2),
                'vat' => round($orders->sum(fn (Order $o) => $export->totals($o)['vat']), 2),
                'total' => round($orders->sum(fn (Order $o) => $export->totals($o)['total']), 2),
            ],
        ]);
    }

    public function download(Request $request, OrderInvoiceExport $export)
    {
        $filters = $this->filters($request);
        $orders = $export->query($filters)->get();
        if ($orders->isEmpty()) {
            return back()->with('status', 'Nessun ordine da esportare con questi filtri.');
        }

        if ($request->boolean('mark')) {
            Order::query()->whereKey($orders->modelKeys())->whereNull('invoice_exported_at')
                ->update(['invoice_exported_at' => now(), 'invoice_exported_by' => $request->user()->id]);
            ActivityLog::record('orders.invoice_export', null, ['orders' => $orders->pluck('number')->all()]);
        }

        $name = 'ordini-da-fatturare-'.$filters['from']->format('Ymd').'-'.$filters['to']->format('Ymd');

        return $request->input('formato') === 'csv'
            ? $export->csvResponse($orders, $name.'.csv')
            : $export->xlsxResponse($orders, $name.'.xlsx');
    }

    /** Ordine esportato per sbaglio (o da rifatturare): torna tra quelli da esportare. */
    public function reset(Order $order)
    {
        $order->update(['invoice_exported_at' => null, 'invoice_exported_by' => null]);
        ActivityLog::record('order.invoice_export_reset', $order);

        return back()->with('status', 'Ordine '.$order->number.' di nuovo da esportare.');
    }

    /** @return array{from: Carbon, to: Carbon, only_new: bool, only_paid: bool, type: ?string} */
    private function filters(Request $request): array
    {
        $date = function (?string $value, Carbon $default): Carbon {
            try {
                return $value ? Carbon::createFromFormat('Y-m-d', $value)->startOfDay() : $default;
            } catch (\Throwable) {
                return $default;
            }
        };
        $from = $date($request->input('dal'), now()->startOfMonth());
        $to = $date($request->input('al'), now()->startOfDay());
        if ($to->lt($from)) {
            [$from, $to] = [$to, $from];
        }
        $type = $request->input('tipo');

        return [
            'from' => $from,
            'to' => $to,
            // Di default solo gli ordini mai esportati: così nessuno viene fatturato due volte.
            'only_new' => $request->input('stato', 'da_esportare') !== 'tutti',
            'only_paid' => $request->input('pagamento') === 'pagati',
            'type' => array_key_exists((string) $type, Order::TYPES) ? $type : null,
        ];
    }
}
