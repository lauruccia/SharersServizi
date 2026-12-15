<?php

namespace Tests\Feature;

use App\Models\Agent;
use App\Models\Dealer;
use App\Models\Order;
use App\Models\OtherOperator;
use App\Models\User;
use App\Services\AgentEarnings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Listino altri operatori gestito dal back office (richiesta di Laura del 15/12/2026). */
class OtherOperatorsTest extends TestCase
{
    use RefreshDatabase;

    private function dealer(?int $agentId = null): Dealer
    {
        return Dealer::query()->create([
            'agent_id' => $agentId, 'business_name' => 'Negozio', 'contact_name' => 'Titolare',
            'email' => 'negozio'.uniqid().'@example.com', 'operating_address' => 'Via Roma 1', 'registry_completed_at' => now(),
        ]);
    }

    private function admin(): User
    {
        return User::factory()->create(['role' => 'admin']);
    }

    public function test_admin_adds_an_operator_with_many_tiers(): void
    {
        $admin = $this->admin();
        $this->actingAs($admin)->get(route('manager.other-operators'))->assertOk()->assertSee('Iliad')->assertSee('Listino SIM altri operatori')
            ->assertSee('Piani compensi e listini')->assertSee('Dealer Optima (SIM, fibra, energia)');

        $this->actingAs($admin)->post(route('manager.other-operators.store'), [
            'name' => 'Very Mobile', 'quantities' => '20, 50; 100', 'active' => 1,
            'tiers' => [
                ['min_qty' => 51, 'price' => 6, 'cost' => 4, 'agent_margin' => 0.8],
                ['min_qty' => 1, 'price' => 7, 'cost' => 4, 'agent_margin' => 1],
                ['min_qty' => 100, 'price' => 5.5, 'cost' => 4, 'agent_margin' => 0.5],
                ['min_qty' => null, 'price' => null, 'cost' => null, 'agent_margin' => null],
            ],
        ])->assertRedirect(route('manager.other-operators'));

        $op = OtherOperator::query()->where('name', 'Very Mobile')->sole();
        $this->assertSame([20, 50, 100], $op->quantityList());
        $this->assertSame([1, 51, 100], $op->tiers->pluck('min_qty')->all());
        $this->assertSame(5.5, $op->tierFor(100)->price);
    }

    public function test_tiers_must_start_from_one(): void
    {
        $this->actingAs($this->admin())->post(route('manager.other-operators.store'), [
            'name' => 'X', 'quantities' => '50', 'tiers' => [['min_qty' => 10, 'price' => 5]],
        ])->assertSessionHasErrors('tiers');
        $this->assertNull(OtherOperator::query()->where('name', 'X')->first());
    }

    public function test_operator_with_orders_is_only_disabled(): void
    {
        $dealer = $this->dealer();
        $iliad = OtherOperator::query()->where('name', 'Iliad')->sole();
        Order::query()->create([
            'type' => 'altri_operatori', 'dealer_id' => $dealer->id, 'business_name' => 'N', 'delivery_address' => 'Via 1',
            'customer_email' => 'n@example.com', 'order_date' => now()->toDateString(), 'total' => 633, 'payment_method' => 'bonifico',
        ])->items()->create(['description' => 'SIM Iliad (pacchetto da 50 pezzi)', 'quantity' => 50, 'unit_price' => 12.5, 'amount' => 625, 'other_operator_id' => $iliad->id]);

        $this->actingAs($this->admin())->post(route('manager.other-operators.destroy', $iliad))->assertRedirect();
        $this->assertFalse($iliad->fresh()->active);

        $daily = OtherOperator::query()->where('name', 'Daily Telecom')->sole();
        $this->actingAs($this->admin())->post(route('manager.other-operators.destroy', $daily))->assertRedirect();
        $this->assertNull($daily->fresh());
    }

    public function test_agent_margin_enters_the_agent_compensation(): void
    {
        $agentUser = User::factory()->create(['role' => 'agent']);
        $agent = Agent::query()->create(['user_id' => $agentUser->id]);
        $dealer = $this->dealer($agent->id);
        $before = app(AgentEarnings::class)->month($agent, now())['total'];

        Order::query()->create([
            'type' => 'altri_operatori', 'dealer_id' => $dealer->id, 'agent_id' => $agent->id, 'business_name' => 'N', 'delivery_address' => 'Via 1',
            'customer_email' => 'n@example.com', 'order_date' => now()->toDateString(), 'total' => 633, 'payment_method' => 'bonifico',
        ])->items()->create(['description' => 'SIM Iliad (pacchetto da 50 pezzi)', 'quantity' => 50, 'unit_price' => 12.5, 'amount' => 625, 'cost' => 400, 'agent_margin' => 100]);

        $res = app(AgentEarnings::class)->month($agent, now());
        $this->assertSame(10000, $res['other_operators']);
        $this->assertSame($before + 10000, $res['total']);
    }

    public function test_dealer_and_agent_cannot_manage_the_list(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'dealer']))->get(route('manager.other-operators'))->assertForbidden();
        $this->actingAs(User::factory()->create(['role' => 'agent']))->get(route('manager.other-operators'))->assertForbidden();
    }
}
