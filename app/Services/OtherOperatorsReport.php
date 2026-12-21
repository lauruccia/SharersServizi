<?php

namespace App\Services;

use App\Models\Order;
use App\Models\OtherOperator;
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
        $operators = OtherOperator::query()->with('tiers')->get();
        $empty = ['pieces' => 0, 'amount' => 0, 'cost' => 0, 'agent_margin' => 0, 'orders' => 0];
        $out = ['totals' => $empty, 'brands' => [], 'dealers' => [], 'agents' => []];

        $orders = Order::query()->visibleTo($user)->where('type', 'altri_operatori')->notCancelled()
            ->whereDate('order_date', '>=', $from->toDateString())->whereDate('order_date', '<=', $to->toDateString())
            ->with(['items', 'dealer', 'agent.user'])->get();

        foreach ($orders as $order) {
            $dealer = $order->dealer?->business_name ?? $order->business_name;
            $agent = $order->agent?->user?->name ?? ($order->agent_name ?: 'Senza agente');
            $out['totals']['orders']++;
            foreach ($order->items as $item) {
                $op = $item->other_operator_id ? $operators->firstWhere('id', $item->other_operator_id)
                    : $operators->first(fn ($o) => str_starts_with($item->description, 'SIM '.$o->name.' '));
                $operator = $op?->name ?? self::nameFromDescription($item->description);
                if (! $operator) {
                    continue;
                }
                // Costo e margine salvati sulla riga al momento dell'ordine; per gli ordini più vecchi, il listino attuale.
                $m = $item->cost !== null
                    ? ['cost' => (float) $item->cost, 'agent_margin' => (float) $item->agent_margin]
                    : ($op ? $this->pricing->otherOperatorMargins($op, (int) $item->quantity) : ['cost' => 0, 'agent_margin' => 0]);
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

    /** "SIM Iliad (pacchetto da 50 pezzi)" → "Iliad", per le righe di un operatore poi eliminato dal listino. */
    private static function nameFromDescription(string $description): ?string
    {
        return preg_match('/^SIM (.+) \(pacchetto da/', $description, $m) ? $m[1] : null;
    }
}
