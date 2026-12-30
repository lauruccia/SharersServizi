<?php

namespace App\Services;

use App\Models\PayPlan;
use App\Models\Setting;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Fisso degli agenti a fasce sul target mensile di luce e gas (richiesta del cliente del 30/12/2026, da dicembre 2026 come deciso da Laura), al posto dei 1.000 € sempre uguali.
 * Provvigioni a pezzo, bonus e premio trimestrale non cambiano.
 *
 * I mesi prima di FROM non cambiano: del piano resta una copia con il fisso di prima e il piano in uso, con le fasce, parte da FROM.
 * Gira una sola volta (flag in settings), al primo uso dei piani dopo l'aggiornamento. Tocca solo i piani principali che hanno ancora
 * il fisso di 1.000 €: quelli con un fisso diverso, deciso a mano, restano come sono. Poi le fasce si modificano da "Piani compensi".
 */
class AgentFixedTiers
{
    public const FLAG = 'agent_fixed_tiers_created';

    public const FROM = '2026-12-01';

    /** Fisso di prima, l'unico che si sostituisce. */
    private const OLD_FIXED = 1000.0;

    /** Dalla % del target di luce e gas in su. Il cliente non ha scritto l'importo dall'80%: resta quello di prima (scelta lasciata a noi da Laura il 30/12/2026). */
    public const TIERS = [
        ['from' => 0, 'amount' => 250],
        ['from' => 50, 'amount' => 500],
        ['from' => 80, 'amount' => 1000],
    ];

    public static function run(): void
    {
        if (! Schema::hasTable('pay_plans') || Setting::get(self::FLAG) !== null) {
            return;
        }

        DB::transaction(function () {
            // Chi arriva per primo prende il flag: due richieste insieme non dividono il piano due volte.
            if (DB::table('settings')->insertOrIgnore(['key' => self::FLAG, 'value' => now()->toDateTimeString()]) === 0) {
                return;
            }
            $from = Carbon::parse(self::FROM);
            $plans = PayPlan::query()->where('kind', 'agent')->where('additive', false)
                ->where(fn ($q) => $q->whereNull('valid_to')->orWhere('valid_to', '>=', self::FROM))
                ->with(['items.tiers', 'assignments'])->orderBy('valid_from')->orderBy('id')->get();

            $split = false;
            foreach ($plans as $plan) {
                $change = (float) $plan->param('fixed') === self::OLD_FIXED && ! $plan->param('fixed_tiers');
                // A parità di assegnazione vince il piano con l'inizio più recente: se un piano passa a FROM, passano anche quelli
                // che lo seguivano, altrimenti perderebbero la precedenza.
                if ($plan->valid_from->lt($from) && ($change || $split)) {
                    $plan->splitFrom($from);
                    $split = true;
                }
                if ($change) {
                    $plan->update(['params' => ['fixed_tiers' => self::TIERS] + ($plan->params ?? [])]);
                }
            }
        });
    }
}
