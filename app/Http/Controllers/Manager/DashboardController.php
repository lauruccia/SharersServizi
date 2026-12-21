<?php

namespace App\Http\Controllers\Manager;

use App\Http\Controllers\Controller;
use App\Models\Appointment;
use App\Models\Dealer;
use App\Models\Order;
use App\Models\Promo;
use App\Models\RegistrationRequest;
use App\Models\Target;
use App\Models\Ticket;
use App\Services\AreaSummary;
use App\Services\DateRange;
use App\Services\MasterEarnings;
use App\Services\MasterRevenue;
use App\Services\OtherOperatorsReport;
use App\Services\ProductionReport;
use Illuminate\Http\Request;

/**
 * Prima pagina dei manager (mockup "Area amministratore" del cliente, 11/12/2026): schede Optima, Sharers,
 * Altri operatori mobile, Promo Dedicate, Punti Fidelity Card. Nella scheda Optima il fatturato del Master,
 * il target del mese e i numeri chiave del periodo, ognuno con il link alla pagina di dettaglio.
 */
class DashboardController extends Controller
{
    public const TABS = [
        'optima' => 'Optima',
        'sharers' => 'Sharers',
        'altri' => 'Altri operatori mobile',
        'promo' => 'Promo Dedicate',
        'fidelity' => 'Punti Fidelity Card',
    ];

    /** Schede visibili: quelle in effepi.hidden_dashboard_tabs restano nel codice ma non si vedono. */
    public static function tabs(): array
    {
        return array_diff_key(self::TABS, array_flip((array) config('effepi.hidden_dashboard_tabs', [])));
    }

    public function index(Request $request, ProductionReport $report, MasterRevenue $revenue, OtherOperatorsReport $others, MasterEarnings $earnings)
    {
        $tabs = self::tabs();
        $tab = array_key_exists($request->query('scheda'), $tabs) ? $request->query('scheda') : 'optima';
        $common = ['tab' => $tab, 'tabs' => $tabs, 'updatedAt' => AreaSummary::lastImportAt()];

        if ($tab === 'altri') {
            $from = now()->startOfYear();

            return view('manager.dashboard', $common + ['others' => $others->build($request->user(), $from, now()->endOfDay()), 'from' => $from]);
        }
        if ($tab === 'promo') {
            return view('manager.dashboard', $common + ['promos' => Promo::query()->active()->orderBy('ends_at')->get()]);
        }
        if ($tab !== 'optima') {
            return view('manager.dashboard', $common);
        }

        $range = DateRange::fromRequest($request);
        $lines = $report->build($request->user(), $range);

        $orders = Order::query()->notCancelled()->whereBetween('order_date', [$range->from->toDateString(), $range->to->toDateString()]);

        return view('manager.dashboard', $common + $this->master($request, $report, $revenue, $earnings) + [
            'range' => $range,
            'totals' => $report->totals($lines),
            'topDealers' => $lines->sortByDesc(fn ($l) => $l['derived']['activations'])->take(5)->values(),
            'topAgents' => $report->groupBy($lines, 'agent')->sortByDesc(fn ($g) => $g['earnings']['total'])->take(5)->values(),
            'pendingRequests' => RegistrationRequest::query()->where('status', RegistrationRequest::PENDING)->count(),
            'registriesToCheck' => Dealer::query()->whereNotNull('registry_submitted_at')->whereNull('registry_completed_at')->count(),
            'dealersTotal' => Dealer::query()->count(),
            'ordersCount' => (clone $orders)->count(),
            'ordersTotal' => (float) (clone $orders)->sum('total'),
            'ordersUnpaid' => Order::query()->where('payment_status', '!=', 'pagato')->notCancelled()->count(),
            'latestOrders' => Order::query()->with('dealer')->latest('id')->limit(5)->get(),
            'openTickets' => Ticket::query()->where('status', Ticket::OPEN)->count(),
            'activePromos' => Promo::query()->active()->count(),
            'upcomingCalls' => $this->upcomingCalls(),
        ]);
    }

    /** Fatturato del Master, target del mese e stima di fine mese. */
    private function master(Request $request, ProductionReport $report, MasterRevenue $revenue, MasterEarnings $earnings): array
    {
        $now = now();
        $month = new DateRange('month', $now->copy()->startOfMonth(), $now->copy()->endOfMonth()->startOfDay(), ['month' => $now->format('Y-m')]);
        $lines = $report->build($request->user(), $month);
        $t = $report->totals($lines);
        $done = ['sim' => $t['metrics']['sim'], 'sim_mnp' => $t['metrics']['sim_mnp'], 'luce_gas' => $t['derived']['luce_gas'], 'fibra' => $t['metrics']['fibra']];
        $target = Target::master($now);
        $targetValues = [];
        foreach (Target::MASTER_METRICS as $m) {
            $targetValues[$m] = $target?->$m;
        }

        return [
            'ytd' => $revenue->yearToDate($now),
            'masterDone' => $done,
            'masterTarget' => $targetValues,
            'hasMasterTarget' => $target !== null,
            'forecast' => $revenue->forecast($done, $targetValues, $now),
            // Guadagni del Master dal piano compensi del Master (21/12/2026): mese in corso e dal 1° gennaio.
            'masterMonth' => $earnings->month($now),
            'masterYtd' => $earnings->yearToDate($now),
            'monthAgents' => $report->groupBy($lines, 'agent')->sortByDesc(fn ($g) => $g['derived']['activations'])->take(8)->values(),
            'monthHeads' => $report->groupBy($lines, 'areahead')->sortByDesc(fn ($g) => $g['derived']['activations'])->values(),
        ];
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
