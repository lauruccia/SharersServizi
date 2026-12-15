<?php

namespace App\Services;

use App\Models\Order;
use App\Models\User;
use Illuminate\Support\Carbon;

/**
 * SIM altri operatori vendute dal portale (ordini "altri_operatori"): pezzi e fatturato per brand, dealer e agente,
 * con costo d'acquisto Effepi e margine agente dal listino riservato. Solo gli ordini visibili all'utente.
 */
class OtherOperatorsReport
{
    public function __construct(private readonly OrderPricing $pricing) {}

    /**
     * @return array{totals: array, brands: array, dealers: array, agents: array}
     */
    public function build(User $user, Carbon $from, Carbon $to): array
    {
        $operators = config('effepi.pricing.sim_altri.operators');
        $empty = ['pieces' => 0, 'amount' => 0, 'cost' => 0, 'agent_margin' => 0, 'orders' => 0];
        $out = ['totals' => $empty, 'brands' => [], 'dealers' => [], 'agents' => []];

        $orders = Order::query()->visibleTo($user)->where('type', 'altri_operatori')
            ->whereDate('order_date', '>=', $from->toDateString())->whereDate('order_date', '<=', $to->toDateString())
            ->with(['items', 'dealer', 'agent.user'])->get();

        foreach ($orders as $order) {
            $dealer = $order->dealer?->business_name ?? $order->business_name;
            $agent = $order->agent?->user?->name ?? ($order->agent_name ?: 'Senza agente');
            $out['totals']['orders']++;
            foreach ($order->items as $item) {
                $operator = collect($operators)->first(fn ($op) => str_starts_with($item->description, 'SIM '.$op.' '));
                if (! $operator) {
                    continue;
                }
                $m = $this->pricing->otherOperatorMargins($operator, (int) $item->quantity);
                $add = ['pieces' => (int) $item->quantity, 'amount' => (int) round($item->amount * 100),
                    'cost' => (int) round($m['cost'] * 100), 'agent_margin' => (int) round($m['agent_margin'] * 100)];
                foreach ([['totals', null], ['brands', $operator], ['dealers', $dealer], ['agents', $agent]] as [$bucket, $key]) {
                    $ref = &$out[$bucket];
                    if ($key !== null) {
                        $ref[$key] ??= $empty;
                        $ref = &$ref[$key];
                    }
                    foreach ($add as $k => $v) {
                        $ref[$k] += $v;
                    }
                    unset($ref);
                }
            }
        }
        foreach (['brands', 'dealers', 'agents'] as $bucket) {
            uasort($out[$bucket], fn ($a, $b) => $b['amount'] <=> $a['amount']);
        }

        return $out;
    }
}
