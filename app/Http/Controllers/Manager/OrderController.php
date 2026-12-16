<?php

namespace App\Http\Controllers\Manager;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\Order;
use Illuminate\Http\Request;

class OrderController extends Controller
{
    public function index(Request $request)
    {
        // Filtro facoltativo per tipo (?tipo=altri_operatori): ci arriva la Panoramica dai suoi riquadri.
        $type = array_key_exists($request->query('tipo'), Order::TYPES) ? $request->query('tipo') : null;

        return view('manager.orders', [
            'orders' => Order::query()->with(['dealer', 'user'])->when($type, fn ($q) => $q->where('type', $type))->latest('id')->limit(300)->get(),
            'type' => $type,
        ]);
    }

    /** Il bonifico è arrivato: l'ordine risulta pagato, con nome di chi lo ha segnato. */
    public function markPaid(Order $order)
    {
        if (! $order->isPaid()) {
            $order->update(['payment_status' => 'pagato', 'paid_at' => now(), 'paid_marked_by' => auth()->id()]);
            ActivityLog::record('order.paid', $order);
        }

        return back()->with('status', 'Ordine '.$order->number.' segnato come pagato.');
    }
}
