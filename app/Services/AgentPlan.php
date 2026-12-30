<?php

namespace App\Services;

use App\Models\PayPlan;

/**
 * Piano compensi degli agenti (e, con la stessa forma, dei capoarea: AreaHeadPlanSeed). Dal 16/12/2026 si compone in "Piani compensi" (PayPlan di tipo agenti):
 * DEFAULTS e SETTING restano solo per convertire il piano di prima (LegacyPlanImporter).
 * Importi in euro nel piano, in centesimi nei calcoli.
 */
class AgentPlan
{
    public const SETTING = 'agent_plan';

    public const PRODUCTS = ['sim' => 'SIM', 'luce_gas' => 'Luce/Gas', 'fibra' => 'Fibra'];

    public const DEFAULTS = [
        'fixed' => 1000,            // fisso mensile, sempre
        'bonus' => 500,             // se nel mese raggiunge il 100% di tutti i target
        'quarterly' => 1000,        // se raggiunge il 100% per i 3 mesi del trimestre (pagato ad aprile, luglio, ottobre, gennaio)
        'productive_min' => 1,      // attivazioni nel mese perché un dealer conti come "produttivo" (da confermare)
        // Provvigioni a pezzo per fascia di raggiungimento del target del mese (da % in su).
        // Sotto l'80% la SIM vale 0 €: confermato dal file del cliente del 22/12/2026.
        'bands' => [
            ['from' => 0, 'sim' => 0, 'luce_gas' => 5, 'fibra' => 5],
            ['from' => 80, 'sim' => 1, 'luce_gas' => 8, 'fibra' => 8],
            ['from' => 100, 'sim' => 2, 'luce_gas' => 10, 'fibra' => 10],
            ['from' => 135, 'sim' => 3, 'luce_gas' => 12, 'fibra' => 12],
        ],
    ];

    /**
     * Piano in forma di array per NetworkEarnings, dal piano componibile (PayPlan di tipo "agent" o "area_head").
     * Null = nessun piano: niente fisso, niente provvigioni.
     *
     * @return array{name: string, fixed: float, fixed_tiers: array<int, array{from: float, amount: float}>, bonus: float, quarterly: float, productive_min: int, items: array<int, array{key: string, label: string, basis: string, tiers: array<int, array{from: float, amount: float}>}>}
     */
    public static function fromPlan(?PayPlan $plan): array
    {
        if (! $plan) {
            return ['name' => '', 'fixed' => 0.0, 'fixed_tiers' => [], 'bonus' => 0.0, 'quarterly' => 0.0, 'productive_min' => 1, 'items' => []];
        }

        return [
            'name' => $plan->name,
            'fixed' => (float) $plan->param('fixed'),
            'fixed_tiers' => collect((array) $plan->param('fixed_tiers'))->map(fn ($t) => ['from' => (float) $t['from'], 'amount' => (float) $t['amount']])->sortBy('from')->values()->all(),
            'bonus' => (float) $plan->param('bonus'),
            'quarterly' => (float) $plan->param('quarterly'),
            'productive_min' => max(1, (int) $plan->param('productive_min')),
            'items' => $plan->items->map(fn ($i) => [
                'key' => $i->category, 'label' => $i->label, 'basis' => $i->tier_basis,
                'tiers' => $i->tiers->sortBy('min_qty')->map(fn ($t) => ['from' => (float) $t->min_qty, 'amount' => (float) $t->amount])->values()->all(),
            ])->values()->all(),
        ];
    }

    /** Voce su cui si misura il fisso a fasce: luce e gas insieme. */
    public const FIXED_METRIC = 'luce_gas';

    /**
     * Fisso del mese in euro e la sua fascia (null se il fisso è uguale per tutti). Senza target di luce e gas vale la prima fascia,
     * come per le provvigioni.
     *
     * @return array{0: float, 1: ?array{from: float, amount: float}}
     */
    public static function fixed(array $plan, ?float $percent): array
    {
        $tier = self::tier(['basis' => 'target', 'tiers' => $plan['fixed_tiers'] ?? []], $percent);

        return [$tier['amount'] ?? (float) $plan['fixed'], $tier];
    }

    /** Scaglione di una voce: l'ultimo con "da" <= valore. Sul target senza target assegnato (o sotto il primo) si paga il primo. */
    public static function tier(array $item, ?float $value): ?array
    {
        $tiers = $item['tiers'];
        if ($tiers === []) {
            return null;
        }
        $hit = null;
        foreach ($tiers as $t) {
            if ($value !== null && $value + 1e-9 >= $t['from']) {
                $hit = $t;
            }
        }

        return $hit ?? ($item['basis'] === 'target' ? $tiers[0] : null);
    }
}
