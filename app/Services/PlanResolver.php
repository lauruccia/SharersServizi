<?php

namespace App\Services;

use App\Models\Agent;
use App\Models\Dealer;
use App\Models\PayPlan;
use App\Models\PayPlanAssignment;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Quali piani valgono per un dealer o un agente in un mese (regola scelta da Laura il 16/12/2026):
 * - si considerano i piani attivi, del tipo e dell'operatore giusti, validi nel mese e assegnati al soggetto;
 * - tra i piani principali vince il più mirato (dealer > agente > capoarea > area > regione > tutti);
 *   a parità, quello con il mese di validità più recente, poi l'ultimo creato;
 * - i piani "aggiuntivi" validi si sommano tutti sopra al principale.
 */
class PlanResolver
{
    /** @var array<string, Collection<int, PayPlan>> */
    private array $cache = [];

    /**
     * Piani dealer: [principale (o null), ...aggiuntivi].
     *
     * @return array{main: ?PayPlan, additive: array<int, PayPlan>}
     */
    public function forDealer(?Dealer $dealer, Carbon $month, ?int $operatorId = null): array
    {
        $dealer?->loadMissing('agent');

        return $this->pick($this->plans('dealer', $operatorId), $month, function (PayPlanAssignment $a) use ($dealer): bool {
            return match ($a->scope) {
                'all' => true,
                'dealer' => $dealer !== null && (int) $a->scope_id === $dealer->id,
                'agent' => $dealer?->agent_id !== null && (int) $a->scope_id === (int) $dealer?->agent_id,
                'area_head' => $dealer?->agent?->area_head_id !== null && (int) $a->scope_id === (int) $dealer?->agent?->area_head_id,
                'area' => $dealer?->area_id !== null && (int) $a->scope_id === (int) $dealer?->area_id,
                'region' => $dealer !== null && $this->sameText($a->scope_value, $dealer->region),
                default => false,
            };
        });
    }

    /** @return array{main: ?PayPlan, additive: array<int, PayPlan>} */
    public function forAgent(Agent $agent, Carbon $month): array
    {
        return $this->pick($this->plans('agent', null), $month, fn (PayPlanAssignment $a): bool => match ($a->scope) {
            'all' => true,
            'agent' => (int) $a->scope_id === $agent->id,
            'area_head' => $agent->area_head_id !== null && (int) $a->scope_id === (int) $agent->area_head_id,
            'region' => $this->sameText($a->scope_value, $agent->region),
            default => false,
        });
    }

    /** Elenco [main, ...additive] in un solo array, senza null. */
    public static function flat(array $picked): array
    {
        return array_values(array_filter([$picked['main'], ...$picked['additive']]));
    }

    private function pick(Collection $plans, Carbon $month, callable $matches): array
    {
        $best = null;
        $bestKey = null;
        $additive = [];
        foreach ($plans as $plan) {
            if (! $plan->coversMonth($month)) {
                continue;
            }
            $level = 0;
            foreach ($plan->assignments as $a) {
                if ($matches($a)) {
                    $level = max($level, PayPlanAssignment::LEVELS[$a->scope] ?? 0);
                }
            }
            if ($level === 0) {
                continue;
            }
            if ($plan->additive) {
                $additive[] = $plan;

                continue;
            }
            $key = [$level, $plan->valid_from->format('Y-m-d'), $plan->id];
            if ($bestKey === null || $key > $bestKey) {
                [$best, $bestKey] = [$plan, $key];
            }
        }

        return ['main' => $best, 'additive' => $additive];
    }

    private function plans(string $kind, ?int $operatorId): Collection
    {
        $key = $kind.'|'.($operatorId ?? 'optima');
        if ($this->cache === []) {
            LegacyPlanImporter::ensure(); // primo uso dopo l'aggiornamento: converte i piani di prima
        }

        return $this->cache[$key] ??= PayPlan::query()->where('kind', $kind)->where('active', true)
            ->when($kind === 'dealer', fn ($q) => $operatorId ? $q->where('compensation_operator_id', $operatorId) : $q->whereNull('compensation_operator_id'))
            ->with(['items.tiers', 'assignments'])->orderBy('id')->get();
    }

    private function sameText(?string $a, ?string $b): bool
    {
        return $a !== null && $b !== null && trim($a) !== '' && mb_strtolower(trim($a)) === mb_strtolower(trim($b));
    }

    public function flush(): void
    {
        $this->cache = [];
    }
}
