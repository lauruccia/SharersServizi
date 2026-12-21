<?php

namespace Tests\Feature;

use App\Models\Dealer;
use App\Models\ProductionRow;
use App\Models\Target;
use App\Models\User;
use App\Services\MasterEarnings;
use App\Services\MasterPlan;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/** Guadagni del Master dal piano compensi del Master (file del 21/12/2026), visibili solo al back office. */
class MasterEarningsTest extends TestCase
{
    use RefreshDatabase;

    private Dealer $dealer;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-12-21 10:00:00');
        $this->dealer = Dealer::query()->create(['user_id' => User::factory()->create(['role' => 'dealer'])->id, 'business_name' => 'Negozio prova']);

        $n = 0;
        $row = function (array $attrs) use (&$n) {
            ProductionRow::query()->create($attrs + ['dealer_id' => $this->dealer->id, 'contract_id' => 'C'.(++$n), 'external_dealer_id' => 'X',
                'customer_name' => 'CLIENTE', 'service_raw' => 'X', 'outcome' => 'active', 'is_consumer' => true,
                'signed_at' => '2026-11-10', 'signed_month' => '2026-11-01', 'sims_sold' => 0, 'sims_portability' => 0]);
        };
        $row(['service_type' => 'sim', 'sims_sold' => 10, 'sims_portability' => 4, 'offer_code' => 'S_MOB_DE_0926']); // 6 NA + 4 MNP a 4,95
        $row(['service_type' => 'sim', 'sims_sold' => 5, 'sims_portability' => 5, 'offer_code' => 'SMOB_5G_DE_0926']); // 5 MNP a 6,95
        $row(['service_type' => 'luce']);
        $row(['service_type' => 'luce']);
        $row(['service_type' => 'gas']);
        $row(['service_type' => 'luce', 'outcome' => 'pending']);
        $row(['service_type' => 'luce', 'outcome' => 'excluded']);
        foreach (range(1, 3) as $_) {
            $row(['service_type' => 'fibra']);
        }
        // SIM al 100% (fascia base), energy al 150% (fascia alta), fibra al 30% (senza target).
        Target::query()->create(['month' => '2026-11-01', 'sim' => 15, 'luce_gas' => 2, 'fibra' => 10]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_bands_follow_the_master_target_and_apply_to_all_pieces_of_the_line(): void
    {
        $r = app(MasterEarnings::class)->month(Carbon::create(2026, 11, 1));

        $this->assertSame('top', $r['lines']['luce_gas']['band']);
        $this->assertSame('base', $r['lines']['sim']['band']);
        $this->assertSame('none', $r['lines']['fibra']['band']);
        $this->assertSame(40500, $r['lines']['luce_gas']['cents']); // 3 × 135
        $this->assertSame(39000, $r['lines']['fibra']['cents']);    // 3 × 130
        $this->assertSame(49200, $r['lines']['sim']['cents']);      // 6×20 + 4×38 + 5×44
        $this->assertSame(128700, $r['total']);
        $this->assertSame(1, $r['pending']['energy']);
        // Fibra al 100% renderebbe 30 € in più a pezzo.
        $this->assertSame(9000, $r['missed']);
        // Alla fascia successiva della fibra mancano 7 pezzi: 10 × 160 − 390.
        $this->assertSame(['band' => 'base', 'missing' => 7, 'cents' => 160000, 'extra' => 121000], $r['lines']['fibra']['next']);
    }

    public function test_only_back_office_sees_master_earnings(): void
    {
        foreach (['admin', 'superadmin'] as $role) {
            $this->actingAs(User::factory()->create(['role' => $role]))->get(route('manager.master-earnings', ['mese' => '2026-11']))
                ->assertOk()->assertSee('Guadagni del Master')->assertSee('1.287,00 €');
        }
        foreach (['capoarea', 'agent', 'dealer'] as $role) {
            $this->actingAs(User::factory()->create(['role' => $role]))->get(route('manager.master-earnings'))->assertForbidden();
        }
        $this->actingAs(User::factory()->create(['role' => 'admin']))->get('/manager/panoramica')->assertOk()
            ->assertSee('Guadagni del Master dal 1° gennaio')->assertSee('1.287,00 €');
    }

    public function test_new_plan_version_applies_from_its_month_only(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $plan = MasterPlan::DEFAULTS;
        $plan['valid_from'] = '2026-12';
        $plan['rates']['energy'] = [200, 220, 235];
        $plan['sim_695_codes'] = 'SMOB_5G_DE_0926';

        $this->actingAs($admin)->get(route('manager.master-plan'))->assertOk()->assertSee('Piano compensi del Master');
        $this->actingAs($admin)->post(route('manager.master-plan.update'), $plan)->assertSessionHasNoErrors()->assertRedirect();

        $this->assertSame(135.0, MasterPlan::forMonth(Carbon::create(2026, 11, 1))['rates']['energy'][2]);
        $this->assertSame(235.0, MasterPlan::forMonth(Carbon::create(2027, 1, 1))['rates']['energy'][2]);
        $this->assertSame(128700, app(MasterEarnings::class)->month(Carbon::create(2026, 11, 1))['total']);

        $this->actingAs(User::factory()->create(['role' => 'agent']))->post(route('manager.master-plan.update'), $plan)->assertForbidden();
    }
}
