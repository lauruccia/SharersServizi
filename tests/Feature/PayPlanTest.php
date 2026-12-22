<?php

namespace Tests\Feature;

use App\Models\Agent;
use App\Models\Area;
use App\Models\AreaHead;
use App\Models\Dealer;
use App\Models\PayPlan;
use App\Models\ProductionRow;
use App\Models\User;
use App\Services\AgentEarnings;
use App\Services\EarningsCalculator;
use App\Services\LegacyPlanImporter;
use App\Services\PlanResolver;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/** Piani compensi componibili (16/12/2026): costruttore, regole di conteggio, assegnazioni e priorità. */
class PayPlanTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        return User::factory()->create(['role' => 'admin']);
    }

    private function month(): Carbon
    {
        return Carbon::create(2027, 2, 1);
    }

    /** Crea un piano con il costruttore, come farebbe l'admin. */
    private function makePlan(User $admin, array $over = []): PayPlan
    {
        $this->actingAs($admin)->post(route('manager.pay-plans.store'), $over + [
            'kind' => 'dealer', 'name' => 'Piano prova', 'active' => 1, 'valid_from' => '2027-01',
            'items' => [['label' => 'SIM', 'category' => 'sim', 'services' => ['sim'], 'unit' => 'sim', 'tiers' => [['min_qty' => 1, 'amount' => 10]]]],
            'assign' => ['all' => 1],
        ])->assertSessionHasNoErrors()->assertRedirect();

        return PayPlan::query()->latest('id')->first()->load('items.tiers', 'assignments');
    }

    private function row(array $attrs): ProductionRow
    {
        return new ProductionRow($attrs + ['outcome' => 'active', 'is_consumer' => true, 'sims_sold' => 0, 'sims_portability' => 0, 'service_type' => 'sim']);
    }

    private function network(): array
    {
        $head = AreaHead::query()->create(['user_id' => User::factory()->create(['role' => 'capoarea'])->id]);
        $agent = Agent::query()->create(['user_id' => User::factory()->create(['role' => 'agent'])->id, 'area_head_id' => $head->id, 'region' => 'Lazio']);
        $area = Area::query()->create(['name' => 'Latina']);
        $a = Dealer::query()->create(['business_name' => 'Negozio A', 'agent_id' => $agent->id, 'area_id' => $area->id, 'region' => 'Lazio']);
        $b = Dealer::query()->create(['business_name' => 'Negozio B', 'region' => 'Puglia']);

        return compact('head', 'agent', 'area', 'a', 'b');
    }

    public function test_converted_plans_exist_once(): void
    {
        $this->assertSame(1, PayPlan::query()->where('kind', 'dealer')->count());
        $this->assertSame(1, PayPlan::query()->where('kind', 'agent')->count());
        $this->assertSame(1, PayPlan::query()->where('kind', 'area_head')->count());
        LegacyPlanImporter::run(); // già fatto: non duplica
        $this->assertSame(3, PayPlan::query()->count());
    }

    public function test_most_specific_plan_wins_and_additive_plans_add_up(): void
    {
        $admin = $this->admin();
        $n = $this->network();
        $base = (new PlanResolver)->forDealer($n['a'], $this->month())['main'];
        $this->assertStringStartsWith('Dealer Optima', $base->name);

        $region = $this->makePlan($admin, ['name' => 'Lazio', 'assign' => ['region' => ['lazio']]]);
        $agent = $this->makePlan($admin, ['name' => 'Agente', 'assign' => ['agent' => [$n['agent']->id]]]);
        $this->makePlan($admin, ['name' => 'Capoarea', 'assign' => ['area_head' => [$n['head']->id]]]);
        $dealer = $this->makePlan($admin, ['name' => 'Solo A', 'assign' => ['dealer' => [$n['a']->id]], 'valid_from' => '2026-06']);
        $extra = $this->makePlan($admin, ['name' => 'Premio', 'additive' => 1, 'assign' => ['area' => [$n['area']->id]]]);
        $this->makePlan($admin, ['name' => 'Spento', 'active' => 0, 'assign' => ['dealer' => [$n['a']->id]], 'valid_from' => '2027-02']);
        $this->makePlan($admin, ['name' => 'Scaduto', 'assign' => ['dealer' => [$n['a']->id]], 'valid_from' => '2027-01', 'valid_to' => '2027-01']);

        $picked = (new PlanResolver)->forDealer($n['a'], $this->month());
        $this->assertSame($dealer->id, $picked['main']->id); // il più mirato, anche se parte da un mese più vecchio
        $this->assertSame([$extra->id], array_map(fn ($p) => $p->id, $picked['additive']));
        $this->assertSame($base->id, (new PlanResolver)->forDealer($n['b'], $this->month())['main']->id); // Puglia, senza agente: piano per tutti

        $dealer->update(['active' => false]);
        $this->assertSame($agent->id, (new PlanResolver)->forDealer($n['a'], $this->month())['main']->id); // agente batte capoarea e regione
        $agent->update(['active' => false]);
        $this->assertSame('Capoarea', (new PlanResolver)->forDealer($n['a'], $this->month())['main']->name);
        PayPlan::query()->where('name', 'Capoarea')->update(['active' => false]);
        $this->assertSame($region->id, (new PlanResolver)->forDealer($n['a'], $this->month())['main']->id);

        // Nel calcolo il piano aggiuntivo si somma: 3 SIM × 10 € del piano Lazio + 3 × 10 € del premio.
        $rows = collect([$this->row(['sims_sold' => 3])]);
        $res = (new EarningsCalculator)->month($rows, PlanResolver::flat((new PlanResolver)->forDealer($n['a'], $this->month())));
        $this->assertSame(6000, $res['earnings']['sim']);
        $this->assertSame(['Lazio', 'Premio'], array_column($res['items'], 'plan'));
    }

    public function test_counting_rules_of_an_item(): void
    {
        $admin = $this->admin();
        $plan = $this->makePlan($admin, ['items' => [
            // Progressivo: 1–2 a 1 €, dal 3° a 5 €. Solo SIM in portabilità, a SIM.
            ['label' => 'MNP', 'category' => 'sim', 'services' => ['sim'], 'unit' => 'sim', 'portability' => 'only', 'tier_mode' => 'progressive',
                'tiers' => [['min_qty' => 1, 'max_qty' => 2, 'amount' => 1], ['min_qty' => 3, 'amount' => 5, 'bonus' => 50]]],
            // Energia business, scaglione da 2 contratti, maggiorazione SDD.
            ['label' => 'Luce business', 'category' => 'energy', 'services' => ['luce'], 'customer' => 'business',
                'extras' => [['field' => 'payment_method', 'value' => 'sdd', 'amount' => 15]], 'tiers' => [['min_qty' => 2, 'amount' => 60]]],
            // Solo un codice offerta, a contratto.
            ['label' => 'Offerta X', 'category' => 'other', 'services' => ['sim'], 'offer_mode' => 'only', 'offer_codes' => 'X1, X2', 'tiers' => [['min_qty' => 1, 'amount' => 7]]],
        ]]);
        $rows = collect([
            $this->row(['sims_sold' => 3, 'sims_portability' => 2, 'offer_code' => 'X1']),
            $this->row(['sims_sold' => 2, 'sims_portability' => 2, 'offer_code' => 'Y']),
            $this->row(['service_type' => 'luce', 'is_consumer' => false, 'payment_method' => 'SDD']),
            $this->row(['service_type' => 'luce', 'is_consumer' => true, 'payment_method' => 'SDD']),
        ]);

        $res = (new EarningsCalculator)->month($rows, $plan);

        // MNP: 4 SIM in portabilità → 1 + 1 + 5 + 5 = 12 € + premio 50 € dello scaglione raggiunto.
        // Luce business: 1 solo contratto, sotto lo scaglione da 2 → 0 (anche la maggiorazione).
        // Offerta X: una riga → 7 €.
        $this->assertSame(6200, $res['earnings']['sim']);
        $this->assertSame(0, $res['earnings']['energy']);
        $this->assertSame(700, $res['earnings']['other']);
        $this->assertSame(6900, $res['earnings']['total']);

        $rows->push($this->row(['service_type' => 'luce', 'is_consumer' => false, 'payment_method' => 'Bollettino']));
        $this->assertSame(2 * 6000 + 1500, (new EarningsCalculator)->month($rows, $plan)['earnings']['energy']);
    }

    public function test_agent_plan_for_one_agent_with_quantity_tiers(): void
    {
        $admin = $this->admin();
        $n = $this->network();
        $this->makePlan($admin, ['kind' => 'agent', 'name' => 'Solo lui', 'assign' => ['agent' => [$n['agent']->id]],
            'params' => ['fixed' => 300, 'bonus' => 0, 'quarterly' => 0, 'productive_min' => 1],
            'items' => [['label' => 'MNP', 'category' => 'sim_mnp', 'tier_basis' => 'qty', 'tiers' => [['min_qty' => 1, 'amount' => 2], ['min_qty' => 3, 'amount' => 4]]]]]);
        ProductionRow::query()->create(['dealer_id' => $n['a']->id, 'contract_id' => 'C1', 'external_dealer_id' => 'A', 'service_raw' => 'MOBILE_C', 'service_type' => 'sim', 'outcome' => 'active', 'is_consumer' => true,
            'sims_sold' => 5, 'sims_portability' => 3, 'signed_at' => '2027-02-03', 'signed_month' => '2027-02-01']);

        $res = app(AgentEarnings::class)->month($n['agent'], $this->month());

        $this->assertSame('Solo lui', $res['plan_name']);
        $this->assertSame(3, $res['done']['sim_mnp']);
        $this->assertSame(1200, $res['commissions']['sim_mnp']); // 3 MNP × 4 €
        $this->assertSame(30000 + 1200, $res['total']);
    }

    public function test_builder_pages_toggle_copy_and_delete(): void
    {
        $admin = $this->admin();
        $plan = $this->makePlan($admin, ['name' => 'Da provare']);

        $this->actingAs($admin)->get(route('manager.pay-plans.create', ['tipo' => 'dealer']))->assertOk()->assertSee('Nuovo piano compensi dealer');
        $this->actingAs($admin)->get(route('manager.pay-plans.create', ['tipo' => 'agent']))->assertOk()->assertSee('Fisso mensile');
        $this->actingAs($admin)->get(route('manager.pay-plans.create', ['copia' => $plan->id]))->assertOk()->assertSee('Da provare (copia)');
        $this->actingAs($admin)->get(route('manager.pay-plans', ['tipo' => 'agent']))->assertOk()->assertSee('Agenti');

        $this->actingAs($admin)->post(route('manager.pay-plans.toggle', $plan))->assertRedirect();
        $this->assertFalse($plan->fresh()->active);

        // Senza destinatari il piano non si salva.
        $this->actingAs($admin)->post(route('manager.pay-plans.update', $plan), ['name' => 'X', 'valid_from' => '2027-01',
            'items' => [['label' => 'SIM', 'category' => 'sim', 'tiers' => [['min_qty' => 1, 'amount' => 1]]]]])->assertSessionHasErrors('assign');

        $this->actingAs($admin)->post(route('manager.pay-plans.destroy', $plan))->assertRedirect();
        $this->assertNull($plan->fresh());
        $this->actingAs(User::factory()->create(['role' => 'capoarea']))->post(route('manager.pay-plans.store'), [])->assertForbidden();
    }
}
