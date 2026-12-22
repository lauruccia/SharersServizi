<?php

namespace App\Http\Controllers;

use App\Models\Agent;
use App\Models\AreaHead;
use App\Models\PayPlanItem;
use App\Services\AgentEarnings;
use App\Services\AreaHeadEarnings;
use App\Services\TierProgress;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Carbon;

/**
 * Avanzamento scaglioni: dealer, agenti, capoarea e back office vedono a che scaglione sono e quanto manca al successivo,
 * per sé e per chi sta sotto di loro (scope visibleTo). Ogni voce è spiegata a parole e con il calcolo completo;
 * filtri (dealer, agente, operatore, voce, stato) e pagine da 15 dealer per non avere pagine chilometriche.
 */
class TierProgressController extends Controller
{
    public const STATES = ['' => 'Tutti', 'salire' => 'Hanno pezzi e possono salire', 'zero' => 'Ancora a zero', 'massimo' => 'Allo scaglione più alto'];

    public function index(Request $request, TierProgress $progress, AgentEarnings $earnings, AreaHeadEarnings $headEarnings)
    {
        $user = $request->user();
        $month = preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', (string) $request->query('mese'))
            ? Carbon::createFromFormat('!Y-m', $request->query('mese')) : now()->startOfMonth();
        $all = $progress->dealers($user, $month);

        $f = [
            'dealer' => (int) $request->query('dealer') ?: null,
            'agente' => (int) $request->query('agente') ?: null,
            'operatore' => (string) $request->query('operatore', ''),
            'voce' => array_key_exists((string) $request->query('voce'), PayPlanItem::CATEGORIES) ? (string) $request->query('voce') : '',
            'stato' => $request->query('vicini') ? 'salire' : (array_key_exists((string) $request->query('stato'), self::STATES) ? (string) $request->query('stato') : ''),
            'calcoli' => (bool) $request->query('calcoli'),
        ];
        $lines = $all
            ->when($f['dealer'], fn ($c) => $c->filter(fn ($l) => $l['dealer']->id === $f['dealer']))
            ->when($f['agente'], fn ($c) => $c->filter(fn ($l) => (int) $l['dealer']->agent_id === $f['agente']))
            ->when($f['operatore'] !== '', fn ($c) => $c->where('operator', $f['operatore']))
            ->when($f['voce'] !== '', fn ($c) => $c->where('category', $f['voce']))
            ->when($f['stato'] === 'salire', fn ($c) => $c->filter(fn ($l) => ! $l['max'] && $l['done'] > 0))
            ->when($f['stato'] === 'zero', fn ($c) => $c->filter(fn ($l) => $l['done'] === 0))
            ->when($f['stato'] === 'massimo', fn ($c) => $c->filter(fn ($l) => $l['max']))
            ->values();

        // Una scheda per dealer: prima chi è più vicino a salire, poi in ordine alfabetico.
        $groups = $lines->groupBy(fn ($l) => $l['dealer']->id)
            ->map(fn ($ls) => ['dealer' => $ls->first()['dealer'], 'gain' => (int) $ls->where('max', false)->where('done', '>', 0)->sum('gain'),
                'lines' => $ls->sortBy([[fn ($a, $b) => ($b['done'] > 0) <=> ($a['done'] > 0)], ['max', 'asc'], ['missing', 'asc'], ['gain', 'desc']])->values()])
            ->sortBy([['gain', 'desc'], [fn ($a, $b) => strcasecmp($a['dealer']->business_name, $b['dealer']->business_name)]])->values();
        $page = max(1, (int) $request->query('page', 1));
        $dealers = new LengthAwarePaginator($groups->forPage($page, 15)->values(), $groups->count(), 15, $page,
            ['path' => $request->url(), 'query' => $request->query()]);

        // Agenti: l'agente vede sé stesso, il capoarea i suoi agenti, il back office tutti.
        $agents = $user->role === 'dealer' ? collect() : Agent::query()->visibleTo($user)->with('user')->get()->sortBy('user.name')->values();
        $backOffice = in_array($user->role, ['admin', 'superadmin'], true);

        // Capoarea: vede sé stesso, il back office tutti (non quando si filtra un agente).
        $heads = match (true) {
            (bool) $f['agente'] => collect(),
            $backOffice => AreaHead::query()->with('user')->get()->sortBy('user.name')->values(),
            $user->role === 'capoarea' => AreaHead::query()->with('user')->where('user_id', $user->id)->get(),
            default => collect(),
        };

        return view('production.progress', [
            'headRows' => $heads->map(fn (AreaHead $h) => ['agent' => $h, 'res' => $headEarnings->month($h, $month)]),
            'month' => $month,
            'dealers' => $dealers,
            'filters' => $f,
            'dealerOptions' => $all->pluck('dealer')->unique('id')->sortBy('business_name')->values(),
            'agentOptions' => $agents,
            'operatorOptions' => $all->pluck('operator')->unique()->sort()->values(),
            'losses' => $backOffice ? TierProgress::losses($lines) : collect(),
            'agentRows' => ($f['agente'] ? $agents->where('id', $f['agente']) : $agents)->map(fn (Agent $a) => ['agent' => $a, 'res' => $earnings->month($a, $month)]),
            'onlyClose' => $f['stato'] === 'salire',
        ]);
    }
}
