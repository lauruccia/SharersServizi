<?php

namespace App\Services;

use App\Models\Setting;

/**
 * Piano compensi degli agenti (immagine "compensi agenti.png" del cliente, 11/12/2026), modificabile dall'admin.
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
        // Sotto l'80% la SIM non è indicata nell'immagine del cliente: 0 € in attesa di conferma.
        'bands' => [
            ['from' => 0, 'sim' => 0, 'luce_gas' => 5, 'fibra' => 5],
            ['from' => 80, 'sim' => 1, 'luce_gas' => 8, 'fibra' => 8],
            ['from' => 100, 'sim' => 2, 'luce_gas' => 10, 'fibra' => 10],
            ['from' => 135, 'sim' => 3, 'luce_gas' => 12, 'fibra' => 12],
        ],
    ];

    public static function get(): array
    {
        $saved = json_decode((string) Setting::get(self::SETTING, ''), true);
        $plan = is_array($saved) ? array_replace(self::DEFAULTS, $saved) : self::DEFAULTS;
        foreach (['fixed', 'bonus', 'quarterly'] as $k) {
            $plan[$k] = (float) $plan[$k];
        }
        $plan['productive_min'] = (int) $plan['productive_min'];
        usort($plan['bands'], fn ($a, $b) => $a['from'] <=> $b['from']);

        return $plan;
    }

    public static function save(array $plan): void
    {
        usort($plan['bands'], fn ($a, $b) => $a['from'] <=> $b['from']);
        Setting::put(self::SETTING, json_encode($plan));
    }

    /** Fascia per una percentuale di raggiungimento (null = target non assegnato: si paga la fascia più bassa). */
    public static function band(array $plan, ?float $percent): array
    {
        $band = $plan['bands'][0];
        foreach ($plan['bands'] as $b) {
            if ($percent !== null && $percent >= $b['from']) {
                $band = $b;
            }
        }

        return $band;
    }

    /** La fascia del 100% (quella che si raggiunge centrando il target). */
    public static function targetBand(array $plan): array
    {
        return self::band($plan, 100.0);
    }
}
