<?php

namespace App\Services;

use App\Models\Agent;
use App\Models\Order;
use App\Models\OtherOperator;
use App\Models\Target;
use Illuminate\Support\Carbon;

/**
 * Compensi di un agente in un mese, dal piano compensi agenti:
 * fisso + provvigioni a pezzo (fascia per prodotto in base al target del mese, applicata a tutti i pezzi)
 * + bonus se tutti i target sono al 100% + premio trimestrale se il 100% è raggiunto nei 3 mesi del trimestre.
 * I pezzi sono le attivazioni dei dealer del suo portafoglio (ReportDealer, data di stipula). Importi in centesimi.
 * In più il margine sulle SIM altri operatori ordinate dai suoi dealer (o da lui per loro) nel mese dell'ordine.
 */
class AgentEarnings
{
    public function __construct(private readonly ProductionReport $report, private readonly OrderPricing $pricing) {}

    /**
     * @return array{month: Carbon, done: array<string,int>, target: array<string,?int>, percent: array<string,?float>,
     *     bands: array<string,array>, commissions: array<string,int>, fixed: int, bonus: int, quarterly: int, total: int,
     *     all_targets_met: bool, has_target: bool, missed: int, at_target: int}
     */
    public function month(Agent $agent, Carbon $month, ?array $plan = null): array
    {
        $plan ??= AgentPlan::get();
        $month = $month->copy()->startOfMonth();
        $done = $this->done($agent, $month, $plan);
        $target = Target::forAgent($agent->id, $month);
        $metrics = Target::AGENT_METRICS;

        $targets = [];
        $percent = [];
        foreach ($metrics as $m) {
            $targets[$m] = $target?->$m;
            $percent[$m] = $targets[$m] ? round($done[$m] / $targets[$m] * 100, 1) : null;
        }
        $allMet = $target !== null && collect($metrics)->every(fn ($m) => $targets[$m] !== null && ($targets[$m] === 0 || $done[$m] >= $targets[$m]));

        $bands = [];
        $commissions = [];
        $atTarget = 0;
        $targetBand = AgentPlan::targetBand($plan);
        foreach (array_keys(AgentPlan::PRODUCTS) as $p) {
            $bands[$p] = AgentPlan::band($plan, $percent[$p]);
            $commissions[$p] = (int) round($done[$p] * $bands[$p][$p] * 100);
            // Quanto renderebbero gli stessi pezzi alla fascia del 100% (se la fascia attuale è più bassa).
            $atTarget += (int) round($done[$p] * max($bands[$p][$p], $targetBand[$p]) * 100);
        }

        $fixed = (int) round($plan['fixed'] * 100);
        $bonus = $allMet ? (int) round($plan['bonus'] * 100) : 0;
        $quarterly = $this->quarterly($agent, $month, $plan, $allMet);
        $sum = array_sum($commissions);
        $others = $this->otherOperators($agent, $month);

        return [
            'month' => $month,
            'done' => $done,
            'target' => $targets,
            'percent' => $percent,
            'bands' => $bands,
            'commissions' => $commissions,
            'fixed' => $fixed,
            'bonus' => $bonus,
            'quarterly' => $quarterly,
            'other_operators' => $others,
            'total' => $fixed + $sum + $bonus + $quarterly + $others,
            'all_targets_met' => $allMet,
            'has_target' => $target !== null,
            // "Quanto perdi se non raggiungi l'obiettivo": provvigioni alla fascia del 100% e bonus mancanti.
            'missed' => $allMet ? 0 : ($atTarget - $sum) + (int) round($plan['bonus'] * 100),
            'at_target' => $atTarget,
        ];
    }

    /**
     * Somma dei compensi dal 1° gennaio al mese dato compreso.
     *
     * @return array{total: int, months: array<string, array>}
     */
    public function yearToDate(Agent $agent, ?Carbon $until = null): array
    {
        $until = ($until ?? now())->copy()->startOfMonth();
        $plan = AgentPlan::get();
        $months = [];
        for ($m = $until->copy()->startOfYear(); $m->lte($until); $m->addMonth()) {
            $months[$m->format('Y-m')] = $this->month($agent, $m, $plan);
        }

        return ['total' => array_sum(array_column($months, 'total')), 'months' => $months];
    }

    /** Margine agente sulle SIM altri operatori degli ordini del mese (valore salvato sulla riga, o listino attuale per gli ordini vecchi). */
    private function otherOperators(Agent $agent, Carbon $month): int
    {
        $orders = Order::query()->where('agent_id', $agent->id)->where('type', 'altri_operatori')
            ->whereDate('order_date', '>=', $month->toDateString())->whereDate('order_date', '<=', $month->copy()->endOfMonth()->toDateString())
            ->with('items')->get();
        if ($orders->isEmpty()) {
            return 0;
        }
        $operators = OtherOperator::query()->with('tiers')->get();
        $sum = 0.0;
        foreach ($orders->flatMap->items as $item) {
            if ($item->agent_margin !== null) {
                $sum += (float) $item->agent_margin;
            } elseif ($op = $operators->first(fn ($o) => $o->id === $item->other_operator_id || str_starts_with($item->description, 'SIM '.$o->name.' '))) {
                $sum += $this->pricing->otherOperatorMargins($op, (int) $item->quantity)['agent_margin'];
            }
        }

        return (int) round($sum * 100);
    }

    /** Pezzi del mese: SIM, luce + gas, fibra attive e dealer produttivi del portafoglio. */
    private function done(Agent $agent, Carbon $month, array $plan): array
    {
        $range = new DateRange('month', $month->copy(), $month->copy()->endOfMonth()->startOfDay(), ['month' => $month->format('Y-m')]);
        $lines = $agent->user ? $this->report->build($agent->user, $range) : collect();
        $t = $this->report->totals($lines);

        return [
            'productive_dealers' => $lines->filter(fn ($l) => $l['derived']['activations'] >= max(1, (int) $plan['productive_min']))->count(),
            'sim' => $t['metrics']['sim'],
            'luce_gas' => $t['derived']['luce_gas'],
            'fibra' => $t['metrics']['fibra'],
        ];
    }

    /** Premio trimestrale: maturato nell'ultimo mese del trimestre se tutti e 3 i mesi hanno tutti i target al 100%. */
    private function quarterly(Agent $agent, Carbon $month, array $plan, bool $thisMonthMet): int
    {
        if ($month->month % 3 !== 0 || ! $thisMonthMet) {
            return 0;
        }
        foreach ([2, 1] as $back) {
            $m = $month->copy()->subMonthsNoOverflow($back);
            if (! $this->month($agent, $m, ['quarterly' => 0] + $plan)['all_targets_met']) {
                return 0;
            }
        }

        return (int) round($plan['quarterly'] * 100);
    }
}
