<?php

namespace App\Services;

use App\Models\Agent;
use App\Models\AreaHead;
use App\Models\Target;
use Illuminate\Support\Carbon;

/**
 * Compensi di un capoarea in un mese, dal piano compensi capoarea (calcolo in NetworkEarnings), su tutti i dealer dei suoi agenti.
 * Il target è quello assegnato al capoarea; le voci lasciate vuote valgono la somma dei target dei suoi agenti.
 *
 * @extends NetworkEarnings<AreaHead>
 */
class AreaHeadEarnings extends NetworkEarnings
{
    protected function picked(Agent|AreaHead $who, Carbon $month): array
    {
        return $this->plans->forAreaHead($who, $month);
    }

    protected function targets(Agent|AreaHead $who, Carbon $month): array
    {
        return self::targetOf($who, $month)['target'];
    }

    /**
     * Target del capoarea nel mese: quello suo, voce per voce, o la somma dei suoi agenti.
     * La somma vale solo se tutti gli agenti con dealer hanno il target di quella voce: i pezzi contati sono di tutti,
     * con una somma parziale la fascia risulterebbe più alta del vero. "missing" = agenti senza il target che serve.
     *
     * @return array{target: array<string, ?int>, sum: array<string, ?int>, missing: array<int, string>}
     */
    public static function targetOf(AreaHead $head, Carbon $month): array
    {
        $own = Target::forAreaHead($head->id, $month);
        $agents = $head->agents()->with('user')->withCount('dealers')->get();
        $byAgent = Target::query()->whereIn('agent_id', $agents->pluck('id'))
            ->where('month', $month->copy()->startOfMonth()->toDateString())->get()->keyBy('agent_id');

        $target = [];
        $sum = [];
        $missing = [];
        foreach (Target::AGENT_METRICS as $m) {
            $without = $agents->filter(fn (Agent $a) => $a->dealers_count > 0 && $byAgent->get($a->id)?->$m === null);
            $values = $byAgent->pluck($m)->filter(fn ($v) => $v !== null);
            $sum[$m] = $without->isEmpty() && $values->isNotEmpty() ? (int) $values->sum() : null;
            $target[$m] = $own?->$m ?? $sum[$m];
            if ($target[$m] === null) {
                $missing = array_merge($missing, $without->map(fn (Agent $a) => $a->user->name)->all());
            }
        }

        return ['target' => $target, 'sum' => $sum, 'missing' => array_values(array_unique($missing))];
    }
}
