<?php

namespace App\Services;

use App\Models\CompensationOperator;
use App\Models\Dealer;
use App\Models\OperatorContract;
use App\Models\PayPlan;
use App\Models\ProductionRow;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Avanzamento verso lo scaglione successivo (richiesta di Laura del 16/12/2026), per i dealer che l'utente può vedere.
 * Per ogni voce a scaglioni dei piani del dealer (una riga per gruppo di conteggio): pezzi fatti nel mese, scaglione attuale,
 * prossimo scaglione, quanti pezzi mancano e quanto rende in più raggiungerlo sulle pratiche già fatte. Importi in centesimi.
 */
class TierProgress
{
    public function __construct(
        private readonly EarningsCalculator $calculator = new EarningsCalculator,
        private readonly PlanEngine $engine = new PlanEngine,
        private readonly PlanResolver $plans = new PlanResolver,
    ) {}

    /**
     * @return Collection<int, array{dealer: Dealer, operator: string, plan: string, label: string, done: int, current: ?float, next_from: ?float, next: ?float, missing: ?int, extra: int, max: bool}>
     */
    public function dealers(User $user, Carbon $month, ?array $dealerIds = null): Collection
    {
        $from = $month->copy()->startOfMonth();
        $to = $from->copy()->endOfMonth();
        $dealers = Dealer::query()->visibleTo($user)->when($dealerIds !== null, fn ($q) => $q->whereIn('id', $dealerIds))
            ->with('agent.user')->orderBy('business_name')->get();
        $rows = ProductionRow::query()->whereIn('dealer_id', $dealers->pluck('id'))
            ->whereBetween('signed_at', [$from->toDateString(), $to->toDateString()])->get()->groupBy('dealer_id');
        $contracts = OperatorContract::query()->whereIn('dealer_id', $dealers->pluck('id'))
            ->whereBetween('signed_at', [$from->toDateString(), $to->toDateString()])->get()->groupBy('dealer_id');
        $operators = CompensationOperator::query()->where('active', true)->orderBy('name')->get();

        $out = collect();
        foreach ($dealers as $dealer) {
            $mine = $rows->get($dealer->id, collect());
            foreach (PlanResolver::flat($this->plans->forDealer($dealer, $from)) as $plan) {
                $this->lines($out, $dealer, 'Optima', $plan, $this->calculator->pieces($mine, $plan));
            }
            foreach ($operators as $op) {
                $pieces = $contracts->get($dealer->id, collect())->where('compensation_operator_id', $op->id)
                    ->map(fn ($c) => ['service' => $c->product, 'qty' => (int) $c->quantity, 'mnp' => 0, 'consumer' => null, 'ref' => $c->id])->values()->all();
                foreach (PlanResolver::flat($this->plans->forDealer($dealer, $from, $op->id)) as $plan) {
                    $this->lines($out, $dealer, $op->name, $plan, $pieces);
                }
            }
        }

        return $out;
    }

    /** Le più vicine allo scaglione successivo (escluse quelle già al massimo e quelle senza pezzi). */
    public static function closest(Collection $lines, int $limit = 5): Collection
    {
        return $lines->filter(fn ($l) => ! $l['max'] && $l['missing'] !== null && $l['done'] > 0)
            ->sortBy([['missing', 'asc'], ['extra', 'desc']])->take($limit)->values();
    }

    private function lines(Collection $out, Dealer $dealer, string $operator, PayPlan $plan, array $pieces): void
    {
        $res = $this->engine->compute($plan, $pieces);
        foreach (collect($res['items'])->filter(fn ($l) => $l['item']->tiers->isNotEmpty())->groupBy(fn ($l) => $l['item']->groupKey()) as $group) {
            $count = (int) $group->first()['group_count'];
            // Prossima soglia: la più bassa tra le voci del gruppo che sta sopra ai pezzi fatti.
            $nextFrom = $group->map(fn ($l) => $l['item']->tiers->sortBy('min_qty')->first(fn ($t) => $t->min_qty > $count + 1e-9)?->min_qty)->filter(fn ($v) => $v !== null)->min();
            $first = $group->first()['item'];
            $cur = $first->tierFor($count);
            $nxt = $nextFrom !== null ? $first->tierFor((float) $nextFrom) : null;
            $extra = 0;
            if ($nextFrom !== null) {
                foreach ($group as $l) {
                    if ($l['item']->tier_mode === 'progressive') {
                        continue; // nel progressivo le pratiche già fatte non cambiano importo
                    }
                    $a = $l['item']->tierFor($count);
                    $b = $l['item']->tierFor((float) $nextFrom);
                    $extra += (int) round($l['qty'] * (($b->amount ?? 0) - ($a->amount ?? 0)) * 100 + $l['mnp'] * (($b->mnp_amount ?? 0) - ($a->mnp_amount ?? 0)) * 100)
                        + (int) round((($b->bonus ?? 0) - ($a->bonus ?? 0)) * 100);
                }
            }
            $out->push([
                'dealer' => $dealer, 'operator' => $operator, 'plan' => $plan->name,
                'label' => $group->map(fn ($l) => $l['item']->label)->join(' + '),
                'done' => $count, 'current' => $cur?->amount, 'current_range' => $cur?->rangeLabel(),
                'next_from' => $nextFrom !== null ? (float) $nextFrom : null, 'next' => $nxt?->amount, 'next_range' => $nxt?->rangeLabel(),
                'missing' => $nextFrom !== null ? max(0, (int) ceil($nextFrom - 1e-9) - $count) : null,
                'extra' => max(0, $extra), 'max' => $nextFrom === null,
            ]);
        }
    }
}
