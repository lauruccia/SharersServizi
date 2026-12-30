<?php

namespace App\Services;

use App\Models\CommissionPlan;
use App\Models\Setting;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Converte i piani di prima del 16/12/2026 nei piani componibili, con gli stessi risultati di calcolo:
 * - commission_plans (dealer Optima, versioni per mese) → un piano per versione, assegnato a tutti;
 * - compensation_tiers (dealer altri operatori) → un piano per operatore, una voce per prodotto;
 * - setting agent_plan (agenti) → un piano agenti con fisso, bonus, premio trimestrale e una voce per prodotto.
 * Gira una sola volta (flag in settings): dalla migrazione o, su cPanel, al primo uso del portale dopo lo SQL.
 */
class LegacyPlanImporter
{
    public const FLAG = 'pay_plans_imported';

    public static function ensure(): void
    {
        static $checked = false;
        if ($checked) {
            return;
        }
        $checked = true;
        if (Schema::hasTable('pay_plans') && Setting::get(self::FLAG) === null) {
            self::run();
        }
        FibraPortabilityFix::run(); // da dicembre 2026 la portabilità della fibra vale 20 €
        AreaHeadPlanSeed::run(); // piano dei capoarea dal file del cliente
        AgentFixedTiers::run(); // fisso degli agenti a fasce sul target di luce e gas
    }

    public static function run(): void
    {
        if (Setting::get(self::FLAG) !== null || DB::table('pay_plans')->exists()) {
            Setting::put(self::FLAG, now()->toDateTimeString());

            return;
        }

        DB::transaction(function () {
            self::optima();
            self::operators();
            self::agents();
            Setting::put(self::FLAG, now()->toDateTimeString());
        });
    }

    private static function optima(): void
    {
        if (! Schema::hasTable('commission_plans')) {
            return;
        }
        $plans = DB::table('commission_plans')->orderBy('valid_from')->orderBy('id')->get();
        foreach ($plans as $n => $old) {
            $params = array_replace(CommissionPlan::DEFAULT_PARAMS, (array) json_decode((string) $old->params, true));
            $rules = DB::table('commission_rules')->where('commission_plan_id', $old->id)->get()->groupBy('product');
            $next = $plans[$n + 1] ?? null;
            $from = $old->valid_from;
            $to = $next ? Carbon::parse($next->valid_from)->subMonthNoOverflow()->startOfMonth()->toDateString() : null;
            $planId = self::plan('Dealer Optima '.Carbon::parse($old->valid_from)->translatedFormat('F Y'), 'dealer', null, $from, $to, [
                'fibra_mnp' => $params['fibra_mnp'], 'count_pending' => (bool) $params['count_pending'],
            ], $old->note, $old->created_by ?? null);

            $perOffer = $params['sim_scaglione'] === 'per_offerta';
            $codes = array_values((array) $params['sim_695_codes']);
            $energyExtras = [
                ['field' => 'payment_method', 'value' => 'SDD', 'amount' => (float) $params['sdd_bonus']],
                ['field' => 'invoice_delivery', 'value' => 'Email', 'amount' => (float) $params['email_bonus']],
            ];
            $items = [
                ['sim_495', 'SIM 4,95', 'sim', ['sim'], 'all', 'except', $codes, 'sim', $perOffer ? 'sim_495' : 'sim', []],
                ['sim_695', 'SIM 6,95', 'sim', ['sim'], 'all', 'only', $codes, 'sim', $perOffer ? 'sim_695' : 'sim', []],
                ['fibra', 'Fibra', 'fibra', ['fibra'], 'all', 'all', [], 'contract', 'fibra', []],
                ['energy_consumer', 'Energy consumer', 'energy', ['luce', 'gas'], 'consumer', 'all', [], 'contract', 'energy', $energyExtras],
                ['energy_business', 'Energy business', 'energy', ['luce', 'gas'], 'business', 'all', [], 'contract', 'energy', $energyExtras],
            ];
            foreach ($items as $pos => [$product, $label, $cat, $services, $customer, $offerMode, $offerCodes, $unit, $group, $extras]) {
                $itemId = self::item($planId, $pos, $label, $cat, [
                    'services' => $services, 'customer' => $customer, 'offer_mode' => $offerMode, 'offer_codes' => $offerCodes,
                    'unit' => $unit, 'tier_group' => $group, 'extras' => $extras,
                ]);
                foreach ($rules->get($product, collect())->sortBy('min_qty') as $r) {
                    self::tier($itemId, $r->min_qty, $r->max_qty, $r->base_amount, $r->mnp_amount);
                }
            }
            self::assignAll($planId);
        }
    }

