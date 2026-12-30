<?php

namespace App\Services;

use App\Models\Agent;
use App\Models\AreaHead;
use App\Models\PayPlan;
use App\Models\PayPlanItem;
use App\Models\Target;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Calcolo comune ai compensi di agenti (AgentEarnings) e capoarea (AreaHeadEarnings), dal loro piano compensi:
 * fisso (per gli agenti a fasce sul target di luce e gas) + provvigioni a pezzo (fascia per prodotto in base al target del mese, applicata a tutti i pezzi)
 * + bonus se tutti i target sono al 100% + premio trimestrale se il 100% è raggiunto nei 3 mesi del trimestre.
 * Gli storni dell'invito Optima → Effepi tolgono la provvigione dei pezzi stornati (InviteReversals).
 * I pezzi sono le attivazioni dei dealer che la persona vede (ReportDealer, data di stipula). Importi in centesimi.
 *
 * @template T of Agent|AreaHead
 */
abstract class NetworkEarnings
{
    public function __construct(protected readonly ProductionReport $report, protected readonly PlanResolver $plans = new PlanResolver) {}

    /** @return array{main: ?PayPlan, additive: array<int, PayPlan>} */
    abstract protected function picked(Agent|AreaHead $who, Carbon $month): array;

    /**
     * Target del mese voce per voce (null = non assegnato).
     *
     * @return array<string, ?int>
     */
    abstract protected function targets(Agent|AreaHead $who, Carbon $month): array;

    /** Altri compensi del mese fuori dal piano (margine sugli ordini), in centesimi. */
    protected function others(Agent|AreaHead $who, Carbon $month): int
    {
        return 0;
    }

    /** Quota sugli acquisti Sharers dei propri dealer nel mese, in centesimi. */
    protected function sharers(Agent|AreaHead $who, Carbon $month): int
    {
        return 0;
    }

    /**
     * @param  T  $who
     * @return array{month: Carbon, done: array<string,int>, target: array<string,?int>, percent: array<string,?float>,
     *     bands: array<string,array>, commissions: array<string,int>, fixed: int, bonus: int, quarterly: int, total: int,
     *     all_targets_met: bool, has_target: bool, missed: int, at_target: int}
     */
    public function month(Agent|AreaHead $who, Carbon $month, ?array $plan = null): array
    {
        $month = $month->copy()->startOfMonth();
        $extraPlans = [];
        if ($plan === null) {
            $picked = $this->picked($who, $month);
            $plan = AgentPlan::fromPlan($picked['main']);
            $extraPlans = array_map(fn ($p) => AgentPlan::fromPlan($p), $picked['additive']);
        }
        [$done, $reversed] = $this->activity($who->user, $month, $plan);
        $assigned = $this->targets($who, $month);
        $metrics = Target::AGENT_METRICS;

        $targets = [];
        $percent = [];
        foreach (array_keys(PayPlanItem::AGENT_METRICS) as $m) {
            $targets[$m] = in_array($m, $metrics, true) ? ($assigned[$m] ?? null) : null;
            $percent[$m] = $targets[$m] ? round($done[$m] / $targets[$m] * 100, 1) : null;
        }
        $hasTarget = array_filter($targets, fn ($t) => $t !== null) !== [];
        $allMet = $hasTarget && collect($metrics)->every(fn ($m) => $targets[$m] !== null && ($targets[$m] === 0 || $done[$m] >= $targets[$m]));

        [$bands, $commissions, $atTarget] = $this->commissions($plan, $done, $percent);
        $progress = $this->progress($plan, $done, $targets, $percent);
        $sum = array_sum($commissions);

        $fixedPercent = $percent[AgentPlan::FIXED_METRIC];
        [$fixedAmount, $fixedTier] = AgentPlan::fixed($plan, $fixedPercent);
        $fixed = (int) round($fixedAmount * 100);
        $fixedAtTarget = (int) round(AgentPlan::fixed($plan, 100.0)[0] * 100);
        $bonus = $allMet ? (int) round($plan['bonus'] * 100) : 0;
        $quarterly = $this->quarterly($who, $month, $plan, $allMet);
        $others = $this->others($who, $month);
        $sharers = $this->sharers($who, $month);

        // Piani aggiuntivi: le loro provvigioni, il loro fisso e il loro bonus si sommano.
        $extra = [];
        foreach ($extraPlans as $xp) {
            $c = array_sum($this->commissions($xp, $done, $percent)[1]) + (int) round(AgentPlan::fixed($xp, $fixedPercent)[0] * 100) + ($allMet ? (int) round($xp['bonus'] * 100) : 0);
            if ($c) {
                $extra[] = ['name' => $xp['name'], 'cents' => $c];
            }
        }
        $extraSum = array_sum(array_column($extra, 'cents'));
        // Storni dell'invito Optima → Effepi del mese (non quando si rileggono i mesi passati per il premio trimestrale).
        $reversal = isset($picked) ? $this->reversal($who, $reversed) : 0;

        return [
            'month' => $month,
            'plan_name' => $plan['name'] ?? '',
            'done' => $done,
            'target' => $targets,
            'percent' => $percent,
            'bands' => $bands,
            'commissions' => $commissions,
            'fixed' => $fixed,
            'fixed_tier' => $fixedTier ? $this->fixedTier($plan, $fixedTier, $done, $targets) : null,
            'bonus' => $bonus,
            'quarterly' => $quarterly,
            'other_operators' => $others,
            'sharers' => $sharers,
            'extra_plans' => $extra,
            'reversal' => $reversal,
            'reversal_count' => $reversed->count(),
            'progress' => $progress,
            'total' => $fixed + $sum + $bonus + $quarterly + $others + $sharers + $extraSum + $reversal,
            'all_targets_met' => $allMet,
            'has_target' => $hasTarget,
            // "Quanto perdi se non raggiungi l'obiettivo": provvigioni e fisso alla fascia del 100% e bonus mancanti.
            'missed' => $allMet ? 0 : ($atTarget - $sum) + max(0, $fixedAtTarget - $fixed) + (int) round($plan['bonus'] * 100),
            'at_target' => $atTarget,
        ];
    }

