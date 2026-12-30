<?php

namespace App\Http\Controllers\Manager;

use App\Http\Controllers\Controller;
use App\Mail\OrderPlacedMail;
use App\Models\ActivityLog;
use App\Models\Order;
use App\Models\OrderPaymentProof;
use App\Services\OrderPaidNotifier;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\Rule;
use Throwable;

class OrderController extends Controller
{
    public function index(Request $request)
    {
        // Filtro per tipo (?tipo=altri_operatori): ci arriva anche la Panoramica dai suoi riquadri.
        $type = array_key_exists((string) $request->query('tipo'), Order::TYPES) ? $request->query('tipo') : null;
        $payment = in_array($request->query('pagamento'), ['in_attesa', 'contabile', 'pagato'], true) ? $request->query('pagamento') : null;
        $status = array_key_exists((string) $request->query('stato'), config('effepi.order_statuses')) ? $request->query('stato') : null;
        $search = trim((string) $request->query('q'));
        $from = $this->date($request->query('dal'));
        $to = $this->date($request->query('al'));

        $orders = Order::query()->with(['dealer', 'user'])
            ->when($type, fn ($q) => $q->where('type', $type))
            ->when($payment === 'contabile', fn ($q) => $q->withProofToCheck())
            ->when($payment && $payment !== 'contabile', fn ($q) => $q->where('payment_status', $payment))
            ->when($payment === 'in_attesa', fn ($q) => $q->notCancelled())
            ->when($status, fn ($q) => $q->where('status', $status))
            ->when($from, fn ($q) => $q->whereDate('order_date', '>=', $from))
            ->when($to, fn ($q) => $q->whereDate('order_date', '<=', $to))
            ->when($search !== '', fn ($q) => $q->where(fn ($q) => $q->where('number', 'like', '%'.$search.'%')
                ->orWhere('cart_ref', 'like', '%'.$search.'%')->orWhere('business_name', 'like', '%'.$search.'%')))
            ->latest('id')->paginate(50)->withQueryString();

        return view('manager.orders', [
            'orders' => $orders,
            'type' => $type,
            'toShip' => Order::query()->toShip()->count(),
            'newIds' => Order::query()->newForBackOffice($request->user())->pluck('id')->flip(),
            'toCollect' => Order::query()->where('payment_status', '!=', 'pagato')->notCancelled()->count(),
            'proofsToCheck' => Order::query()->withProofToCheck()->get(['id', 'number', 'cart_ref'])->map->groupRef()->unique()->count(),
            'proofRefs' => OrderPaymentProof::query()->whereIn('order_ref', $orders->getCollection()->map->groupRef()->unique())->pluck('order_ref')->unique()->flip(),
            'filters' => ['q' => $search, 'pagamento' => $payment, 'stato' => $status, 'dal' => $from, 'al' => $to],
        ]);
    }

    /** Il bonifico è arrivato: risultano pagati tutti gli ordini del carrello (un bonifico solo). */
    public function markPaid(Order $order, OrderPaidNotifier $notifier)
    {
        abort_if($order->isCancelled(), 422, 'Ordine annullato.');
        $group = Order::query()->inGroup($order->groupRef())->orderBy('id')->get()->reject->isCancelled()->reject->isPaid()->values();
        if ($group->isEmpty()) {
            return back()->with('status', 'L\'ordine '.$order->groupRef().' era già segnato come pagato.');
        }
        foreach ($group as $part) {
            $part->update(['payment_status' => 'pagato', 'paid_at' => now(), 'paid_marked_by' => auth()->id()]);
            ActivityLog::record('order.paid', $part);
        }
        $sent = $notifier->send($group);

        return back()->with('status', 'Ordine '.$order->groupRef().' segnato come pagato'.($group->count() > 1 ? ' ('.$group->count().' parti)' : '').'. '
            .($sent ? 'La gestione ordini è stata avvisata per email.' : 'L\'email alla gestione ordini non è partita: avvisala tu.'));
    }

    /** Spedito (corriere e tracking), consegnato, annullato (con motivo) o di nuovo "ricevuto". */
    public function updateStatus(Request $request, Order $order)
    {
        $data = $request->validate([
            'status' => ['required', Rule::in(array_keys(config('effepi.order_statuses')))],
            'carrier' => ['nullable', 'string', 'max:60'],
            'tracking_number' => ['nullable', 'string', 'max:100'],
            'cancel_reason' => ['nullable', 'required_if:status,annullato', 'string', 'max:255'],
        ], ['cancel_reason.required_if' => 'Scrivi il motivo dell\'annullamento.']);

        $changes = ['status' => $data['status'], 'status_changed_by' => auth()->id()];
        if ($data['status'] === 'spedito') {
            $changes += ['carrier' => $data['carrier'] ?? null, 'tracking_number' => $data['tracking_number'] ?? null, 'shipped_at' => $order->shipped_at ?? now(), 'delivered_at' => null, 'cancelled_at' => null, 'cancel_reason' => null];
        } elseif ($data['status'] === 'consegnato') {
            $changes += ['delivered_at' => now(), 'shipped_at' => $order->shipped_at ?? now(), 'cancelled_at' => null, 'cancel_reason' => null];
        } elseif ($data['status'] === 'annullato') {
            $changes += ['cancelled_at' => now(), 'cancel_reason' => $data['cancel_reason']];
        } else {
            $changes += ['shipped_at' => null, 'delivered_at' => null, 'cancelled_at' => null, 'cancel_reason' => null];
        }
        $order->update($changes);
        ActivityLog::record('order.status', $order, ['status' => $data['status']]);

        $message = 'Ordine '.$order->number.': '.mb_strtolower($order->statusLabel()).'.';
        if ($order->isCancelled() && $order->isInvoiceExported()) {
            $message .= ' Attenzione: era già stato esportato per la fatturazione, va stornato a mano.';
        }

        return back()->with('status', $message);
    }

    /** L'email di conferma non era partita (server di posta giù): si rimanda per tutto il carrello. */
    public function resendEmail(Order $order)
    {
        $group = Order::query()->inGroup($order->groupRef())->with('items')->orderBy('id')->get();
        try {
            Mail::to(config('effepi.mail.orders'))->cc($group->first()->customer_email)->send(new OrderPlacedMail($group));
        } catch (Throwable $e) {
            report($e);

            return back()->withErrors(['order' => 'L\'email non è partita neanche ora: controlla le impostazioni di posta del server.']);
        }
        Order::query()->whereKey($group->modelKeys())->update(['emailed_at' => now()]);
        ActivityLog::record('order.email_resent', $order);

        return back()->with('status', 'Email dell\'ordine '.$order->groupRef().' inviata.');
    }

    private function date($value): ?string
    {
        return is_string($value) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) ? $value : null;
    }
}