    private static function operators(): void
    {
        if (! Schema::hasTable('compensation_operators')) {
            return;
        }
        $labels = ['sim' => 'SIM', 'luce' => 'Luce', 'gas' => 'Gas', 'fibra' => 'Fibra', 'altro' => 'Altro'];
        foreach (DB::table('compensation_operators')->orderBy('id')->get() as $op) {
            $tiers = DB::table('compensation_tiers')->where('compensation_operator_id', $op->id)->orderBy('min_qty')->get()->groupBy('product');
            $planId = self::plan('Dealer '.$op->name, 'dealer', $op->id, '2020-01-01', null, [], null, null, (bool) $op->active);
            $pos = 0;
            foreach ($tiers as $product => $list) {
                $itemId = self::item($planId, $pos++, $labels[$product] ?? ucfirst($product), $product === 'sim' ? 'sim' : ($product === 'fibra' ? 'fibra' : (in_array($product, ['luce', 'gas'], true) ? 'energy' : 'other')), [
                    'services' => [$product], 'unit' => 'sim',
                ]);
                $list = $list->values();
                foreach ($list as $i => $t) {
                    $next = $list[$i + 1] ?? null;
                    self::tier($itemId, $t->min_qty, $next ? $next->min_qty - 1 : null, $t->amount, 0);
                }
            }
            self::assignAll($planId);
        }
    }

    private static function agents(): void
    {
        $saved = json_decode((string) Setting::get(AgentPlan::SETTING, ''), true);
        $plan = is_array($saved) ? array_replace(AgentPlan::DEFAULTS, $saved) : AgentPlan::DEFAULTS;
        $planId = self::plan('Agenti', 'agent', null, '2020-01-01', null, [
            'fixed' => (float) $plan['fixed'], 'bonus' => (float) $plan['bonus'], 'quarterly' => (float) $plan['quarterly'],
            'productive_min' => (int) $plan['productive_min'],
        ], 'Piano agenti di prima (11/12/2026)', null);
        $bands = collect($plan['bands'])->sortBy('from')->values();
        $pos = 0;
        foreach (AgentPlan::PRODUCTS as $key => $label) {
            $itemId = self::item($planId, $pos++, $label, $key, ['tier_basis' => 'target']);
            foreach ($bands as $b) {
                self::tier($itemId, $b['from'], null, $b[$key] ?? 0, 0);
            }
        }
        self::assignAll($planId);
    }

    private static function plan(string $name, string $kind, ?int $operatorId, string $from, ?string $to, array $params, ?string $note, ?int $by, bool $active = true): int
    {
        return DB::table('pay_plans')->insertGetId([
            'name' => mb_substr(ucfirst($name), 0, 120), 'kind' => $kind, 'compensation_operator_id' => $operatorId, 'active' => $active, 'additive' => false,
            'valid_from' => $from, 'valid_to' => $to, 'params' => json_encode($params), 'note' => $note, 'created_by' => $by,
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private static function item(int $planId, int $pos, string $label, string $category, array $attrs): int
    {
        return DB::table('pay_plan_items')->insertGetId([
            'pay_plan_id' => $planId, 'position' => $pos, 'label' => $label, 'category' => $category,
            'services' => isset($attrs['services']) ? json_encode($attrs['services']) : null,
            'customer' => $attrs['customer'] ?? 'all', 'offer_mode' => $attrs['offer_mode'] ?? 'all',
            'offer_codes' => json_encode($attrs['offer_codes'] ?? []), 'portability' => 'any', 'unit' => $attrs['unit'] ?? 'contract',
            'tier_group' => $attrs['tier_group'] ?? null, 'tier_basis' => $attrs['tier_basis'] ?? 'qty', 'tier_mode' => 'retroactive',
            'extras' => json_encode($attrs['extras'] ?? []),
        ]);
    }

    private static function tier(int $itemId, mixed $min, mixed $max, mixed $amount, mixed $mnp): void
    {
        DB::table('pay_plan_tiers')->insert([
            'pay_plan_item_id' => $itemId, 'min_qty' => $min, 'max_qty' => $max, 'amount' => $amount ?? 0, 'mnp_amount' => $mnp ?? 0, 'bonus' => 0,
        ]);
    }

    private static function assignAll(int $planId): void
    {
        DB::table('pay_plan_assignments')->insert(['pay_plan_id' => $planId, 'scope' => 'all']);
    }
}
