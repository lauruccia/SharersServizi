<?php

namespace App\Services;

use App\Models\PayPlan;
use App\Models\Setting;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Crea il piano compensi dei capoarea dal file del cliente "PIANO COMPENSI EFFEPI MASTER.xlsx" (22/12/2026, foglio "piano compensi capoarea"),
 * valido da dicembre 2026 e assegnato a tutti. Poi si modifica da "Piani compensi", come gli altri.
 * Gira una sola volta (flag in settings): dalla migrazione o, su cPanel, al primo uso dei piani dopo l'aggiornamento.
 */
class AreaHeadPlanSeed
{
    public const FLAG = 'area_head_plan_created';

    public const FROM = '2026-12-01';

    /** Fisso di 2 € come nel file, confermato da Laura il 23/12/2026 (prima era stato letto come 2.000). */
    public const PARAMS = ['fixed' => 2, 'bonus' => 500, 'quarterly' => 1000, 'productive_min' => 1];

    /** € a pezzo per fascia, da % del target in su. */
    public const BANDS = [
        ['from' => 0, 'sim' => 0, 'luce_gas' => 0.5, 'fibra' => 0.5],
        ['from' => 80, 'sim' => 0, 'luce_gas' => 1, 'fibra' => 1],
        ['from' => 100, 'sim' => 1, 'luce_gas' => 2, 'fibra' => 2],
        ['from' => 135, 'sim' => 2, 'luce_gas' => 2.5, 'fibra' => 2.5],
    ];

    public static function run(): void
    {
        if (! Schema::hasTable('pay_plans') || Setting::get(self::FLAG) !== null) {
            return;
        }

        DB::transaction(function () {
            // Chi arriva per primo prende il flag: due richieste insieme non creano due piani.
            if (DB::table('settings')->insertOrIgnore(['key' => self::FLAG, 'value' => now()->toDateTimeString()]) === 0) {
                return;
            }
            $plan = PayPlan::query()->create([
                'name' => 'Capoarea', 'kind' => 'area_head', 'active' => true, 'additive' => false,
                'valid_from' => self::FROM, 'params' => self::PARAMS, 'note' => 'Dal file del cliente del 22/12/2026',
            ]);
            $pos = 0;
            foreach (AgentPlan::PRODUCTS as $key => $label) {
                $item = $plan->items()->create(['position' => $pos++, 'label' => $label, 'category' => $key, 'tier_basis' => 'target']);
                foreach (self::BANDS as $b) {
                    $item->tiers()->create(['min_qty' => $b['from'], 'amount' => $b[$key]]);
                }
            }
            $plan->assignments()->create(['scope' => 'all']);
        });
    }
}
