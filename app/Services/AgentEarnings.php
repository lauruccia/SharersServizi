<?php

namespace App\Services;

use App\Models\Agent;
use App\Models\AreaHead;
use App\Models\Order;
use App\Models\OtherOperator;
use App\Models\Target;
use Illuminate\Support\Carbon;

/**
 * Compensi di un agente in un mese, dal piano compensi agenti (calcolo in NetworkEarnings), sui dealer del suo portafoglio.
 * In più il margine sulle SIM altri operatori ordinate dai suoi dealer (o da lui per loro) nel mese dell'ordine
 * e l'1% dell'imponibile degli acquisti dei suoi dealer su Sharers.
 *
 * @extends NetworkEarnings<Agent>
 */
class AgentEarnings extends NetworkEarnings
{
    public function __construct(ProductionReport $report, private readonly OrderPricing $pricing, PlanResolver $plans = new PlanResolver)
    {
        parent::__construct($report, $plans);
    }

    protected function picked(Agent|AreaHead $who, Carbon $month): array
    {
        return $this->plans->forAgent($who, $month);
    }

    protected function targets(Agent|AreaHead $who, Carbon $month): array
    {
        return Target::forAgent($who->id, $month)?->only(Target::AGENT_METRICS) ?? [];
    }

    protected function sharers(Agent|AreaHead $who, Carbon $month): int
    {
        return SharersReport::agentMonth($who->id, $month);
    }

    /** Margine agente sulle SIM altri operatori degli ordini del mese (valore salvato sulla riga, o listino attuale per gli ordini vecchi). */
    protected function others(Agent|AreaHead $who, Carbon $month): int
    {
        $orders = Order::query()->where('agent_id', $who->id)->where('type', 'altri_operatori')->notCancelled()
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
}
