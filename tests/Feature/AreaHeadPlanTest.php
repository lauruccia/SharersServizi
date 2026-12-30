<?php

namespace Tests\Feature;

use App\Models\Agent;
use App\Models\AreaHead;
use App\Models\Dealer;
use App\Models\PayPlan;
use App\Models\ProductionRow;
use App\Models\Target;
use App\Models\User;
use App\Services\AgentEarnings;
use App\Services\AreaHeadEarnings;
use App\Services\AreaHeadPlanSeed;
use App\Services\MasterEarnings;
use App\Services\MasterPlan;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/** Piano compensi dei capoarea e confronto di tutti i piani con il file del cliente del 22/12/2026. */
class AreaHeadPlanTest extends TestCase
{
    use RefreshDatabase;

    private AreaHead $head;

    private Agent $a1;

    private Agent $a2;

    private User $admin;

    private int $n = 0;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2027-03-20 10:00:00');
        $this->admin = User::factory()->create(['role' => 'admin']);
        $this->head = AreaHead::query()->create(['user_id' => User::factory()->create(['role' => 'capoarea', 'name' => 'Carla Capo'])->id]);
        [$this->a1, $this->a2] = array_map(fn ($name) => Agent::query()->create(['area_head_id' => $this->head->id,
            'user_id' => User::factory()->create(['role' => 'agent', 'name' => $name])->id]), ['Agente Uno', 'Agente Due']);
        foreach ([$this->a1, $this->a2] as $a) {
            Dealer::query()->create(['business_name' => 'Negozio '.$a->id, 'agent_id' => $a->id]);
        }
        // Dealer di un agente senza capoarea: non deve contare.
        $other = Agent::query()->create(['user_id' => User::factory()->create(['role' => 'agent'])->id]);
        Dealer::query()->create(['business_name' => 'Fuori', 'agent_id' => $other->id]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    /** Nel mese ogni dealer della rete fa 5 SIM, 2 luce e 1 fibra (il capoarea: 10 SIM, 4 luce, 2 fibre). */
    private function production(string $month): void
    {
        foreach (Dealer::query()->get() as $d) {
            foreach ([['sim', 5], ['luce', 0], ['luce', 0], ['fibra', 0]] as [$type, $sims]) {
                ProductionRow::query()->create(['dealer_id' => $d->id, 'contract_id' => 'C'.(++$this->n), 'external_dealer_id' => 'X', 'service_raw' => 'X',
                    'service_type' => $type, 'outcome' => 'active', 'is_consumer' => true, 'sims_sold' => $sims, 'sims_portability' => 0,
                    'signed_at' => $month.'-05', 'signed_month' => $month.'-01']);
            }
        }
    }

    private function target(array $owner, string $month, int $sim = 5, int $energy = 2, int $fibra = 1, int $dealers = 1): Target
    {
        return Target::query()->create($owner + ['month' => $month.'-01', 'sim' => $sim, 'luce_gas' => $energy, 'fibra' => $fibra, 'productive_dealers' => $dealers]);
    }

    private function month(string $month = '2027-03'): array
    {
        return app(AreaHeadEarnings::class)->month($this->head, Carbon::parse($month.'-01'));
    }

    public function test_piano_come_nel_file_e_creato_una_volta_sola(): void
    {
        AreaHeadPlanSeed::run();
        $plan = PayPlan::query()->where('kind', 'area_head')->sole();

        $this->assertEquals(['fixed' => 2, 'bonus' => 500, 'quarterly' => 1000, 'productive_min' => 1], $plan->params);
        $tiers = $plan->items->mapWithKeys(fn ($i) => [$i->category => $i->tiers->map(fn ($t) => [(float) $t->min_qty, (float) $t->amount])->all()])->all();
        $this->assertSame([
            'sim' => [[0.0, 0.0], [80.0, 0.0], [100.0, 1.0], [135.0, 2.0]],
            'luce_gas' => [[0.0, 0.5], [80.0, 1.0], [100.0, 2.0], [135.0, 2.5]],
            'fibra' => [[0.0, 0.5], [80.0, 1.0], [100.0, 2.0], [135.0, 2.5]],
        ], $tiers);
        // Prima di dicembre 2026 nessun compenso.
        $this->assertSame(0, $this->month('2026-11')['total']);
        $this->assertSame(200, $this->month('2026-12')['fixed']);
    }

    public function test_dealer_agenti_e_master_coincidono_con_il_file(): void
    {
        $tiers = fn (PayPlan $p) => $p->items->mapWithKeys(fn ($i) => [$i->label => $i->tiers->map(fn ($t) => [(int) $t->min_qty, (float) $t->amount, (float) $t->mnp_amount])->all()])->all();
        $dealer = PayPlan::query()->where('kind', 'dealer')->with('items.tiers')->sole();
        $t = $tiers($dealer);
        $this->assertEquals([[1, 2, 3], [5, 7, 5], [10, 10, 8], [25, 12, 10]], $t['SIM 4,95']);
        $this->assertEquals([[1, 7, 8], [5, 9, 10], [10, 11, 12], [25, 13, 20]], $t['SIM 6,95']);
        $this->assertEquals([1, 5], array_column($t['Fibra'], 0));
        $this->assertEquals([50, 130], array_column($t['Fibra'], 1)); // portabilità: 70 e 150 in totale, vedi FibraPortabilityFix
        $this->assertEquals([[1, 40, 0], [5, 65, 0], [10, 70, 0], [20, 75, 0]], $t['Energy consumer']);
        $this->assertEquals([[1, 60, 0], [5, 80, 0], [10, 85, 0], [20, 90, 0]], $t['Energy business']);
        foreach ($dealer->items->where('category', 'energy') as $i) {
            $this->assertEquals([15, 5], array_column($i->extras, 'amount')); // SDD, email
        }

        $agent = PayPlan::query()->where('kind', 'agent')->with('items.tiers')->orderBy('valid_from')->first();
        $this->assertEquals([1000, 500, 1000], [$agent->param('fixed'), $agent->param('bonus'), $agent->param('quarterly')]);
        $t = $tiers($agent);
        $this->assertEquals([[0, 0, 0], [80, 1, 0], [100, 2, 0], [135, 3, 0]], $t['SIM']);
        $this->assertEquals([[0, 5, 0], [80, 8, 0], [100, 10, 0], [135, 12, 0]], $t['Luce/Gas']);
        $this->assertEquals([[0, 5, 0], [80, 8, 0], [100, 10, 0], [135, 12, 0]], $t['Fibra']);

        $this->assertSame([
            'energy' => [100, 120, 135], 'fibra' => [130, 160, 170], 'sim_495_na' => [10, 20, 20], 'sim_495_mnp' => [28, 38, 48],
            'sim_695_na' => [11, 21, 21], 'sim_695_mnp' => [34, 44, 53],
        ], MasterPlan::DEFAULTS['rates']);
    }

    public function test_senza_target_suo_vale_la_somma_dei_suoi_agenti(): void
    {
        $this->production('2027-03');
        $this->target(['agent_id' => $this->a1->id], '2027-03');
        $this->target(['agent_id' => $this->a2->id], '2027-03');

        $res = $this->month();
        $this->assertEquals(['productive_dealers' => 2, 'sim' => 10, 'luce_gas' => 4, 'fibra' => 2], array_filter($res['target'], fn ($t) => $t !== null));
        // Tutto al 100%: 10 SIM × 1 + 4 × 2 + 2 × 2, più fisso e bonus.
        $this->assertSame(['sim' => 1000, 'luce_gas' => 800, 'fibra' => 400], $res['commissions']);
        $this->assertSame(200 + 2200 + 50000, $res['total']);
        $this->assertSame(0, $res['quarterly']); // gennaio e febbraio senza target
    }

    public function test_target_suo_ha_la_precedenza_voce_per_voce_e_il_premio_trimestrale_matura(): void
    {
        foreach (['2027-01', '2027-02', '2027-03'] as $m) {
            $this->production($m);
            $this->target(['agent_id' => $this->a1->id], $m);
            $this->target(['agent_id' => $this->a2->id], $m);
        }
        $this->assertSame(100000, $this->month()['quarterly']);

        // SIM 7: 143%, fascia più alta. Energia 5: 80%, niente bonus né premio. Fibra resta la somma (2).
        Target::query()->create(['month' => '2027-03-01', 'area_head_id' => $this->head->id, 'sim' => 7, 'luce_gas' => 5]);
        $res = $this->month();
        $this->assertSame(['sim' => 2000, 'luce_gas' => 400, 'fibra' => 400], $res['commissions']);
        $this->assertSame(0, $res['bonus'] + $res['quarterly']);
        $this->assertSame(200 + 2800, $res['total']);
        $this->assertSame(50000 + 400, $res['missed']);
    }

    public function test_se_manca_il_target_di_un_agente_la_somma_non_vale(): void
    {
        $this->production('2027-03');
        $this->target(['agent_id' => $this->a1->id], '2027-03');

        $res = $this->month();
        $this->assertFalse($res['has_target']);
        $this->assertSame(['sim' => 0, 'luce_gas' => 200, 'fibra' => 100], $res['commissions']); // fascia più bassa
        $this->actingAs($this->admin)->get(route('manager.area-head-plan', ['mese' => '2027-03']))->assertOk()->assertSee('Manca il target di: Agente Due');
    }

    public function test_il_target_si_salva_e_si_copia_senza_toccare_quello_del_master(): void
    {
        $this->actingAs($this->admin)->post(route('manager.targets.update'), ['month' => '2027-03', 'master' => ['sim' => 900],
            'area_heads' => [$this->head->id => ['sim' => 40]], 'agents' => [$this->a1->id => ['sim' => 20]]])->assertRedirect();
        $this->assertSame(900, Target::master(now())->sim);
        $this->assertSame(40, Target::forAreaHead($this->head->id, now())->sim);
        $this->assertSame(20, Target::forAgent($this->a1->id, now())->sim);
        $this->actingAs($this->admin)->get(route('manager.targets', ['mese' => '2027-03']))->assertOk()->assertSee('Carla Capo')->assertSee('value="900"', false);

        // Un mese con il solo target del capoarea non ha un target del Master.
        Target::query()->create(['month' => '2027-05-01', 'area_head_id' => $this->head->id, 'sim' => 1]);
        $this->assertNull(Target::master(Carbon::parse('2027-05-01')));

        $this->actingAs($this->admin)->post(route('manager.targets.copy'), ['month' => '2027-04']);
        $this->assertSame(3, Target::query()->where('month', '2027-04-01')->count());
        $this->assertSame(40, Target::forAreaHead($this->head->id, Carbon::parse('2027-04-01'))->sim);
    }

    public function test_piano_per_un_solo_capoarea_dal_costruttore(): void
    {
        $this->actingAs($this->admin)->get(route('manager.pay-plans.create', ['tipo' => 'area_head']))->assertOk()->assertSee('Nuovo piano compensi capoarea');
        $this->actingAs($this->admin)->post(route('manager.pay-plans.store'), ['kind' => 'area_head', 'name' => 'Solo Carla', 'active' => 1, 'valid_from' => '2027-01',
            'params' => ['fixed' => 1500], 'assign' => ['area_head' => [$this->head->id]],
            'items' => [['label' => 'SIM', 'category' => 'sim', 'tier_basis' => 'qty', 'tiers' => [['min_qty' => 1, 'amount' => 0.25]]]]])->assertSessionHasNoErrors();
        $this->production('2027-03');

        $res = $this->month();
        $this->assertSame('Solo Carla', $res['plan_name']);
        $this->assertSame(150000 + 250, $res['total']);
        // Il piano capoarea non entra nei compensi dei suoi agenti.
        $this->assertSame('Agenti', app(AgentEarnings::class)->month($this->a1, now())['plan_name']);
        $this->actingAs($this->admin)->get(route('manager.pay-plans', ['tipo' => 'area_head']))->assertOk()->assertSee('Solo Carla')->assertSee('Capoarea: Carla Capo');
    }

    public function test_pagine_e_margine_del_master(): void
    {
        $this->production('2027-03');
        $costs = app(MasterEarnings::class)->costs($this->admin, now(), 1000000);
        $this->assertSame($this->month()['total'], $costs['area_heads']);
        $this->assertSame(1000000 - $costs['dealers'] - $costs['agents'] - $costs['area_heads'], $costs['margin']);

        $this->actingAs($this->admin)->get(route('manager.master-earnings', ['mese' => '2027-03']))->assertOk()->assertSee('Compensi dei capoarea');
        $this->actingAs($this->admin)->get(route('manager.area-head-plan.show', ['areaHead' => $this->head, 'mese' => '2027-03']))->assertOk()
            ->assertSee('Carla Capo')->assertSee('Dettaglio di marzo 2027')->assertDontSee('SIM altri operatori (ordini');
        $this->actingAs($this->admin)->get(route('progress.index', ['mese' => '2027-03']))->assertOk()->assertSee('Carla Capo');

        // Il capoarea vede i suoi compensi, gli altri ruoli no.
        $this->actingAs($this->head->user)->get(route('areahead.area'))->assertOk()->assertSee('I tuoi compensi di marzo 2027')->assertSee('5,00 €');
        $this->actingAs($this->head->user)->get(route('progress.index'))->assertOk()->assertSee('Le tue fasce');
        $this->actingAs($this->head->user)->get(route('manager.area-head-plan'))->assertForbidden();
        $this->actingAs($this->a1->user)->get(route('progress.index'))->assertOk()->assertDontSee('Carla Capo');
    }
}
