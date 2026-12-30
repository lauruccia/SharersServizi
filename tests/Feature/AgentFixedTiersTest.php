<?php

namespace Tests\Feature;

use App\Models\Agent;
use App\Models\Dealer;
use App\Models\PayPlan;
use App\Models\ProductionRow;
use App\Models\Setting;
use App\Models\Target;
use App\Models\User;
use App\Services\AgentEarnings;
use App\Services\AgentFixedTiers;
use App\Services\BillingInvite;
use App\Services\PlanResolver;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/** Fisso degli agenti a fasce sul target di luce e gas (richiesta del cliente del 30/12/2026). */
class AgentFixedTiersTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private Agent $agent;

    private Dealer $dealer;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(Carbon::create(2026, 12, 30, 10));
        $this->admin = User::factory()->create(['role' => 'admin']);
        $this->agent = Agent::query()->create(['user_id' => User::factory()->create(['role' => 'agent'])->id]);
        $this->dealer = Dealer::query()->create(['agent_id' => $this->agent->id, 'business_name' => 'Negozio', 'contact_name' => 'T',
            'email' => 'n@example.com', 'operating_address' => 'Via Roma 1', 'registry_completed_at' => now(), 'external_code' => 'D1']);
        app(PlanResolver::class)->forAgent($this->agent, now()); // eventuale conversione del primo uso
    }

    private function runFix(): void
    {
        if (Setting::get(AgentFixedTiers::FLAG) === null) {
            AgentFixedTiers::run();
        }
    }

    /** Un mese con $done contratti (metà luce e metà gas) su un target di 100. */
    private function month(string $month, int $done, ?int $target = 100): array
    {
        ProductionRow::query()->delete();
        Target::query()->delete();
        foreach (range(1, max(1, $done)) as $i) {
            if ($done === 0) {
                break;
            }
            ProductionRow::query()->create(['dealer_id' => $this->dealer->id, 'contract_id' => 'C'.$i, 'external_dealer_id' => 'D1',
                'service_raw' => $i % 2 ? 'ENERGIA_C' : 'GAS_C', 'service_type' => $i % 2 ? 'luce' : 'gas', 'signed_at' => $month.'-05', 'signed_month' => $month.'-01',
                'outcome' => ProductionRow::OUTCOME_ACTIVE, 'sims_sold' => 0, 'sims_portability' => 0]);
        }
        if ($target !== null) {
            Target::query()->create(['agent_id' => $this->agent->id, 'month' => $month.'-01', 'luce_gas' => $target, 'sim' => 10, 'fibra' => 10, 'productive_dealers' => 1]);
        }

        return app(AgentEarnings::class)->month($this->agent, Carbon::parse($month.'-01'));
    }

    public function test_fisso_a_fasce_da_dicembre_e_mesi_prima_invariati(): void
    {
        $this->runFix();
        foreach ([[0, 25000], [49, 25000], [50, 50000], [79, 50000], [80, 100000], [100, 100000], [140, 100000]] as [$done, $fixed]) {
            $this->assertSame($fixed, $this->month('2026-12', $done)['fixed'], "$done%");
        }
        $this->assertSame(25000, $this->month('2026-12', 90, null)['fixed'], 'senza target: prima fascia');
        $this->assertSame(25000, $this->month('2027-02', 10)['fixed']);
        $this->assertSame(100000, $this->month('2026-11', 10)['fixed']);
        $this->assertNull($this->month('2026-11', 10)['fixed_tier']);
    }

    public function test_cambia_solo_il_fisso_e_gira_una_volta_sola(): void
    {
        $this->runFix();
        AgentFixedTiers::run();
        [$old, $new] = PayPlan::query()->where('kind', 'agent')->with('items.tiers', 'assignments')->orderBy('valid_from')->get()->all();
        $this->assertSame(2, PayPlan::query()->where('kind', 'agent')->count());
        $this->assertSame(['2020-01-01', '2026-11-30'], [$old->valid_from->toDateString(), $old->valid_to->endOfMonth()->toDateString()]);
        $this->assertSame(['2026-12-01', null], [$new->valid_from->toDateString(), $new->valid_to]);
        $flat = fn (PayPlan $p) => [$p->param('bonus'), $p->param('quarterly'), $p->param('productive_min'), $p->assignments->map->only(['scope', 'scope_id'])->all(),
            $p->items->map(fn ($i) => [$i->category, $i->tier_basis, $i->tiers->map->only(['min_qty', 'amount'])->all()])->all()];
        $this->assertEquals($flat($old), $flat($new));
        $this->assertSame([], PayPlan::query()->where('kind', 'area_head')->sole()->param('fixed_tiers'));

        $res = $this->month('2026-12', 60);
        $this->assertSame(60 * 500, $res['commissions']['luce_gas']);
        // Perde: fisso 1.000 − 500, provvigioni 60 × (10 − 5), bonus 500.
        $this->assertSame(50000 + 30000 + 50000, $res['missed']);
        $this->assertSame(20, $res['fixed_tier']['missing']);
        $line = (app(BillingInvite::class)->forAgent($this->agent, Carbon::parse('2026-12-01'))['lines'])[0];
        $this->assertSame(['Fisso mensile', 'luce e gas al 60% del target', 50000], array_values($line));
    }

    public function test_un_fisso_deciso_a_mano_non_si_tocca(): void
    {
        PayPlan::query()->where('kind', 'agent')->delete();
        Setting::query()->whereKey(AgentFixedTiers::FLAG)->delete();
        $plan = PayPlan::query()->create(['name' => 'A mano', 'kind' => 'agent', 'active' => true, 'additive' => false, 'valid_from' => '2026-01-01', 'params' => ['fixed' => 1200]]);
        AgentFixedTiers::run();
        $this->assertSame(1, PayPlan::query()->where('kind', 'agent')->count());
        $this->assertSame(['fixed' => 1200], $plan->fresh()->params);
    }

    public function test_le_fasce_si_modificano_dal_piano(): void
    {
        $this->runFix();
        $plan = PayPlan::query()->where('kind', 'agent')->orderByDesc('valid_from')->first();
        $this->actingAs($this->admin)->get(route('manager.pay-plans.edit', $plan))->assertOk()->assertSee('Fisso a fasce sul target di luce e gas');
        $save = fn (array $tiers) => $this->actingAs($this->admin)->post(route('manager.pay-plans.update', $plan), [
            'name' => 'Agenti', 'active' => 1, 'valid_from' => '2026-12', 'assign' => ['all' => 1],
            'params' => ['fixed' => 1000, 'fixed_tiers' => $tiers],
            'items' => [['label' => 'Luce/Gas', 'category' => 'luce_gas', 'tier_basis' => 'target', 'tiers' => [['min_qty' => 0, 'amount' => 5]]]],
        ]);
        $save([['from' => 10, 'amount' => 100]])->assertSessionHasErrors('params.fixed_tiers');
        $save([['from' => 0, 'amount' => 100], ['from' => 0, 'amount' => 200]])->assertSessionHasErrors('params.fixed_tiers');
        $save([['from' => 0, 'amount' => 100], ['from' => 50, 'amount' => '']])->assertSessionHasErrors();
        $save([['from' => 80, 'amount' => 750], ['from' => 0, 'amount' => 300], ['from' => '', 'amount' => '']])->assertSessionHasNoErrors();
        $this->assertSame(75000, $this->month('2026-12', 85)['fixed']);
        $this->assertSame(30000, $this->month('2026-12', 79)['fixed']);

        $this->month('2026-12', 60);
        $this->actingAs($this->agent->user)->get(route('agent.area'))->assertOk()->assertSee('luce e gas al 60% del target')->assertSee('Con altri 20 contratti');
        $this->actingAs($this->admin)->get(route('manager.agent-plan', ['mese' => '2026-12']))->assertOk();

        $save([['from' => '', 'amount' => '']])->assertSessionHasNoErrors();
        $this->assertSame(100000, $this->month('2026-12', 10)['fixed']); // senza fasce torna il fisso unico
    }
}
