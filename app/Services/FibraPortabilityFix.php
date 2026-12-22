<?php

namespace App\Services;

use App\Models\PayPlan;
use App\Models\Setting;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Correzione della fibra con portabilità nei piani dealer Optima (richiesta del cliente del 21/12/2026, da dicembre 2026 come deciso da Laura).
 * In "compensi negozi.xlsx" la colonna MNP della fibra (70 e 150) è il totale, ma era stata caricata come maggiorazione:
 * 50 + 70 = 120 invece di 70, 130 + 150 = 280 invece di 150. La maggiorazione giusta è 20 in tutti e due gli scaglioni.
 *
 * I mesi fino a novembre non cambiano: del piano resta una copia che finisce a novembre, e il piano in uso, corretto, parte da dicembre.
 * Gira una sola volta (flag in settings), al primo uso dei piani dopo l'aggiornamento. Tocca solo gli scaglioni con i valori sbagliati.
 */
class FibraPortabilityFix
{
    public const FLAG = 'fibra_mnp_fixed';

    public const FROM = '2026-12-01';

    /** Scaglioni sbagliati: [attivazione, maggiorazione MNP caricata, maggiorazione giusta]. */
    private const TIERS = [[50, 70, 20], [130, 150, 20]];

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
            $plans = PayPlan::query()->where('kind', 'dealer')->whereNull('compensation_operator_id')
                ->where(fn ($q) => $q->whereNull('valid_to')->orWhere('valid_to', '>=', self::FROM))
                ->with(['items.tiers', 'assignments'])->orderBy('valid_from')->orderBy('id')->get();

            $split = false;
            foreach ($plans as $plan) {
                $wrong = self::wrongTiers($plan);
                // A parità di assegnazione vince il piano con l'inizio più recente: se un piano passa a dicembre, passano anche
                // i principali che lo seguivano, altrimenti da dicembre perderebbero la precedenza.
                if ($plan->valid_from->lt($from) && ($wrong || ($split && ! $plan->additive))) {
                    self::keepHistory($plan, $from);
                    $split = $split || ! $plan->additive;
                }
                foreach ($wrong as [$tier, $mnp]) {
                    $tier->update(['mnp_amount' => $mnp]);
                }
            }
        });
    }

    private static function wrongTiers(PayPlan $plan): array
    {
        $out = [];
        foreach ($plan->items as $item) {
            if ((array) $item->services !== ['fibra']) {
                continue;
            }
            foreach ($item->tiers as $tier) {
                foreach (self::TIERS as [$amount, $loaded, $right]) {
                    if ((float) $tier->amount === (float) $amount && (float) $tier->mnp_amount === (float) $loaded) {
                        $out[] = [$tier, $right];
                    }
                }
            }
        }

        return $out;
    }

    /** Copia del piano com'era, valida fino al mese prima; l'originale parte da $from. */
    private static function keepHistory(PayPlan $plan, Carbon $from): void
    {
        $last = $from->copy()->subMonth();
        $old = $plan->replicate();
        $old->name = mb_substr($plan->name, 0, 90).' (fino a '.$last->translatedFormat('F Y').')';
        $old->valid_to = $last->toDateString();
        $old->save();
        foreach ($plan->items as $item) {
            $copy = $item->replicate();
            $copy->pay_plan_id = $old->id;
            $copy->save();
            foreach ($item->tiers as $tier) {
                $t = $tier->replicate();
                $t->pay_plan_item_id = $copy->id;
                $t->save();
            }
        }
        foreach ($plan->assignments as $assignment) {
            $a = $assignment->replicate();
            $a->pay_plan_id = $old->id;
            $a->save();
        }
        $plan->update([
            'name' => mb_substr($plan->name, 0, 90).' (da '.$from->translatedFormat('F Y').')',
            'valid_from' => $from->toDateString(),
        ]);
    }
}
