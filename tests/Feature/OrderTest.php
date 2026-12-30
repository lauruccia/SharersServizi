<?php

namespace Tests\Feature;

use App\Mail\OrderPlacedMail;
use App\Models\ActivityLog;
use App\Models\Agent;
use App\Models\Dealer;
use App\Models\Order;
use App\Models\OrderPaymentProof;
use App\Models\OtherOperator;
use App\Models\Promo;
use App\Models\User;
use App\Services\OrderPrices;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class OrderTest extends TestCase
{
    use RefreshDatabase;

    private User $agentUser;

    private User $dealerUser;

    private Dealer $dealer;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        $this->agentUser = User::factory()->create(['role' => 'agent', 'name' => 'Anna Bianchi']);
        $agent = Agent::query()->create(['user_id' => $this->agentUser->id]);
        $this->dealerUser = User::factory()->create(['role' => 'dealer']);
        $this->dealer = Dealer::query()->create([
            'user_id' => $this->dealerUser->id, 'agent_id' => $agent->id, 'business_name' => 'Telefonia Rossi',
            'email' => 'rossi@example.com', 'operating_address' => 'Via Roma 1, Reggio Calabria', 'registry_completed_at' => now(),
        ]);
    }

    private function delivery(array $extra = []): array
    {
        return array_merge([
            'delivery_contact' => 'Mario Rossi',
            'delivery_address' => 'Via Roma 1',
            'delivery_zip' => '89100',
            'delivery_city' => 'Reggio Calabria',
            'delivery_province' => 'rc',
            'delivery_phone' => '333 1234567',
            'payment_method' => 'bonifico',
        ], $extra);
    }

    /** Carrello → cassa → conferma, come farebbe chi ordina dal telefono. */
    private function order(User $user, array $cart, array $delivery = [], ?int $dealerId = null)
    {
        $this->actingAs($user)->post('/ordini/carrello', ['dealer_id' => $dealerId ?? $this->dealer->id] + $cart)->assertRedirect(route('orders.checkout'));
        $this->actingAs($user)->get('/ordini/cassa')->assertOk();

        return $this->actingAs($user)->post('/ordini/cassa', ['token' => session('order_cart.token')] + $this->delivery($delivery));
    }

    public function test_shop_shows_every_product_in_one_page_and_old_links_jump_to_the_right_section(): void
    {
        foreach (['optima' => 'optima', 'sim' => 'sim', 'promo' => 'promo', 'altro' => 'altro'] as $slug => $anchor) {
            $this->actingAs($this->dealerUser)->get('/ordini/nuovo/'.$slug)->assertRedirect(route('orders.shop').'#'.$anchor);
        }
        $this->actingAs($this->dealerUser)->get('/ordini/nuovo')->assertOk()
            ->assertSee('Cosa vuoi ordinare?')->assertSee('Plafond ricariche')->assertSee('SIM Optima')->assertSee('Iliad')
            ->assertDontSee('Ordine libero')->assertDontSee('Ordini per il dealer');
        $this->actingAs($this->agentUser)->get('/ordini/nuovo')->assertOk()->assertSee('Ordini per il dealer')->assertDontSee('Ordine libero');
    }

    public function test_optima_order_is_priced_by_the_server_and_emailed_with_copy_to_the_customer(): void
    {
        $this->order($this->dealerUser, ['plafond' => 400, 'sim_quantity' => 60, 'total' => 1, 'price' => 0.01])->assertRedirect();

        $order = Order::query()->with('items')->sole();
        $this->assertSame('ORD-'.now()->year.'-00001', $order->number);
        $this->assertSame($order->number, $order->cart_ref);
        $this->assertSame('optima', $order->type);
        $this->assertSame('376.00', $order->items[0]->amount); // 400 € - 6%
        $this->assertSame('plafond', $order->items[0]->kind);
        $this->assertSame('150.00', $order->items[1]->amount); // 60 SIM a 2,50 €
        $this->assertSame('6.00', $order->shipping_cost);
        $this->assertSame('532.00', $order->total);
        $this->assertSame('Anna Bianchi', $order->agent_name);
        $this->assertSame('in_attesa', $order->payment_status);
        $this->assertSame('ricevuto', $order->status);
        $this->assertSame('RC', $order->delivery_province);
        $this->assertSame('Via Roma 1, 89100 Reggio Calabria (RC)', $order->fullAddress());
        $this->assertNotNull($order->emailed_at);

        Mail::assertSent(OrderPlacedMail::class, fn (OrderPlacedMail $m) => $m->hasTo('gestioneordini@sharers.it')
            && $m->hasCc('rossi@example.com') && str_contains($m->render(), '532,00'));
        $this->actingAs($this->dealerUser)->get('/ordini/'.$order->id)->assertRedirect(route('orders.group', $order->number).'#ord-'.$order->id);
        $this->actingAs($this->dealerUser)->get(route('orders.group', $order->number))->assertOk()->assertSee($order->number)->assertSee('532,00')->assertSee('Riordina');
        // Il carrello si svuota dopo l'invio.
        $this->assertNull(session('order_cart'));
    }

    public function test_one_cart_with_three_kinds_of_products_becomes_one_order_in_three_parts(): void
    {
        $promo = Promo::query()->create(['name' => 'Smart TV', 'price' => 279, 'duration_hours' => 24, 'starts_at' => now(), 'ends_at' => now()->addDay()]);
        $iliad = OtherOperator::query()->where('name', 'Iliad')->value('id');

        $this->order($this->dealerUser, ['sim_quantity' => 20, 'packages' => [$iliad => 50], 'promos' => [$promo->id => 2]])->assertRedirect();

        $orders = Order::query()->orderBy('id')->get();
        $this->assertSame(['optima', 'altri_operatori', 'promo'], $orders->pluck('type')->all());
        $this->assertSame([$orders[0]->number], $orders->pluck('cart_ref')->unique()->values()->all());
        $this->assertSame(['76.00', '633.00', '558.00'], $orders->pluck('total')->all()); // 20 × 3,50 + 6 · 50 × 12,50 + 8 · 2 × 279
        Mail::assertSent(OrderPlacedMail::class, 1);

        $page = $this->actingAs($this->dealerUser)->get(route('orders.group', $orders[0]->number))->assertOk();
        $page->assertSee('3 parti')->assertSee('1.267,00 €');
        // Nell'elenco è un ordine solo.
        $this->actingAs($this->dealerUser)->get('/ordini')->assertOk()->assertSee($orders[0]->number)->assertDontSee($orders[1]->number);

        // Il bonifico è uno: "Segna pagato" vale per tutte le parti.
        $manager = User::factory()->create(['role' => 'admin']);
        $this->actingAs($manager)->post("/manager/ordini/{$orders[2]->id}/pagato")->assertRedirect();
        $this->assertSame(3, Order::query()->where('payment_status', 'pagato')->count());
    }

    public function test_single_shipping_option_charges_one_shipment_for_the_whole_cart(): void
    {
        config(['effepi.cart.single_shipping' => true]);
        $iliad = OtherOperator::query()->where('name', 'Iliad')->value('id');
        $this->order($this->dealerUser, ['sim_quantity' => 20, 'packages' => [$iliad => 50]]);

        $this->assertSame(['0.00', '8.00'], Order::query()->orderBy('id')->pluck('shipping_cost')->all());
        $this->assertSame('70.00', Order::query()->where('type', 'optima')->value('total'));
    }

    public function test_second_tap_on_confirm_does_not_create_a_duplicate(): void
    {
        $this->actingAs($this->dealerUser)->post('/ordini/carrello', ['dealer_id' => $this->dealer->id, 'plafond' => 100]);
        $token = session('order_cart.token');
        $this->actingAs($this->dealerUser)->post('/ordini/cassa', ['token' => $token] + $this->delivery())->assertRedirect();
        $ref = Order::query()->sole()->number;

        $this->actingAs($this->dealerUser)->post('/ordini/cassa', ['token' => $token] + $this->delivery())
            ->assertRedirect(route('orders.group', $ref));
        $this->assertSame(1, Order::query()->count());
        Mail::assertSent(OrderPlacedMail::class, 1);
    }

    public function test_order_is_saved_even_if_the_email_fails_and_back_office_can_resend_it(): void
    {
        Mail::shouldReceive('to')->andThrow(new \RuntimeException('SMTP giù'));
        $this->order($this->dealerUser, ['plafond' => 100])->assertRedirect()->assertSessionHas('status');
        $order = Order::query()->sole();
        $this->assertNull($order->emailed_at);

        $manager = User::factory()->create(['role' => 'admin']);
        $this->actingAs($manager)->get('/manager/ordini')->assertOk()->assertSee('email non inviata');
    }

    public function test_order_date_is_set_by_the_server(): void
    {
        $this->order($this->dealerUser, ['plafond' => 100], ['order_date' => '2020-01-01']);
        $this->assertSame(now()->toDateString(), Order::query()->sole()->order_date->toDateString());
    }

    public function test_copy_goes_to_the_dealer_email_not_to_an_address_typed_in_the_form(): void
    {
        $this->order($this->dealerUser, ['plafond' => 100], ['customer_email' => 'spam@example.net']);
        $this->assertSame('rossi@example.com', Order::query()->sole()->customer_email);
        Mail::assertSent(OrderPlacedMail::class, fn (OrderPlacedMail $m) => ! $m->hasCc('spam@example.net'));
    }

    public function test_delivery_needs_a_real_cap_province_and_phone(): void
    {
        $this->actingAs($this->dealerUser)->post('/ordini/carrello', ['dealer_id' => $this->dealer->id, 'plafond' => 100]);
        $token = session('order_cart.token');
        $this->actingAs($this->dealerUser)->post('/ordini/cassa', ['token' => $token] + $this->delivery(['delivery_zip' => '891', 'delivery_province' => 'Reggio', 'delivery_phone' => 'chiamami']))
            ->assertSessionHasErrors(['delivery_zip', 'delivery_province', 'delivery_phone']);
        $this->assertSame(0, Order::query()->count());
    }

    public function test_checkout_proposes_the_delivery_of_the_last_order(): void
    {
        $this->order($this->dealerUser, ['plafond' => 100], ['delivery_address' => 'Corso Garibaldi 9', 'delivery_zip' => '89125']);
        $this->actingAs($this->dealerUser)->post('/ordini/carrello', ['dealer_id' => $this->dealer->id, 'plafond' => 200]);
        $this->actingAs($this->dealerUser)->get('/ordini/cassa')->assertOk()->assertSee('Corso Garibaldi 9')->assertSee('89125');
    }

    public function test_plafond_only_has_no_shipping(): void
    {
        $this->order($this->dealerUser, ['plafond' => 100]);
        $order = Order::query()->sole();
        $this->assertSame('0.00', $order->shipping_cost);
        $this->assertSame('96.00', $order->total);
    }

    public function test_invalid_optima_orders_are_refused(): void
    {
        $this->actingAs($this->dealerUser);
        $this->post('/ordini/carrello', ['dealer_id' => $this->dealer->id])->assertSessionHasErrors('order');
        $this->post('/ordini/carrello', ['dealer_id' => $this->dealer->id, 'sim_quantity' => 30])->assertSessionHasErrors('order');
        $this->post('/ordini/carrello', ['dealer_id' => $this->dealer->id, 'plafond' => 250])->assertSessionHasErrors('order');
        // Il carrello sbagliato resta (si corregge senza ricominciare), ma la cassa non si apre.
        $this->get('/ordini/cassa')->assertRedirect();

        $this->post('/ordini/carrello', ['dealer_id' => $this->dealer->id, 'plafond' => 100])->assertRedirect(route('orders.checkout'));
        $this->post('/ordini/cassa', ['token' => session('order_cart.token')] + $this->delivery(['payment_method' => 'carta']))->assertSessionHasErrors('payment_method');
        $this->assertSame(0, Order::query()->count());
        Mail::assertNothingSent();
    }

    public function test_other_operators_section_lists_five_operators_without_effepi_costs(): void
    {
        $this->actingAs($this->dealerUser)->get('/ordini/nuovo')->assertOk()
            ->assertSee('Iliad')->assertSee('1mobile')->assertSee('NS74')
            ->assertDontSee('margins')->assertDontSee('agent_margin')->assertDontSee('"cost"', false);
    }

    public function test_other_operators_order(): void
    {
        $this->order($this->dealerUser, ['packages' => [
            OtherOperator::query()->where('name', 'Daily Telecom')->value('id') => 50,
            OtherOperator::query()->where('name', 'E-mobile')->value('id') => 200,
            OtherOperator::query()->where('name', 'Iliad')->value('id') => 0,
        ]])->assertRedirect();
        $order = Order::query()->with('items')->sole();
        $this->assertCount(2, $order->items);
        $this->assertSame('8.00', $order->shipping_cost);
        $this->assertSame('2158.00', $order->total); // 50 × 9,00 + 200 × 8,50 + 8
        // Costo Effepi e margine agente restano sulla riga per i conteggi.
        $this->assertSame('325.00', $order->items[0]->cost);
        $this->assertSame('200.00', $order->items[1]->agent_margin);
    }

    public function test_promo_order_uses_the_promo_price_caps_pieces_and_refuses_expired_promos(): void
    {
        $promo = Promo::query()->create(['name' => 'Smart TV', 'price' => 279, 'duration_hours' => 24, 'starts_at' => now(), 'ends_at' => now()->addDay()]);

        $this->actingAs($this->dealerUser)->post('/ordini/carrello', ['dealer_id' => $this->dealer->id, 'promos' => [$promo->id => 5000]])->assertSessionHasErrors('order');

        $this->order($this->dealerUser, ['promos' => [$promo->id => 2]])->assertRedirect();
        $order = Order::query()->with('items')->sole();
        $this->assertSame('558.00', $order->total);
        $this->assertNull($order->shipping_cost);
        $this->assertSame($promo->id, $order->items[0]->promo_id);

        // Scaduta tra carrello e conferma: la cassa la rifiuta.
        $this->actingAs($this->dealerUser)->post('/ordini/carrello', ['dealer_id' => $this->dealer->id, 'promos' => [$promo->id => 1]]);
        $token = session('order_cart.token');
        $this->travel(25)->hours();
        $this->actingAs($this->dealerUser)->post('/ordini/cassa', ['token' => $token] + $this->delivery())->assertSessionHasErrors('order');
        $this->assertSame(1, Order::query()->count());
    }

    public function test_free_price_order_is_only_for_the_back_office(): void
    {
        $rows = [['quantity' => 2, 'description' => 'Espositore da banco', 'unit_price' => '35.50'], ['quantity' => '', 'description' => '', 'unit_price' => '']];

        // Il dealer non può scriversi i prezzi: le righe libere si ignorano.
        $this->actingAs($this->dealerUser)->post('/ordini/carrello', ['dealer_id' => $this->dealer->id, 'goods_type' => 'Materiale', 'rows' => $rows])->assertSessionHasErrors('order');

        $manager = User::factory()->create(['role' => 'admin']);
        $this->actingAs($manager)->post('/ordini/carrello', ['dealer_id' => $this->dealer->id, 'rows' => $rows])->assertSessionHasErrors('order'); // manca il tipo di merce
        $this->actingAs($manager)->post('/ordini/carrello', ['dealer_id' => $this->dealer->id, 'goods_type' => 'Materiale', 'rows' => [['quantity' => 2, 'description' => '', 'unit_price' => 5]]])->assertSessionHasErrors('order');
        $this->order($manager, ['goods_type' => 'Materiale', 'rows' => $rows])->assertRedirect();
        $order = Order::query()->sole();
        $this->assertSame('71.00', $order->total);
        $this->assertSame('generico', $order->type);
        $this->assertSame($manager->id, $order->user_id);
    }

    public function test_dealer_without_complete_registry_cannot_order_even_by_posting_directly(): void
    {
        $this->dealer->update(['registry_completed_at' => null]);
        $this->actingAs($this->dealerUser)->get('/ordini/nuovo')->assertRedirect('/dealer');
        $this->actingAs($this->dealerUser)->post('/ordini/carrello', ['dealer_id' => $this->dealer->id, 'plafond' => 100])->assertSessionHasErrors('dealer_id');
        $this->assertSame(0, Order::query()->count());
    }

    public function test_agent_orders_only_for_dealers_of_his_portfolio(): void
    {
        $otherAgentUser = User::factory()->create(['role' => 'agent']);
        $otherAgent = Agent::query()->create(['user_id' => $otherAgentUser->id]);
        $foreign = Dealer::query()->create(['agent_id' => $otherAgent->id, 'business_name' => 'Negozio Altrui', 'registry_completed_at' => now()]);

        $this->actingAs($this->agentUser)->post('/ordini/carrello', ['dealer_id' => $foreign->id, 'plafond' => 100])->assertSessionHasErrors('dealer_id');
        $this->order($this->agentUser, ['plafond' => 100])->assertRedirect();

        $order = Order::query()->sole();
        $this->assertSame($this->dealer->id, $order->dealer_id);
        $this->assertSame($this->agentUser->id, $order->user_id);

        // Chi vede l'ordine: il dealer, il suo agente, non gli altri.
        $this->actingAs($this->dealerUser)->get(route('orders.group', $order->number))->assertOk();
        $this->actingAs($this->agentUser)->get('/ordini')->assertOk()->assertSee($order->number);
        $this->actingAs($otherAgentUser)->get('/ordini/'.$order->id)->assertForbidden();
        $this->actingAs($otherAgentUser)->get(route('orders.group', $order->number))->assertForbidden();
        $this->actingAs($otherAgentUser)->get('/ordini')->assertOk()->assertDontSee($order->number);
        $this->actingAs($otherAgentUser)->post(route('orders.reorder', $order->number))->assertForbidden();
    }

    public function test_cart_of_another_dealer_cannot_be_placed_by_swapping_the_dealer(): void
    {
        $otherAgentUser = User::factory()->create(['role' => 'agent']);
        Agent::query()->create(['user_id' => $otherAgentUser->id]);
        // Il carrello è della sessione di chi l'ha fatto: un altro agente non ha nulla da confermare.
        $this->actingAs($otherAgentUser)->post('/ordini/cassa', ['token' => 'x'] + $this->delivery())->assertRedirect(route('orders.shop'));
        $this->assertSame(0, Order::query()->count());
    }

    public function test_reorder_fills_the_cart_with_todays_prices(): void
    {
        $iliad = OtherOperator::query()->where('name', 'Iliad')->value('id');
        $this->order($this->dealerUser, ['plafond' => 400, 'sim_quantity' => 60, 'packages' => [$iliad => 50]]);
        $ref = Order::query()->orderBy('id')->value('number');

        $this->actingAs($this->dealerUser)->post(route('orders.reorder', $ref))->assertRedirect()->assertSessionHas('status');
        $cart = session('order_cart');
        $this->assertSame(400, $cart['plafond']);
        $this->assertSame(60, $cart['sim_quantity']);
        $this->assertSame([$iliad => 50], $cart['packages']);
        $this->actingAs($this->dealerUser)->get('/ordini/nuovo')->assertOk()->assertSee('value="60"', false);
    }

    public function test_back_office_badge_counts_only_orders_that_user_has_not_opened(): void
    {
        $laura = User::factory()->create(['role' => 'superadmin']);
        $stefania = User::factory()->create(['role' => 'admin']);
        $this->order($this->dealerUser, ['plafond' => 100]);
        $order = Order::query()->sole();
        $this->assertSame(1, Order::newForBackOfficeCount($laura));
        $this->actingAs($laura)->get('/manager/ordini')->assertOk()->assertSee('<span class="ef-count">1</span>', false)->assertSee('nuovo</span>', false)->assertSee('Da incassare: 1');

        // Aperto: sparisce per lei (due volte non dà errore), non per la collega; da incassare resta.
        $this->actingAs($laura)->get(route('orders.group', $order->groupRef()))->assertOk()->assertDontSee('<span class="ef-count">1</span>', false);
        $this->actingAs($laura)->get(route('orders.group', $order->groupRef()))->assertOk();
        $this->actingAs($laura)->get('/manager/ordini')->assertOk()->assertDontSee('<span class="ef-count">1</span>', false)->assertDontSee('nuovo</span>', false)->assertSee('Da incassare: 1');
        $this->assertSame(1, Order::newForBackOfficeCount($stefania));

        // Lavorato da una collega: non è più nuovo per nessuno.
        $this->actingAs($laura)->post(route('manager.orders.paid', $order))->assertRedirect();
        $this->assertSame(0, Order::newForBackOfficeCount($stefania));
        $this->actingAs($laura)->get('/manager/ordini')->assertOk()->assertDontSee('Da incassare:');
    }

    public function test_manager_filters_ships_cancels_and_marks_paid(): void
    {
        $this->order($this->dealerUser, ['plafond' => 100]);
        $order = Order::query()->sole();
        $manager = User::factory()->create(['role' => 'admin']);

        $this->actingAs($manager)->get('/manager/ordini')->assertOk()->assertSee($order->number);
        $this->actingAs($manager)->get('/manager/ordini?q=Rossi&pagamento=in_attesa')->assertOk()->assertSee($order->number);
        $this->actingAs($manager)->get('/manager/ordini?pagamento=pagato')->assertOk()->assertDontSee($order->number);

        $this->actingAs($manager)->post("/manager/ordini/{$order->id}/pagato")->assertRedirect();
        $this->assertTrue($order->fresh()->isPaid());
        $this->assertSame($manager->id, $order->fresh()->paid_marked_by);
        $this->actingAs($this->dealerUser)->post("/manager/ordini/{$order->id}/pagato")->assertForbidden();
        $this->actingAs($this->dealerUser)->post("/manager/ordini/{$order->id}/stato", ['status' => 'annullato', 'cancel_reason' => 'x'])->assertForbidden();

        $this->actingAs($manager)->post("/manager/ordini/{$order->id}/stato", ['status' => 'spedito', 'carrier' => 'BRT', 'tracking_number' => 'ABC123'])->assertRedirect();
        $this->assertSame('spedito', $order->fresh()->status);
        $this->actingAs($this->dealerUser)->get(route('orders.group', $order->number))->assertOk()->assertSee('BRT')->assertSee('ABC123');
        $this->actingAs($this->dealerUser)->get('/ordini?vista=in-viaggio')->assertOk()->assertSee($order->number);

        $this->actingAs($manager)->post("/manager/ordini/{$order->id}/stato", ['status' => 'annullato'])->assertSessionHasErrors('cancel_reason');
        $this->actingAs($manager)->post("/manager/ordini/{$order->id}/stato", ['status' => 'annullato', 'cancel_reason' => 'Doppione'])->assertRedirect();
        $this->assertTrue($order->fresh()->isCancelled());
        // Un ordine annullato non va in fatturazione.
        $this->assertSame(0, app(\App\Services\OrderInvoiceExport::class)->query(['from' => now()->startOfYear(), 'to' => now()->endOfYear()])->count());
    }

    public function test_card_payment_goes_through_stripe_and_is_verified_by_the_server(): void
    {
        config(['effepi.stripe.secret' => 'sk_test_x', 'effepi.stripe.webhook_secret' => 'whsec_x', 'effepi.payment_methods' => ['bonifico', 'carta']]);
        Http::fake([
            'api.stripe.com/v1/checkout/sessions' => Http::response(['id' => 'cs_1', 'url' => 'https://checkout.stripe.com/c/pay/cs_1']),
            'api.stripe.com/v1/checkout/sessions/cs_1' => Http::response(['id' => 'cs_1', 'payment_status' => 'paid', 'amount_total' => 9800, 'metadata' => ['cart_ref' => 'ORD-'.now()->year.'-00001']]),
        ]);

        $this->order($this->dealerUser, ['plafond' => 100], ['payment_method' => 'carta'])->assertRedirect('https://checkout.stripe.com/c/pay/cs_1');
        $order = Order::query()->sole();
        $this->assertSame('cs_1', $order->stripe_session_id);
        $this->assertFalse($order->isPaid());
        Http::assertSent(fn ($r) => str_contains($r->url(), 'checkout/sessions') && $r['line_items'][0]['price_data']['unit_amount'] === 9800);

        // Indirizzo di ritorno contraffatto con un'altra sessione: non paga niente.
        Http::fake(['api.stripe.com/v1/checkout/sessions/cs_falso' => Http::response(['id' => 'cs_falso', 'payment_status' => 'paid', 'amount_total' => 9800, 'metadata' => ['cart_ref' => $order->number]])]);
        $this->actingAs($this->dealerUser)->get(route('orders.group', $order->number).'?session_id=cs_falso')->assertOk();
        $this->assertFalse($order->fresh()->isPaid());

        $this->actingAs($this->dealerUser)->get(route('orders.group', $order->number).'?pagamento=ok&session_id=cs_1')->assertOk()->assertSee('Pagamento con carta ricevuto');
        $this->assertTrue($order->fresh()->isPaid());
    }

    public function test_stripe_webhook_needs_a_valid_signature(): void
    {
        config(['effepi.stripe.secret' => 'sk_test_x', 'effepi.stripe.webhook_secret' => 'whsec_x']);
        $order = Order::query()->create([
            'number' => 'ORD-2026-00042', 'cart_ref' => 'ORD-2026-00042', 'type' => 'optima', 'dealer_id' => $this->dealer->id, 'business_name' => 'Telefonia Rossi',
            'delivery_address' => 'Via Roma 1', 'customer_email' => 'rossi@example.com', 'order_date' => now(), 'total' => 96,
            'payment_method' => 'carta', 'stripe_session_id' => 'cs_9',
        ]);
        $payload = json_encode(['type' => 'checkout.session.completed', 'data' => ['object' => ['id' => 'cs_9', 'payment_status' => 'paid', 'amount_total' => 9600, 'metadata' => ['cart_ref' => 'ORD-2026-00042']]]]);

        $this->call('POST', '/stripe/webhook', [], [], [], ['HTTP_STRIPE_SIGNATURE' => 't='.time().',v1=sbagliata', 'CONTENT_TYPE' => 'application/json'], $payload)->assertStatus(400);
        $this->assertFalse($order->fresh()->isPaid());

        $t = time();
        $sig = hash_hmac('sha256', $t.'.'.$payload, 'whsec_x');
        $this->call('POST', '/stripe/webhook', [], [], [], ['HTTP_STRIPE_SIGNATURE' => "t={$t},v1={$sig}", 'CONTENT_TYPE' => 'application/json'], $payload)->assertOk();
        $this->assertTrue($order->fresh()->isPaid());
    }

    private function enableCard(): void
    {
        config(['effepi.stripe.secret' => 'sk_test_x', 'effepi.stripe.webhook_secret' => 'whsec_x', 'effepi.payment_methods' => ['bonifico', 'carta']]);
    }

    public function test_card_prices_are_different_only_for_plafond_and_other_operators(): void
    {
        $this->enableCard();
        Http::fake(['api.stripe.com/*' => Http::response(['id' => 'cs_1', 'url' => 'https://checkout.stripe.com/c/pay/cs_1'])]);
        $iliad = OtherOperator::query()->where('name', 'Iliad')->value('id');

        $this->order($this->dealerUser, ['plafond' => 300, 'sim_quantity' => 20, 'packages' => [$iliad => 50]], ['payment_method' => 'carta'])->assertRedirect('https://checkout.stripe.com/c/pay/cs_1');

        [$optima, $other] = Order::query()->with('items')->orderBy('id')->get()->all();
        $this->assertSame('294.00', $optima->items[0]->amount); // 300 € - 2%
        $this->assertSame('70.00', $optima->items[1]->amount); // SIM Optima invariate
        $this->assertSame('12.70', $other->items[0]->unit_price); // 12,50 + 0,20
        $this->assertSame('643.00', $other->total); // 50 × 12,70 + 8
        $this->assertSame('0.20', $other->items[0]->card_extra);
        $this->assertSame('100.00', $other->items[0]->agent_margin); // il margine dell'agente non cambia

        // Preferisce il bonifico: tornano i prezzi con bonifico.
        $this->actingAs($this->dealerUser)->post(route('orders.transfer', $optima->number))->assertRedirect();
        $this->assertSame(['364.00', '633.00'], Order::query()->orderBy('id')->pluck('total')->all());
        $this->assertSame(['bonifico'], Order::query()->distinct()->pluck('payment_method')->all());
        Http::assertSent(fn ($r) => str_ends_with($r->url(), 'checkout/sessions/cs_1/expire'));
    }

    public function test_checkout_shows_the_total_for_each_way_to_pay(): void
    {
        $this->enableCard();
        $this->actingAs($this->dealerUser)->post('/ordini/carrello', ['dealer_id' => $this->dealer->id, 'plafond' => 400]);
        $this->actingAs($this->dealerUser)->get('/ordini/cassa')->assertOk()->assertSee('Bonifico bancario · 376,00 €')->assertSee('Carta di credito · 384,00 €');
    }

    /** I campi della pagina "Prezzi degli ordini" con i valori di oggi, scritti all'italiana. */
    private function priceForm(array $changes = []): array
    {
        $form = [];
        foreach (array_keys(OrderPrices::FIELDS) as $key) {
            $form[str_replace('.', '__', $key)] = OrderPrices::plain(data_get(OrderPrices::current(), $key));
        }

        return $changes + $form;
    }

    public function test_only_admins_can_see_and_change_order_prices(): void
    {
        $this->get('/manager/prezzi-ordini')->assertRedirect();
        foreach (['dealer' => $this->dealerUser, 'agent' => $this->agentUser, 'capoarea' => User::factory()->create(['role' => 'capoarea'])] as $user) {
            $this->actingAs($user)->get('/manager/prezzi-ordini')->assertForbidden();
            $this->actingAs($user)->post('/manager/prezzi-ordini', $this->priceForm(['plafond__discount_low' => '9']))->assertForbidden();
        }
        $this->assertSame(config('effepi.pricing'), OrderPrices::current());
        foreach (['admin', 'superadmin'] as $role) {
            $this->actingAs(User::factory()->create(['role' => $role]))->get('/manager/prezzi-ordini')->assertOk()->assertSee('value="3,5"', false)->assertSee('value="0,2"', false);
        }
    }

    public function test_changed_prices_apply_to_new_orders_and_never_to_the_ones_already_sent(): void
    {
        $this->enableCard();
        Http::fake(['api.stripe.com/*' => Http::response(['id' => 'cs_1', 'url' => 'https://checkout.stripe.com/c/pay/cs_1'])]);
        $iliad = OtherOperator::query()->where('name', 'Iliad')->value('id');
        $admin = User::factory()->create(['role' => 'admin']);
        $this->order($this->dealerUser, ['plafond' => 100, 'packages' => [$iliad => 50]]);
        $old = Order::query()->orderBy('id')->get();

        $this->travel(5)->minutes();
        $this->actingAs($admin)->post('/manager/prezzi-ordini', $this->priceForm(['plafond__discount_low' => '40', 'sim_optima__price_low_qty' => 'x']))
            ->assertSessionHasErrors(['plafond__discount_low', 'sim_optima__price_low_qty']);
        $this->actingAs($admin)->post('/manager/prezzi-ordini', $this->priceForm())->assertSessionHas('status', 'Nessun prezzo cambiato.');
        $this->actingAs($admin)->post('/manager/prezzi-ordini', $this->priceForm([
            'plafond__discount_low' => '5', 'card__plafond_discount_low' => '2,5', 'card__sim_altri_extra' => '0,30', 'sim_optima__price_low_qty' => '3,80', 'sim_optima__shipping' => '7', 'sim_altri__shipping' => '9',
        ]))->assertSessionHasNoErrors();
        $this->assertCount(6, ActivityLog::query()->where('action', 'orders.prices_updated')->sole()->data['changed']);

        // Catalogo e ordini nuovi: prezzi nuovi.
        $this->travel(5)->minutes();
        $this->actingAs($this->dealerUser)->get('/ordini/nuovo')->assertOk()->assertSee('Sconto 5% fino a 300 €')->assertSee('sconto 2,5% fino a 300 €')->assertSee('3,80 € a SIM');
        $this->order($this->dealerUser, ['plafond' => 100, 'sim_quantity' => 20, 'packages' => [$iliad => 50]], ['payment_method' => 'carta']);
        [$optima, $other] = Order::query()->with('items')->whereNotIn('id', $old->modelKeys())->orderBy('id')->get()->all();
        $this->assertSame(['97.50', '76.00', '7.00'], [$optima->items[0]->amount, $optima->items[1]->amount, $optima->shipping_cost]);
        $this->assertSame('Sconto 2,5% (2,50 €)', $optima->items[0]->note);
        $this->assertSame(['12.80', '9.00'], [$other->items[0]->unit_price, $other->shipping_cost]);

        // Ordine di prima: totale fermo, e con carta valgono i prezzi con carta di allora (98 e 12,70 + trasporto 8).
        $this->assertSame(['96.00', '633.00'], Order::query()->whereKey($old->modelKeys())->orderBy('id')->pluck('total')->all());
        $this->actingAs($this->dealerUser)->get(route('orders.group', $old[0]->groupRef()))->assertSee('Preferisci la carta? Paga ora 741,00 €');
    }

    public function test_price_change_while_the_checkout_is_open_asks_to_confirm_again(): void
    {
        $this->actingAs($this->dealerUser)->post('/ordini/carrello', ['dealer_id' => $this->dealer->id, 'plafond' => 100]);
        $this->actingAs($this->dealerUser)->get('/ordini/cassa')->assertOk()->assertSee('name="quoted[bonifico]" value="96"', false);
        OrderPrices::save(['plafond.discount_low' => 3] + collect(OrderPrices::FIELDS)->map(fn ($f, $k) => data_get(OrderPrices::current(), $k))->all());

        $form = ['token' => session('order_cart.token')] + $this->delivery();
        $this->actingAs($this->dealerUser)->post('/ordini/cassa', $form + ['quoted' => ['bonifico' => '96']])->assertRedirect(route('orders.checkout'))->assertSessionHasErrors('order');
        $this->assertSame(0, Order::query()->count());
        $this->actingAs($this->dealerUser)->get('/ordini/cassa')->assertSee('97,00 €');
        $this->actingAs($this->dealerUser)->post('/ordini/cassa', $form + ['quoted' => ['bonifico' => '97']])->assertSessionHasNoErrors();
        $this->assertSame('97.00', Order::query()->sole()->total);
    }

    public function test_transfer_order_paid_by_card_changes_price_only_when_the_money_arrives(): void
    {
        $this->enableCard();
        $this->order($this->dealerUser, ['plafond' => 100]);
        $order = Order::query()->sole();
        $paid = ['id' => 'cs_2', 'payment_status' => 'paid', 'amount_total' => 9800, 'metadata' => ['cart_ref' => $order->number, 'order_ids' => (string) $order->id]];
        Http::fake([
            'api.stripe.com/v1/checkout/sessions/cs_2' => Http::response($paid),
            'api.stripe.com/v1/checkout/sessions' => Http::response(['id' => 'cs_2', 'url' => 'https://checkout.stripe.com/c/pay/cs_2']),
        ]);

        $this->actingAs($this->dealerUser)->get(route('orders.group', $order->number))->assertSee('Preferisci la carta? Paga ora 98,00 €');
        $this->actingAs($this->dealerUser)->post(route('orders.pay', $order->number))->assertRedirect('https://checkout.stripe.com/c/pay/cs_2');
        $this->assertSame('96.00', $order->fresh()->total);

        $this->actingAs($this->dealerUser)->get(route('orders.group', $order->number).'?session_id=cs_2')->assertSee('Pagamento con carta ricevuto');
        $order->refresh();
        $this->assertSame(['98.00', 'carta', 'pagato'], [$order->total, $order->payment_method, $order->payment_status]);
        $this->assertSame('Sconto 2% (2,00 €)', $order->items()->sole()->note);
    }

    public function test_dealer_sees_a_red_one_for_an_order_made_by_the_agent_until_he_opens_it(): void
    {
        $this->order($this->agentUser, ['sim_quantity' => 20, 'packages' => [OtherOperator::query()->value('id') => 50]]);
        $ref = Order::query()->min('cart_ref');
        $badge = 'aria-label="1 ordine nuovo"'; // due parti, un ordine solo

        $this->actingAs($this->dealerUser)->get(route('dealer.area'))->assertOk()->assertSee($badge, false)->assertSee('Un ordine nuovo per te');
        $this->actingAs($this->dealerUser)->get('/ordini')->assertOk()->assertSee('nuovo</span>', false)->assertSee('inserito da Anna Bianchi');
        // L'agente e il back office con «Accedi come» non tolgono l'avviso.
        $this->actingAs($this->agentUser)->get(route('orders.group', $ref))->assertOk()->assertDontSee($badge, false);
        $this->actingAs($this->dealerUser)->withSession(['impersonator_id' => 1])->get(route('orders.group', $ref))->assertOk()->assertSee($badge, false);
        $this->flushSession();
        $this->actingAs($this->dealerUser)->get(route('orders.group', $ref))->assertOk()->assertDontSee($badge, false);
        $this->actingAs($this->dealerUser)->get(route('dealer.area'))->assertDontSee($badge, false);

        // Quelli che fa lui non sono "nuovi".
        $this->order($this->dealerUser, ['plafond' => 100]);
        $this->assertSame(0, Order::newForDealerCount($this->dealerUser));
    }

    public function test_order_can_be_printed_with_fiscal_details_only_by_who_can_see_it(): void
    {
        $this->dealer->update(['vat_number' => '01234567890', 'sdi_code' => 'ABC1234']);
        $this->order($this->dealerUser, ['plafond' => 100, 'sim_quantity' => 20]);
        $ref = Order::query()->sole()->number;
        $admin = User::factory()->create(['role' => 'admin']);

        foreach ([$this->dealerUser, $this->agentUser, $admin] as $user) {
            $this->actingAs($user)->get(route('orders.print', $ref))->assertOk()->assertSee('01234567890')->assertSee('ABC1234')
                ->assertSee('N2.2')->assertSee('172,00 €')->assertSee('Stampa o salva in PDF');
        }
        $this->actingAs($admin)->get('/manager/ordini')->assertSee(route('orders.print', $ref), false);
        $stranger = User::factory()->create(['role' => 'dealer']);
        Dealer::query()->create(['user_id' => $stranger->id, 'business_name' => 'Altro', 'registry_completed_at' => now()]);
        $this->actingAs($stranger)->get(route('orders.print', $ref))->assertForbidden();
    }

    public function test_dealer_uploads_the_transfer_receipt_and_the_back_office_finds_it(): void
    {
        Storage::fake('local');
        $this->order($this->dealerUser, ['plafond' => 100]);
        $order = Order::query()->sole();
        $url = route('orders.proofs.store', $order->number);

        $this->actingAs($this->dealerUser)->post($url, ['proof' => UploadedFile::fake()->create('virus.php', 10, 'application/x-php')])->assertSessionHasErrors('proof');
        $this->actingAs($this->dealerUser)->post($url, ['proof' => UploadedFile::fake()->create('bonifico.pdf', 50, 'application/pdf')])->assertSessionHasNoErrors()->assertRedirect(route('orders.group', $order->number));
        $proof = OrderPaymentProof::query()->sole();
        Storage::disk('local')->assertExists($proof->path);
        $this->assertFalse($order->fresh()->isPaid()); // lo segna pagato il back office

        $admin = User::factory()->create(['role' => 'admin']);
        $this->actingAs($admin)->get('/manager/ordini?pagamento=contabile')->assertOk()->assertSee('Bonifici da controllare: 1')->assertSee('contabile caricata');
        $this->actingAs($admin)->get(route('orders.group', $order->number))->assertSee('bonifico.pdf');
        $this->actingAs($admin)->get(route('orders.proofs.show', $proof))->assertOk();

        $stranger = User::factory()->create(['role' => 'dealer']);
        Dealer::query()->create(['user_id' => $stranger->id, 'business_name' => 'Altro', 'registry_completed_at' => now()]);
        $this->actingAs($stranger)->get(route('orders.proofs.show', $proof))->assertForbidden();
        $this->actingAs($stranger)->post($url, ['proof' => UploadedFile::fake()->create('a.pdf', 5, 'application/pdf')])->assertNotFound();
        $this->actingAs($stranger)->post(route('orders.proofs.destroy', $proof))->assertForbidden();

        $this->actingAs($admin)->post("/manager/ordini/{$order->id}/pagato");
        $this->actingAs($admin)->get('/manager/ordini')->assertDontSee('Bonifici da controllare');
        // Ordine pagato: la contabile resta e non si tocca più.
        $this->actingAs($this->dealerUser)->post(route('orders.proofs.destroy', $proof))->assertForbidden();
        $this->actingAs($this->dealerUser)->get(route('orders.group', $order->number))->assertSee('bonifico.pdf');
    }
}
