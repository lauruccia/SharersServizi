<?php

namespace App\Services;

use App\Models\Agent;
use App\Models\Order;
use App\Models\OtherOperator;
use App\Models\PayPlanItem;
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
    public function __construct(private readonly ProductionReport $report, private readonly OrderPricing $pricing, private readonly PlanResolver $plans = new PlanResolver) {}

    /**
     * @return array{month: Carbon, done: array<string,int>, target: array<string,?int>, percent: array<string,?float>,
     *     bands: array<string,array>, commissions: array<string,int>, fixed: int, bonus: int, quarterly: int, total: int,
     *     all_targets_met: bool, has_target: bool, missed: int, at_target: int}
     */
    public function month(Agent $agent, Carbon $month, ?array $plan = null): array
    {
        $month = $month->copy()->startOfMonth();
        $extraPlans = [];
        if ($plan === null) {
            $picked = $this->plans->forAgent($agent, $month);
            $plan = AgentPlan::fromPlan($picked['main']);
            $extraPlans = array_map(fn ($p) => AgentPlan::fromPlan($p), $picked['additive']);
        }
        $done = $this->done($agent, $month, $plan);
        $target = Target::forAgent($agent->id, $month);
        $metrics = Target::AGENT_METRICS;

        $targets = [];
        $percent = [];
        foreach (array_keys(PayPlanItem::AGENT_METRICS) as $m) {
            $targets[$m] = in_array($m, $metrics, true) ? $target?->$m : null;
            $percent[$m] = $targets[$m] ? round($done[$m] / $targets[$m] * 100, 1) : null;
        }
        $allMet = $target !== null && collect($metrics)->every(fn ($m) => $targets[$m] !== null && ($targets[$m] === 0 || $done[$m] >= $targets[$m]));

        [$bands, $commissions, $atTarget] = $this->commissions($plan, $done, $percent);
        $progress = $this->progress($plan, $done, $targets, $percent);
        $sum = array_sum($commissions);

        $fixed = (int) round($plan['fixed'] * 100);
        $bonus = $allMet ? (int) round($plan['bonus'] * 100) : 0;
        $quarterly = $this->quarterly($agent, $month, $plan, $allMet);
        $others = $this->otherOperators($agent, $month);

        // Piani aggiuntivi: le loro provvigioni, il loro fisso e il loro bonus si sommano.
        $extra = [];
        foreach ($extraPlans as $xp) {
            $c = array_sum($this->commissions($xp, $done, $percent)[1]) + (int) round($xp['fixed'] * 100) + ($allMet ? (int) round($xp['bonus'] * 100) : 0);
            if ($c) {
                $extra[] = ['name' => $xp['name'], 'cents' => $c];
            }
        }
        $extraSum = array_sum(array_column($extra, 'cents'));

        return [
            'month' => $month,
            'plan_name' => $plan['name'] ?? '',
            'done' => $done,
            'target' => $targets,
            'percent' => $percent,
            'bands' => $bands,
            'commissions' => $commissions,
            'fixed' => $fixed,
            'bonus' => $bonus,
            'quarterly' => $quarterly,
            'other_operators' => $others,
            'extra_plans' => $extra,
            'progress' => $progress,
            'total' => $fixed + $sum + $bonus + $quarterly + $others + $extraSum,
            'all_targets_met' => $allMet,
            'has_target' => $target !== null,
            // "Quanto perdi se non raggiungi l'obiettivo": provvigioni alla fascia del 100% e bonus mancanti.
            'missed' => $allMet ? 0 : ($atTarget - $sum) + (int) round($plan['bonus'] * 100),
            'at_target' => $atTarget,
        ];
    }

    /**
     * Avanzamento verso lo scaglione successivo di ogni voce del piano: quanti pezzi mancano e quanto rende in più.
     *
     * @return array<int, array{key: string, label: string, basis: string, done: int, target: ?int, percent: ?float, current: ?array, next: ?array, missing: ?int, extra: int}>
     */
    private function progress(array $plan, array $done, array $targets, array $percent): array
    {
        $out = [];
        foreach ($plan['items'] as $item) {
            $k = $item['key'];
            $pieces = (int) ($done[$k] ?? 0);
            $onTarget = $item['basis'] === 'target';
            $value = $onTarget ? ($percent[$k] ?? null) : (float) $pieces;
            $current = AgentPlan::tier($item, $value);
            $next = collect($item['tiers'])->first(fn ($t) => $t['from'] > ($value ?? ($onTarget ? -1 : 0)) + 1e-9 && (! $current || $t['from'] > $current['from']));
            $missing = null;
            if ($next) {
                $missing = $onTarget
                    ? (($targets[$k] ?? 0) > 0 ? max(0, (int) ceil($targets[$k] * $next['from'] / 100 - 1e-9) - $pieces) : null)
                    : max(0, (int) ceil($next['from'] - 1e-9) - $pieces);
            }
            $out[] = [
                'key' => $k, 'label' => $item['label'], 'basis' => $item['basis'], 'done' => $pieces, 'target' => $targets[$k] ?? null,
                'percent' => $percent[$k] ?? null, 'current' => $current, 'next' => $next, 'missing' => $missing,
                'extra' => $next ? (int) round($pieces * max(0, $next['amount'] - ($current['amount'] ?? 0)) * 100) : 0,
            ];
        }

        return $out;
    }

    /**
     * Provvigioni a pezzo per voce: scaglione sul % del target (o sulla quantità), applicato a tutti i pezzi del mese.
     *
     * @return array{0: array<string, array>, 1: array<string, int>, 2: int}
     */
    private function commissions(array $plan, array $done, array $percent): array
    {
        $bands = [];
        $commissions = [];
        $atTarget = 0;
        foreach ($plan['items'] as $item) {
            $k = $item['key'];
            $pieces = (int) ($done[$k] ?? 0);
            $tier = AgentPlan::tier($item, $item['basis'] === 'target' ? ($percent[$k] ?? null) : (float) $pieces);
            $amount = $tier['amount'] ?? 0.0;
            $bands[$k] = ['from' => $tier['from'] ?? 0, $k => $amount, 'basis' => $item['basis']];
            $commissions[$k] = ($commissions[$k] ?? 0) + (int) round($pieces * $amount * 100);
            // Quanto renderebbero gli stessi pezzi alla fascia del 100% (se la fascia attuale è più bassa).
            $full = $item['basis'] === 'target' ? (AgentPlan::tier($item, 100.0)['amount'] ?? 0) : $amount;
            $atTarget += (int) round($pieces * max($amount, $full) * 100);
        }

        return [$bands, $commissions, $atTarget];
    }

    /**
     * Somma dei compensi dal 1° gennaio al mese dato compreso.
     *
     * @return array{total: int, months: array<string, array>}
     */
    public function yearToDate(Agent $agent, ?Carbon $until = null): array
    {
        $until = ($until ?? now())->copy()->startOfMonth();
        $months = [];
        for ($m = $until->copy()->startOfYear(); $m->lte($until); $m->addMonth()) {
            $months[$m->format('Y-m')] = $this->month($agent, $m); // il piano può cambiare da un mese all'altro
        }

        return ['total' => array_sum(array_column($months, 'total')), 'months' => $months];
    }

    /** Margine agente sulle SIM altri operatori degli ordini del mese (valore salvato sulla riga, o listino attuale per gli ordini vecchi). */
    private function otherOperators(Agent $agent, Carbon $month): int
    {
        $orders = Order::query()->where('agent_id', $agent->id)->where('type', 'altri_operatori')->notCancelled()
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

    /** Pezzi del mese dei dealer del portafoglio: SIM (e MNP), luce, gas, fibra (e con portabilità), dealer produttivi. */
    private function done(Agent $agent, Carbon $month, array $plan): array
    {
        $range = new DateRange('month', $month->copy(), $month->copy()->endOfMonth()->startOfDay(), ['month' => $month->format('Y-m')]);
        $lines = $agent->user ? $this->report->build($agent->user, $range) : collect();
        $t = $this->report->totals($lines);

        return [
            'productive_dealers' => $lines->filter(fn ($l) => $l['derived']['activations'] >= max(1, (int) $plan['productive_min']))->count(),
            'sim' => $t['metrics']['sim'],
            'sim_mnp' => $t['metrics']['sim_mnp'],
            'luce' => $t['metrics']['luce'],
            'gas' => $t['metrics']['gas'],
            'luce_gas' => $t['derived']['luce_gas'],
            'fibra' => $t['metrics']['fibra'],
            'fibra_mnp' => $t['metrics']['fibra_mnp'],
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
