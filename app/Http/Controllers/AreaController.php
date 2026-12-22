<?php

namespace App\Http\Controllers;

use App\Models\Agent;
use App\Models\Contest;
use App\Models\Dealer;
use App\Models\Order;
use App\Models\Promo;
use App\Models\ShowcaseProduct;
use App\Services\AgentEarnings;
use App\Services\AreaHeadEarnings;
use App\Services\AreaSummary;
use App\Services\ProductionReport;
use App\Services\TierProgress;
use Illuminate\Http\Request;

/** Aree riservate di dealer e agente: cinque schede ciascuna (quelle dei servizi nascosti non si vedono). */
class AreaController extends Controller
{
    public const TABS = [
        'optima' => 'Optima',
        'sharers' => 'Sharers',
        'rapicom' => 'Rapicom',
        'altri' => 'Altri operatori mobile',
        'promo' => 'Promo Dedicate',
    ];

    public function dealer(Request $request, AreaSummary $summary)
    {
        $dealer = $request->user()->dealer()->with(['agent.user', 'productsAgent.user'])->firstOrFail();
        $data = $summary->for($request->user());
        $line = $data['lines']->get($dealer->id);

        return view('area.dealer', $this->shared($request) + $data + [
            'dealer' => $dealer,
            'line' => $line,
            'todayLine' => $data['today']->get($dealer->id),
            'nextTier' => AreaSummary::nextSimTier((int) ($line['metrics']['sim'] ?? 0), $dealer),
        ]);
    }

    public function agent(Request $request, AreaSummary $summary, AgentEarnings $earnings, TierProgress $progress)
    {
        // Solo il proprio portafoglio: i dealer si leggono sempre dalla relazione dell'agente.
        $agent = $request->user()->agent()->firstOrFail();
        $ytd = $earnings->yearToDate($agent);

        return view('area.agent', $this->shared($request) + $summary->for($request->user()) + [
            'agent' => $agent,
            'myYtd' => $ytd['total'],
            'myMonth' => end($ytd['months']),
            'dealers' => $agent->dealers()->with('user')->orderBy('business_name')->get(),
            // Dealer che segue solo per gli altri prodotti: niente produzione Optima, ma può ordinare per loro.
            'productDealers' => Dealer::query()->where('products_agent_mode', 'other')->where('products_agent_id', $agent->id)
                ->where(fn ($q) => $q->whereNull('agent_id')->orWhere('agent_id', '!=', $agent->id))->orderBy('business_name')->get(),
            'closest' => TierProgress::closest($progress->dealers($request->user(), now())),
        ]);
    }

    /** Capoarea: i suoi agenti, i dealer sotto di loro e gli ordini, in sola lettura. */
    public function areaHead(Request $request, AreaSummary $summary, ProductionReport $report, AgentEarnings $earnings, AreaHeadEarnings $mine, TierProgress $progress)
    {
        $user = $request->user();
        $areaHead = $user->areaHead()->firstOrFail();
        $agents = Agent::query()->visibleTo($user)->with('user')->withCount('dealers')->get()->sortBy('user.name');
        $data = $summary->for($user);
        // Produzione del mese per agente: si raggruppano le righe già filtrate per visibilità.
        $byAgent = $data['lines']->groupBy(fn ($l) => $l['dealer']->agent_id)
            ->map(fn ($lines) => $report->totals($lines));

        $myYtd = $mine->yearToDate($areaHead);

        return view('area.areahead', $data + [
            'areaHead' => $areaHead,
            'myYtd' => $myYtd['total'],
            'myMonth' => end($myYtd['months']),
            'missingTargets' => AreaHeadEarnings::targetOf($areaHead, now())['missing'],
            'agents' => $agents->sortByDesc(fn ($a) => $byAgent->get($a->id)['derived']['activations'] ?? 0)->values(),
            'byAgent' => $byAgent,
            // Compensi dei suoi agenti, in sola lettura (la gerarchia: vede chi sta sotto di lui).
            'agentEarnings' => $agents->mapWithKeys(function (Agent $a) use ($earnings) {
                $ytd = $earnings->yearToDate($a);

                return [$a->id => ['ytd' => $ytd['total'], 'month' => end($ytd['months'])]];
            }),
            'dealers' => Dealer::query()->visibleTo($user)->with(['agent.user', 'user'])->orderBy('business_name')->get(),
            'ordersCount' => Order::query()->visibleTo($user)->count(),
            'closest' => TierProgress::closest($progress->dealers($user, now())),
        ]);
    }

    /** Pagina provvisoria per le funzioni non ancora costruite (invio contratti). */
    public function comingSoon(Request $request, string $feature)
    {
        $titles = ['invia-contratto' => 'Invia contratto al back office'];
        abort_unless(isset($titles[$feature]), 404);

        return view('area.coming-soon', ['title' => $titles[$feature]]);
    }

    /** Schede visibili: i servizi in effepi.hidden_services restano nel codice ma non si vedono. */
    public static function visibleTabs(): array
    {
        return array_diff_key(self::TABS, array_flip((array) config('effepi.hidden_services', [])));
    }

    private function shared(Request $request): array
    {
        $tabs = self::visibleTabs();
        $tab = array_key_exists($request->query('scheda'), $tabs) ? $request->query('scheda') : 'optima';

        return [
            'tab' => $tab,
            'tabs' => $tabs,
            'activePromos' => Promo::query()->active()->count(),
            'runningContests' => Contest::query()->where('active', true)->whereDate('ends_on', '>=', now()->toDateString())->orderBy('ends_on')->get(),
            'promos' => $tab === 'promo' ? Promo::query()->active()->orderBy('ends_at')->get() : collect(),
            'showcase' => $tab === 'promo' && ! in_array('sharers', (array) config('effepi.hidden_services', []), true)
                ? ShowcaseProduct::query()->whereNotNull('name')->whereNotNull('url')->orderBy('position')->get()
                : collect(),
        ];
    }
}
