<?php

namespace App\Http\Controllers\Manager;

use App\Http\Controllers\Controller;
use App\Models\Agent;
use App\Models\Appointment;
use App\Models\Dealer;
use App\Models\Order;
use App\Models\Promo;
use App\Models\RegistrationRequest;
use App\Models\Target;
use App\Models\Ticket;
use App\Services\AreaSummary;
use App\Services\DateRange;
use App\Services\FidelityReport;
use App\Services\MasterEarnings;
use App\Services\MasterRevenue;
use App\Services\NetworkProductivity;
use App\Services\OtherOperatorsReport;
use App\Services\ProductionReport;
use App\Services\SharersReport;
use App\Services\SharersSitesReport;
use App\Support\Region;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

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

    /** Filtro "Produzione" della Panoramica: prodotto => etichetta. */
    public const PRODUCTS = [
        'sim' => 'SIM',
        'sim_mnp' => 'SIM in portabilità',
        'luce_gas' => 'Luce e gas',
        'luce' => 'Luce',
        'gas' => 'Gas',
        'fibra' => 'Fibra',
    ];

    /** Schede visibili: quelle in effepi.hidden_dashboard_tabs e i servizi in effepi.hidden_services restano nel codice ma non si vedono. */
    public static function tabs(): array
    {
        return array_diff_key(self::TABS, array_flip([...(array) config('effepi.hidden_dashboard_tabs', []), ...(array) config('effepi.hidden_services', [])]));
    }

    public function index(Request $request, ProductionReport $report, MasterRevenue $revenue, OtherOperatorsReport $others, MasterEarnings $earnings, NetworkProductivity $network)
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
        if ($tab === 'sharers') {
            return view('manager.dashboard', $common + $this->sharers($request) + (new SharersSitesReport)->build(now()));
        }
        if ($tab === 'fidelity') {
            return view('manager.dashboard', $common + $this->fidelity($request));
        }

        $range = DateRange::fromRequest($request);
        $allLines = $report->build($request->user(), $range);
        $filters = $this->filters($request);
        $lines = $this->filter($allLines, $filters);
        $score = fn (array $l) => self::pieces($l, $filters['prodotto']);
        $byScore = fn (string $by) => $report->groupBy($lines, $by)->sortByDesc($score)->values();

        $orders = Order::query()->notCancelled()->whereBetween('order_date', [$range->from->toDateString(), $range->to->toDateString()]);

        return view('manager.dashboard', $common + $this->master($request, $report, $revenue, $earnings, $network) + [
            'range' => $range,
            'totals' => $report->totals($lines),
            'filters' => $filters,
            'filterAgents' => Agent::query()->with('user')->get()->mapWithKeys(fn ($a) => [$a->id => $a->user->name])->sort(),
            'withoutRegion' => $allLines->filter(fn ($l) => Region::normalize($l['dealer']->region) === null)->count(),
            'score' => $score,
            'scoreLabel' => self::PRODUCTS[$filters['prodotto']] ?? 'Attivazioni',
            'periodAgents' => $byScore('agent'),
            'periodHeads' => $byScore('areahead'),
            'periodRegions' => $byScore('region'),
            'topDealers' => $lines->sortByDesc($score)->take(10)->values(),
            'topAgents' => $report->groupBy($lines, 'agent')->sortByDesc(fn ($g) => $g['earnings']['total'])->take(5)->values(),
            'pendingRequests' => RegistrationRequest::query()->where('status', RegistrationRequest::PENDING)->count(),
            'registriesToCheck' => Dealer::query()->whereNotNull('registry_submitted_at')->whereNull('registry_completed_at')->count(),
            'dealersTotal' => Dealer::query()->count(),
            'ordersCount' => (clone $orders)->count(),
            'ordersTotal' => (float) (clone $orders)->sum('total'),
            'ordersToShip' => Order::query()->toShip()->count(),
            'contractsNew' => \App\Models\ContractRequest::query()->where('status', 'ricevuta')->count(),
            'ordersUnpaid' => Order::query()->where('payment_status', '!=', 'pagato')->notCancelled()->count(),
            'latestOrders' => Order::query()->with('dealer')->latest('id')->limit(5)->get(),
            'openTickets' => Ticket::query()->where('status', Ticket::OPEN)->count(),
            'activePromos' => Promo::query()->active()->count(),
            'upcomingCalls' => $this->upcomingCalls(),
        ]);
    }

    /** Filtri della produzione: prodotto, regione ("nessuna" = dealer senza regione) e agente (0 = senza agente). */
    private function filters(Request $request): array
    {
        $region = (string) $request->query('regione');
        $agent = $request->query('agente');

        return [
            'prodotto' => array_key_exists((string) $request->query('prodotto'), self::PRODUCTS) ? $request->query('prodotto') : null,
            'regione' => $region === 'nessuna' ? 'nessuna' : Region::normalize($region),
            'agente' => is_string($agent) && ctype_digit($agent) ? (int) $agent : null,
        ];
    }

    private function filter(Collection $lines, array $f): Collection
    {
        return $lines
            ->when($f['regione'], fn ($c, $r) => $c->filter(fn ($l) => (Region::normalize($l['dealer']->region) ?? 'nessuna') === $r))
            ->when($f['agente'] !== null, fn ($c) => $c->filter(fn ($l) => (int) $l['dealer']->agent_id === $f['agente']))
            ->when($f['prodotto'], fn ($c, $p) => $c->filter(fn ($l) => self::pieces($l, $p) > 0))
            ->values();
    }

    /** Pezzi di una riga (dealer o gruppo) per il prodotto scelto; senza prodotto tutte le attivazioni. */
    private static function pieces(array $line, ?string $product): int
    {
        return (int) ($product === null ? $line['derived']['activations'] : ($line['metrics'][$product] ?? $line['derived'][$product] ?? 0));
    }

    private function sharers(Request $request): array
    {
        $years = \App\Models\SharersPurchase::query()->pluck('purchased_at')->map(fn ($d) => (int) $d->format('Y'))->push(now()->year)->unique()->sortDesc()->values();
        $year = $years->contains((int) $request->query('anno')) ? (int) $request->query('anno') : now()->year;

        return ['sharers' => (new SharersReport)->year($year), 'years' => $years];
    }

    private function fidelity(Request $request): array
    {
        $month = preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', (string) $request->query('mese'))
            ? Carbon::createFromFormat('!Y-m', $request->query('mese')) : now()->startOfMonth();
        $rows = (new FidelityReport)->cards($month);
        $q = trim((string) $request->query('q'));
        $found = $rows->when($q !== '', fn ($c) => $c->filter(fn ($r) => mb_stripos($r['card']->customer_name.' '.$r['card']->number.' '.$r['dealer'], $q) !== false))
            ->sortByDesc('last')->values();
        $page = LengthAwarePaginator::resolveCurrentPage();

        return [
            'month' => $month,
            'q' => $q,
            'fidelity' => FidelityReport::totals($rows),
            'shops' => FidelityReport::groupBy($rows, 'dealer'),
            'byAgent' => FidelityReport::groupBy($rows, 'agent'),
            'byHead' => FidelityReport::groupBy($rows, 'areahead'),
            'customers' => (new LengthAwarePaginator($found->forPage($page, 50), $found->count(), 50, $page, ['path' => $request->url(), 'query' => $request->query()]))->fragment('clienti'),
        ];
    }

    /** Fatturato del Master, target del mese e stima di fine mese. */
    private function master(Request $request, ProductionReport $report, MasterRevenue $revenue, MasterEarnings $earnings, NetworkProductivity $network): array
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

        $view = array_key_exists((string) $request->query('rete'), NetworkProductivity::VIEWS) ? $request->query('rete') : 'capoarea';
        $productivity = $network->build($request->user(), $view, $lines, $now);
        $page = LengthAwarePaginator::resolveCurrentPage();

        return [
            'networkView' => $view,
            'productivity' => $productivity,
            'networkRows' => (new LengthAwarePaginator($productivity['rows']->forPage($page, 20), $productivity['rows']->count(), 20, $page,
                ['path' => $request->url(), 'query' => $request->query()]))->fragment('produttivita'),
            'ytd' => $revenue->yearToDate($now),
            'masterDone' => $done,
            'masterTarget' => $targetValues,
            'hasMasterTarget' => $target !== null,
            'forecast' => $revenue->forecast($done, $targetValues, $now),
            // Guadagni del Master dal piano compensi del Master (21/12/2026): mese in corso e dal 1° gennaio.
            'masterMonth' => $earnings->month($now),
            'masterYtd' => $earnings->yearToDate($now),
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
