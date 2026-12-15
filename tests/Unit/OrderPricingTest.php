<?php

namespace Tests\Unit;

use App\Models\OtherOperator;
use App\Services\OrderPricing;
use Illuminate\Foundation\Testing\RefreshDatabase;
use InvalidArgumentException;
use Tests\TestCase;

class OrderPricingTest extends TestCase
{
    use RefreshDatabase;

    private OrderPricing $pricing;

    protected function setUp(): void
    {
        parent::setUp();
        $this->pricing = new OrderPricing;
    }

    public function test_sim_optima_cost_2_50_on_all_sims_above_forty(): void
    {
        $this->assertSame(70.0, $this->pricing->simOptima(20)['cost']);
        $this->assertSame(140.0, $this->pricing->simOptima(40)['cost']);
        $this->assertSame(150.0, $this->pricing->simOptima(60)['cost']);
        $this->assertSame(200.0, $this->pricing->simOptima(80)['cost']);
    }

    public function test_sim_optima_only_in_multiples_of_twenty(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->pricing->simOptima(30);
    }

    public function test_plafond_discount_is_4_percent_up_to_300_and_6_percent_above(): void
    {
        $this->assertSame(96.0, $this->pricing->plafond(100)['cost']);
        $this->assertSame(288.0, $this->pricing->plafond(300)['cost']);
        $this->assertSame(376.0, $this->pricing->plafond(400)['cost']);
        $this->assertSame(1410.0, $this->pricing->plafond(1500)['cost']);
    }

    public function test_plafond_outside_limits_is_refused(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->pricing->plafond(2000);
    }

    public function test_optima_order_ships_only_when_there_are_sims(): void
    {
        $this->assertSame(96.0, $this->pricing->optimaOrder(100, null)['total']);
        $this->assertSame(76.0, $this->pricing->optimaOrder(null, 20)['total']);
        $this->assertSame(96.0 + 150.0 + 6.0, $this->pricing->optimaOrder(100, 60)['total']);
    }

    private function op(string $name): int
    {
        return (int) OtherOperator::query()->where('name', $name)->value('id');
    }

    public function test_other_operators_packages_and_fixed_shipping(): void
    {
        // Listino di partenza: da 1 pz il prezzo pieno, da 51 il prezzo ridotto, su tutte le SIM del pacchetto.
        $order = $this->pricing->otherOperatorsOrder([
            $this->op('Daily Telecom') => 50, $this->op('Italia Power') => 100, $this->op('E-mobile') => 0, $this->op('Iliad') => 75, $this->op('1mobile') => 50,
        ]);
        $this->assertSame(450.0 + 850.0 + 900.0 + 250.0 + 8.0, $order['total']);
        $this->assertCount(4, $order['lines']);
        $this->assertSame(12.0, $order['lines'][2]['unit_price']);
        $this->assertSame(['cost' => 325.0, 'agent_margin' => 50.0], $this->pricing->otherOperatorMargins(OtherOperator::query()->find($this->op('Daily Telecom')), 50));
        $this->assertSame(['cost' => 350.0, 'agent_margin' => 50.0], $this->pricing->otherOperatorMargins(OtherOperator::query()->find($this->op('1mobile')), 100));
    }

    public function test_other_operators_refuse_packages_not_in_the_list(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->pricing->otherOperatorsOrder([$this->op('Daily Telecom') => 60]);
    }

    public function test_other_operators_refuse_disabled_operators(): void
    {
        OtherOperator::query()->where('name', 'Iliad')->update(['active' => false]);
        $this->expectException(InvalidArgumentException::class);
        $this->pricing->otherOperatorsOrder([$this->op('Iliad') => 50]);
    }

    public function test_any_number_of_tiers(): void
    {
        $op = OtherOperator::query()->create(['name' => 'Nuovo', 'quantities' => '10, 20, 30']);
        $op->tiers()->createMany([
            ['min_qty' => 1, 'price' => 5], ['min_qty' => 20, 'price' => 4], ['min_qty' => 30, 'price' => 3.5],
        ]);
        foreach ([10 => 5.0, 20 => 4.0, 30 => 3.5] as $pieces => $price) {
            $this->assertSame($price, $this->pricing->otherOperatorsOrder([$op->id => $pieces])['lines'][0]['unit_price']);
        }
    }
}
