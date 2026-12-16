<?php

namespace App\Services;

use App\Models\CompensationOperator;
use App\Models\OperatorContract;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Compensi dealer degli altri operatori: per operatore, dealer e prodotto si contano i contratti del mese (data di stipula),
 * si sceglie lo scaglione e il suo importo vale per tutti i contratti del mese. Importi in centesimi.
 */
class OperatorCompensation
{
    /**
     * @param  array<int>|null  $dealerIds  null = tutti
     * @return Collection<int, array{operator: CompensationOperator, dealer_id: ?int, dealer_name: string, product: string, qty: int, unit: float, cents: int, reported: ?int}>
     */
    public function month(Carbon $month, ?array $dealerIds = null, ?int $operatorId = null): Collection
    {
        $from = $month->copy()->startOfMonth();
        $operators = CompensationOperator::query()->with('tiers')->get()->keyBy('id');
        $rows = OperatorContract::query()
            ->whereBetween('signed_at', [$from->toDateString(), $from->copy()->endOfMonth()->toDateString()])
            ->when($dealerIds !== null, fn ($q) => $q->whereIn('dealer_id', $dealerIds))
            ->when($operatorId, fn ($q) => $q->where('compensation_operator_id', $operatorId))
            ->with('dealer:id,business_name')->get();

        return $rows->groupBy(fn ($r) => $r->compensation_operator_id.'|'.($r->dealer_id ?? 'n:'.$r->dealer_name).'|'.$r->product)
            ->map(function (Collection $g) use ($operators) {
                $first = $g->first();
                $op = $operators[$first->compensation_operator_id];
                $qty = (int) $g->sum('quantity');
                $unit = $op->amountFor($first->product, $qty);
                $reported = $g->whereNotNull('reported_cents')->isEmpty() ? null : (int) $g->sum('reported_cents');

                return ['operator' => $op, 'dealer_id' => $first->dealer_id, 'dealer_name' => $first->dealer->business_name ?? $first->dealer_name, 'product' => $first->product,
                    'qty' => $qty, 'unit' => $unit, 'cents' => (int) round($qty * $unit * 100), 'reported' => $reported];
            })->sortBy(fn ($l) => [$l['operator']->name, $l['dealer_name'], $l['product']])->values();
    }
}
