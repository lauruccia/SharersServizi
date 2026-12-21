<?php

namespace Tests\Feature;

use App\Models\Order;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DashboardTest extends TestCase
{
    use RefreshDatabase;

    public function test_manager_sees_overview_with_links_to_detail_pages(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);

        $this->actingAs($admin)->get('/manager/panoramica')
            ->assertOk()
            ->assertSee('Panoramica')
            ->assertSee(route('manager.requests'), false)
            ->assertSee(route('manager.orders'), false)
            ->assertSee(route('production.index'), false);
    }

    public function test_overview_is_back_office_only(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'dealer']))->get('/manager/panoramica')->assertForbidden();
        $this->actingAs(User::factory()->create(['role' => 'agent']))->get('/manager/panoramica')->assertForbidden();
    }

    public function test_back_office_lands_on_overview(): void
    {
        $this->assertSame('manager.dashboard', User::factory()->create(['role' => 'superadmin'])->homeRoute());
    }

    public function test_big_boxes_link_to_the_page_where_the_data_is_set(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $html = $this->actingAs($admin)->get('/manager/panoramica')->assertOk()->getContent();

        // Fatturato totale -> Fatture Optima, previsto -> guadagni del Master, perso e target -> Target.
        $this->assertMatchesRegularExpression('#<a class="ef-hero-kpi ef-card--link[^"]*" href="'.preg_quote(route('manager.invoices'), '#').'">#', $html);
        $this->assertMatchesRegularExpression('#<a class="ef-card ef-card--dark ef-card--link" href="'.preg_quote(route('manager.master-earnings'), '#').'">#', $html);
        $this->assertMatchesRegularExpression('#<a class="ef-card ef-card--risk ef-card--link" href="'.preg_quote(route('manager.targets'), '#').'">#', $html);
        $this->assertStringContainsString('Assegna il target del mese', $html);
        // Niente link annidati dentro i riquadri cliccabili.
        $this->assertDoesNotMatchRegularExpression('#<a class="ef-hero-kpi[^>]*>(?:(?!</a>).)*<a #s', $html);

        $this->actingAs($admin)->get('/manager/panoramica?scheda=altri')->assertOk()
            ->assertSee(route('manager.orders', ['tipo' => 'altri_operatori']), false)
            ->assertSee(route('manager.other-operators'), false)
            ->assertSee(route('manager.agent-plan'), false);
    }

    public function test_orders_page_filters_by_type(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        foreach (['optima' => 'OPT-NEGOZIO', 'altri_operatori' => 'SIM-NEGOZIO'] as $type => $name) {
            Order::query()->create([
                'type' => $type, 'business_name' => $name, 'delivery_address' => 'Via Roma 1', 'customer_email' => 'n@example.com',
                'order_date' => now()->toDateString(), 'shipping_cost' => 0, 'total' => 10, 'payment_method' => 'bonifico',
            ]);
        }

        $this->actingAs($admin)->get('/manager/ordini?tipo=altri_operatori')->assertOk()->assertSee('SIM-NEGOZIO')->assertDontSee('OPT-NEGOZIO');
        $this->actingAs($admin)->get('/manager/ordini')->assertOk()->assertSee('SIM-NEGOZIO')->assertSee('OPT-NEGOZIO');
        $this->actingAs($admin)->get('/manager/ordini?tipo=inventato')->assertOk()->assertSee('OPT-NEGOZIO');
    }
}
