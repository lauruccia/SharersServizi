<?php

namespace App\Http\Controllers\Manager;

use App\Http\Controllers\Controller;
use App\Models\Appointment;
use App\Models\Dealer;
use App\Models\Order;
use App\Models\Promo;
use App\Models\RegistrationRequest;
use App\Models\Ticket;
use App\Services\DateRange;
use App\Services\ProductionReport;
use Illuminate\Http\Request;

/** Prima pagina dei manager: numeri chiave del periodo, ognuno con il link alla pagina di dettaglio. */
class DashboardController extends Controller
{
    public function index(Request $request, ProductionReport $report)
    {
        $range = DateRange::fromRequest($request);
        $lines = $report->build($request->user(), $range);

        $orders = Order::query()->whereBetween('order_date', [$range->from->toDateString(), $range->to->toDateString()]);

        return view('manager.dashboard', [
            'range' => $range,
            'totals' => $report->totals($lines),
            'topDealers' => $lines->sortByDesc(fn ($l) => $l['derived']['activations'])->take(5)->values(),
            'topAgents' => $report->groupBy($lines, 'agent')->sortByDesc(fn ($g) => $g['earnings']['total'])->take(5)->values(),
            'pendingRequests' => RegistrationRequest::query()->where('status', RegistrationRequest::PENDING)->count(),
            'registriesToCheck' => Dealer::query()->whereNotNull('registry_submitted_at')->whereNull('registry_completed_at')->count(),
            'dealersTotal' => Dealer::query()->count(),
            'ordersCount' => (clone $orders)->count(),
            'ordersTotal' => (float) (clone $orders)->sum('total'),
            'ordersUnpaid' => Order::query()->where('payment_status', '!=', 'pagato')->count(),
            'latestOrders' => Order::query()->with('dealer')->latest('id')->limit(5)->get(),
            'openTickets' => Ticket::query()->where('status', Ticket::OPEN)->count(),
            'activePromos' => Promo::query()->active()->count(),
            'upcomingCalls' => $this->upcomingCalls(),
        ]);
    }

    /** Prossime call: conoscenza con i candidati (richieste in attesa) e allineamento con gli utenti già registrati. */
    private function upcomingCalls()
    {
        $candidates = RegistrationRequest::query()->where('status', RegistrationRequest::PENDING)
            ->where('meeting_at', '>', now())->orderBy('meeting_at')->limit(5)->get()
            ->map(fn ($r) => ['at' => $r->meeting_at, 'who' => $r->displayName(), 'kind' => 'Conoscenza', 'url' => route('manager.requests')]);

        $aligned = Appointment::query()->upcoming()->with('user')->orderBy('meeting_at')->limit(5)->get()
            ->map(fn ($a) => ['at' => $a->meeting_at, 'who' => $a->user?->name ?? '—', 'kind' => 'Allineamento', 'url' => route('manager.google')]);

        return $candidates->concat($aligned)->sortBy('at')->take(5)->values();
    }
}