    /**
     * Fascia del fisso raggiunta e la prossima: quanti contratti di luce e gas mancano (null senza target).
     *
     * @return array{from: float, percent: ?float, next: ?array{from: float, amount: float}, missing: ?int}
     */
    private function fixedTier(array $plan, array $tier, array $done, array $targets): array
    {
        $k = AgentPlan::FIXED_METRIC;
        $target = $targets[$k] ?? 0;
        $next = collect($plan['fixed_tiers'])->first(fn ($t) => $t['from'] > $tier['from']);

        return [
            'from' => $tier['from'],
            'percent' => $target ? round($done[$k] / $target * 100, 1) : null,
            'next' => $next,
            'missing' => $next && $target ? max(0, (int) ceil($target * $next['from'] / 100 - 1e-9) - $done[$k]) : null,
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
    public function yearToDate(Agent|AreaHead $who, ?Carbon $until = null): array
    {
        $until = ($until ?? now())->copy()->startOfMonth();
        $months = [];
        for ($m = $until->copy()->startOfYear(); $m->lte($until); $m->addMonth()) {
            $months[$m->format('Y-m')] = $this->month($who, $m); // il piano può cambiare da un mese all'altro
        }

        return ['total' => array_sum(array_column($months, 'total')), 'months' => $months];
    }

    /**
     * Provvigioni a pezzo da restituire per i contratti stornati: ogni pezzo alla tariffa che aveva nel suo mese di stipula
     * (piano principale e aggiuntivi). Fisso, bonus e premi già maturati non si toccano.
     *
     * @param  Collection<int, array>  $reversed  righe di InviteReversals
     */
    private function reversal(Agent|AreaHead $who, Collection $reversed): int
    {
        $sum = 0.0;
        foreach ($reversed->groupBy(fn ($r) => $r['signed_month']->format('Y-m')) as $entries) {
            $month = $entries->first()['signed_month'];
            $picked = $this->picked($who, $month);
            $plans = array_map(fn ($p) => AgentPlan::fromPlan($p), array_filter([$picked['main'], ...$picked['additive']]));
            if (! $plans) {
                continue;
            }
            [$done] = $this->activity($who->user, $month, $plans[0]);
            $targets = $this->targets($who, $month);
            $pieces = array_fill_keys(EarningsCalculator::METRICS, 0);
            foreach ($entries as $r) {
                foreach ($r['metrics'] as $k => $v) {
                    $pieces[$k] += $v;
                }
            }
            $pieces['luce_gas'] = $pieces['luce'] + $pieces['gas'];
            foreach ($plans as $plan) {
                foreach ($plan['items'] as $item) {
                    $k = $item['key'];
                    $target = in_array($k, Target::AGENT_METRICS, true) ? ($targets[$k] ?? null) : null;
                    $value = $item['basis'] === 'target' ? ($target ? round($done[$k] / $target * 100, 1) : null) : (float) ($done[$k] ?? 0);
                    $sum += ($pieces[$k] ?? 0) * (AgentPlan::tier($item, $value)['amount'] ?? 0);
                }
            }
        }

        return -(int) round($sum * 100);
    }

    /**
     * Pezzi del mese dei dealer che la persona vede (SIM e MNP, luce, gas, fibra e con portabilità, dealer produttivi) e storni del mese.
     *
     * @return array{0: array<string,int>, 1: Collection<int, array>}
     */
    private function activity(?User $user, Carbon $month, array $plan): array
    {
        $range = new DateRange('month', $month->copy(), $month->copy()->endOfMonth()->startOfDay(), ['month' => $month->format('Y-m')]);
        $lines = $user ? $this->report->build($user, $range) : collect();
        $t = $this->report->totals($lines);

        return [[
            'productive_dealers' => $lines->filter(fn ($l) => $l['derived']['activations'] >= max(1, (int) $plan['productive_min']))->count(),
            'sim' => $t['metrics']['sim'],
            'sim_mnp' => $t['metrics']['sim_mnp'],
            'luce' => $t['metrics']['luce'],
            'gas' => $t['metrics']['gas'],
            'luce_gas' => $t['derived']['luce_gas'],
            'fibra' => $t['metrics']['fibra'],
            'fibra_mnp' => $t['metrics']['fibra_mnp'],
        ], $lines->flatMap(fn ($l) => $l['reversals'])->values()];
    }

    /** Premio trimestrale: maturato nell'ultimo mese del trimestre se tutti e 3 i mesi hanno tutti i target al 100%. */
    private function quarterly(Agent|AreaHead $who, Carbon $month, array $plan, bool $thisMonthMet): int
    {
        if ($month->month % 3 !== 0 || ! $thisMonthMet) {
            return 0;
        }
        foreach ([2, 1] as $back) {
            $m = $month->copy()->subMonthsNoOverflow($back);
            if (! $this->month($who, $m, ['quarterly' => 0] + $plan)['all_targets_met']) {
                return 0;
            }
        }

        return (int) round($plan['quarterly'] * 100);
    }
}
