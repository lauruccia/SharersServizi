<?php

namespace App\Services;

use App\Models\CompensationOperator;
use App\Models\OperatorContract;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Compensi dealer degli altri operatori: per operatore e dealer si prendono i contratti del mese (data di stipula)
 * e si calcolano con i piani di quell'operatore validi per il dealer (PlanResolver + PlanEngine). Una riga per voce del piano.
 * Importi in centesimi.
 */
class OperatorCompensation
{
    public function __construct(private readonly PlanEngine $engine = new PlanEngine, private readonly PlanResolver $plans = new PlanResolver) {}

    /**
     * @param  array<int>|null  $dealerIds  null = tutti
     * @return Collection<int, array{operator: CompensationOperator, plan: string, dealer_id: ?int, dealer_name: string, product: string, qty: int, unit: float, cents: int, reported: ?int}>
     */
    public function month(Carbon $month, ?array $dealerIds = null, ?int $operatorId = null): Collection
    {
        $from = $month->copy()->startOfMonth();
        $operators = CompensationOperator::query()->get()->keyBy('id');
        $rows = OperatorContract::query()
            ->whereBetween('signed_at', [$from->toDateString(), $from->copy()->endOfMonth()->toDateString()])
            ->when($dealerIds !== null, fn ($q) => $q->whereIn('dealer_id', $dealerIds))
            ->when($operatorId, fn ($q) => $q->where('compensation_operator_id', $operatorId))
            ->with('dealer.agent')->get();

        $lines = collect();
        foreach ($rows->groupBy(fn ($r) => $r->compensation_operator_id.'|'.($r->dealer_id ?? 'n:'.$r->dealer_name)) as $group) {
            $first = $group->first();
            $op = $operators[$first->compensation_operator_id];
            $pieces = $group->map(fn (OperatorContract $c) => [
                'service' => $c->product, 'qty' => (int) $c->quantity, 'mnp' => 0, 'consumer' => null, 'ref' => $c->id,
            ])->values()->all();
            $byId = $group->keyBy('id');

            foreach (PlanResolver::flat($this->plans->forDealer($first->dealer, $from, $op->id)) as $plan) {
                foreach ($this->engine->compute($plan, $pieces)['items'] as $l) {
                    if ($l['qty'] <= 0) {
                        continue;
                    }
                    $matched = collect($l['refs'])->map(fn ($id) => $byId[$id]);
                    $lines->push([
                        'operator' => $op, 'plan' => $plan->name, 'dealer_id' => $first->dealer_id,
                        'dealer_name' => $first->dealer->business_name ?? $first->dealer_name, 'product' => $l['item']->label,
                        'qty' => $l['qty'], 'unit' => round($l['cents'] / 100 / $l['qty'], 2), 'cents' => $l['cents'],
                        'reported' => $matched->whereNotNull('reported_cents')->isEmpty() ? null : (int) $matched->sum('reported_cents'),
                    ]);
                }
            }
        }

        return $lines->sortBy(fn ($l) => [$l['operator']->name, $l['dealer_name'], $l['product']])->values();
    }
}
