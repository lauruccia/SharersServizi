<?php

namespace Tests\Feature;

use App\Models\Agent;
use App\Models\AreaHead;
use App\Models\Dealer;
use App\Models\ProductionRow;
use App\Models\RegistrationRequest;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/**
 * Home delle aree riservate con i dati veri del mese: ognuno vede solo chi sta sotto di lui.
 * a1, a2 sotto il capoarea "head"; a3 sotto un altro capoarea. Ogni agente ha un dealer.
 */
class AreaHomeTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $headUser;

    private User $otherHeadUser;

    private array $agents = [];

    private array $dealers = [];

    private int $seq = 1;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        $this->admin = User::factory()->create(['role' => 'admin']);
        $this->headUser = User::factory()->create(['role' => 'capoarea', 'name' => 'Capo Uno']);
        $this->otherHeadUser = User::factory()->create(['role' => 'capoarea', 'name' => 'Capo Due']);
        $head = AreaHead::query()->create(['user_id' => $this->headUser->id]);
        $other = AreaHead::query()->create(['user_id' => $this->otherHeadUser->id]);

        foreach (['a1' => $head, 'a2' => $head, 'a3' => $other] as $key => $areaHead) {
            $user = User::factory()->create(['role' => 'agent', 'name' => 'Agente '.$key]);
            $agent = Agent::query()->create(['user_id' => $user->id, 'area_head_id' => $areaHead->id]);
            $dealerUser = User::factory()->create(['role' => 'dealer']);
            $dealer = Dealer::query()->create([
                'user_id' => $dealerUser->id, 'agent_id' => $agent->id, 'business_name' => 'Negozio '.$key,
                'contact_name' => 'Titolare '.$key, 'registry_completed_at' => now(), 'external_code' => 'X'.$key,
            ]);
            $this->agents[$key] = [$user, $agent];
            $this->dealers[$key] = [$dealerUser, $dealer];
        }

        // a1: 6 SIM attive questo mese (scaglione 5–9: 7 € l'una = 42 €), di cui 2 oggi; a3: 3 SIM.
        $this->sim($this->dealers['a1'][1], 4, now()->startOfMonth());
        $this->sim($this->dealers['a1'][1], 2, now());
        $this->sim($this->dealers['a3'][1], 3, now());
    }

    private function sim(Dealer $dealer, int $qty, $date): void
    {
        ProductionRow::query()->create([
            'dealer_id' => $dealer->id, 'contract_id' => 'C'.$this->seq++, 'external_dealer_id' => (string) $dealer->external_code,
            'service_raw' => 'MOBILE_C', 'service_type' => 'sim', 'signed_at' => $date->toDateString(),
            'signed_month' => $date->copy()->startOfMonth()->toDateString(), 'outcome' => ProductionRow::OUTCOME_ACTIVE,
            'sims_sold' => $qty, 'sims_portability' => 0, 'offer_code' => 'S_MOB_DE_0926',
        ]);
    }

    public function test_dealer_home_shows_real_earnings_and_next_tier(): void
    {
        $this->actingAs($this->dealers['a1'][0])->get(route('dealer.area'))
            ->assertOk()
            ->assertSee('Titolare a1')
            ->assertSee('42,00 €')
            ->assertSee('+2 oggi')
            ->assertSee('Ti mancano 4 SIM per lo scaglione 10 – 24', false)
            ->assertDontSee('Negozio a3')
            ->assertSee('ef-bottomnav', false);
    }

    public function test_agent_sees_only_own_portfolio_numbers(): void
    {
        $this->actingAs($this->agents['a1'][0])->get(route('agent.area'))
            ->assertOk()
            ->assertSee('Negozio a1')
            ->assertSee('42,00 €')
            ->assertDontSee('Negozio a2')
            ->assertDontSee('Negozio a3')
            ->assertSee(route('orders.shop', ['dealer' => $this->dealers['a1'][1]->id]), false);

        // a2 non ha contratti: il suo dealer risulta fermo e i compensi sono zero.
        $this->actingAs($this->agents['a2'][0])->get(route('agent.area'))
            ->assertOk()->assertSee('fermo')->assertDontSee('42,00 €')->assertDontSee('Negozio a1');
    }

    public function test_area_head_sees_production_of_own_agents_only(): void
    {
        $this->actingAs($this->headUser)->get(route('areahead.area'))
            ->assertOk()
            ->assertSee('Agente a1')->assertSee('Agente a2')
            ->assertDontSee('Agente a3')->assertDontSee('Negozio a3')
            ->assertSee('42,00 €');
    }

    public function test_order_form_preselects_only_a_dealer_of_the_portfolio(): void
    {
        $agent = $this->agents['a1'][0];
        $mine = $this->dealers['a1'][1];
        $foreign = $this->dealers['a3'][1];

        $this->actingAs($agent)->get(route('orders.create', ['slug' => 'optima', 'dealer' => $mine->id]))
            ->assertRedirect(route('orders.shop', ['dealer' => $mine->id]).'#optima');
        $this->actingAs($agent)->get(route('orders.shop', ['dealer' => $mine->id]))
            ->assertOk()->assertSee('value="'.$mine->id.'" selected', false);
        $this->actingAs($agent)->get(route('orders.shop', ['dealer' => $foreign->id]))
            ->assertOk()->assertDontSee('Negozio a3');
    }

    public function test_back_office_has_badges_and_no_bottom_bar(): void
    {
        $this->actingAs($this->admin)->get(route('manager.dashboard'))
            ->assertOk()->assertDontSee('ef-bottomnav', false);
    }

    public function test_approving_a_dealer_can_assign_the_agent_at_once(): void
    {
        $request = RegistrationRequest::query()->create([
            'profile' => 'dealer', 'name' => 'Mario Rossi', 'business_name' => 'Telefonia Rossi', 'phone' => '333',
            'email' => 'mario@example.com', 'region' => 'Calabria', 'meeting_at' => now()->addDay(), 'privacy_accepted_at' => now(),
        ]);
        $agent = $this->agents['a2'][1];

        $this->actingAs($this->admin)->get(route('manager.requests'))->assertOk()->assertSee('Agente: scegli dopo');
        $this->actingAs($this->admin)->post(route('manager.requests.approve', $request), ['agent_id' => $agent->id])
            ->assertSessionHasNoErrors();

        $dealer = Dealer::query()->where('business_name', 'Telefonia Rossi')->firstOrFail();
        $this->assertSame($agent->id, $dealer->agent_id);
    }

    public function test_only_back_office_can_approve(): void
    {
        $request = RegistrationRequest::query()->create([
            'profile' => 'dealer', 'name' => 'Luca', 'phone' => '333', 'email' => 'luca@example.com', 'region' => 'Lazio',
            'meeting_at' => now()->addDay(), 'privacy_accepted_at' => now(),
        ]);
        $this->actingAs($this->headUser)->post(route('manager.requests.approve', $request), ['agent_id' => $this->agents['a1'][1]->id])
            ->assertForbidden();
        $this->assertSame(RegistrationRequest::PENDING, $request->fresh()->status);
    }
}
