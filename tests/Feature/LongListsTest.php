<?php

namespace Tests\Feature;

use App\Models\Agent;
use App\Models\Dealer;
use App\Models\Order;
use App\Models\RegistrationRequest;
use App\Models\Ticket;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Elenchi che possono crescere: ricerca, filtri e pagine (30/12/2026). */
class LongListsTest extends TestCase
{
    use RefreshDatabase;

    private User $manager;

    private User $agentUser;

    private Agent $agent;

    private User $dealerUser;

    private Dealer $dealer;

    protected function setUp(): void
    {
        parent::setUp();
        $this->manager = User::factory()->create(['role' => 'admin']);
        $this->agentUser = User::factory()->create(['role' => 'agent']);
        $this->agent = Agent::query()->create(['user_id' => $this->agentUser->id]);
        $this->dealerUser = User::factory()->create(['role' => 'dealer']);
        $this->dealer = Dealer::query()->create(['user_id' => $this->dealerUser->id, 'agent_id' => $this->agent->id, 'business_name' => 'Negozio Uno', 'registry_completed_at' => now()]);
    }

    private function ticket(string $subject, string $status = Ticket::OPEN, string $category = 'ordini', ?User $user = null): Ticket
    {
        $user ??= $this->dealerUser;

        return Ticket::query()->create([
            'user_id' => $user->id, 'dealer_id' => $this->dealer->id, 'agent_id' => $this->agent->id,
            'category' => $category, 'subject' => $subject, 'status' => $status, 'last_message_at' => now(),
        ]);
    }

    public function test_back_office_tickets_are_paged_and_searchable_by_status_and_text(): void
    {
        for ($i = 1; $i <= 35; $i++) {
            $this->ticket("Richiesta numero {$i}", $i <= 5 ? Ticket::OPEN : Ticket::CLOSED);
        }
        $this->ticket('Fattura sbagliata di novembre', Ticket::ANSWERED, 'compensi');

        $this->actingAs($this->manager)->get('/manager/segnalazioni')->assertOk()
            ->assertSee('36 risultati')->assertSee('Richiesta numero 1<', false)->assertSee('page=2', false);
        $this->actingAs($this->manager)->get('/manager/segnalazioni?stato=open')->assertOk()->assertSee('5 risultati');
        $this->actingAs($this->manager)->get('/manager/segnalazioni?q=fattura')->assertOk()
            ->assertSee('1 risultato')->assertSee('Fattura sbagliata')->assertDontSee('Richiesta numero 1<', false);
        $this->actingAs($this->manager)->get('/manager/segnalazioni?q=Negozio+Uno&stato=answered')->assertOk()->assertSee('Fattura sbagliata');
    }

    public function test_user_tickets_filter_by_status_and_page_but_only_their_own(): void
    {
        for ($i = 1; $i <= 22; $i++) {
            $this->ticket("Mia richiesta {$i}", Ticket::CLOSED);
        }
        $this->ticket('Ancora aperta', Ticket::OPEN);
        $other = User::factory()->create(['role' => 'dealer']);
        Dealer::query()->create(['user_id' => $other->id, 'business_name' => 'Altro negozio']);
        Ticket::query()->create(['user_id' => $other->id, 'category' => 'ordini', 'subject' => 'Segnalazione di un altro', 'status' => Ticket::OPEN, 'last_message_at' => now()]);

        $this->actingAs($this->dealerUser)->get('/segnalazioni')->assertOk()->assertSee('page=2', false)->assertDontSee('Segnalazione di un altro');
        $this->actingAs($this->dealerUser)->get('/segnalazioni?stato=open')->assertOk()->assertSee('Ancora aperta')->assertDontSee('Mia richiesta 3<', false);
        $this->actingAs($this->dealerUser)->get('/segnalazioni?q=altro')->assertOk()->assertDontSee('Segnalazione di un altro');
    }

    public function test_orders_page_counts_carts_and_searches_by_number(): void
    {
        for ($i = 1; $i <= 25; $i++) {
            $n = sprintf('ORD-2026-%05d', $i);
            Order::query()->create([
                'number' => $n, 'cart_ref' => $n, 'type' => 'optima', 'dealer_id' => $this->dealer->id, 'user_id' => $this->dealerUser->id,
                'business_name' => 'Negozio Uno', 'delivery_address' => 'Via Roma 1', 'customer_email' => 'uno@example.com', 'order_date' => now(), 'total' => 10, 'payment_method' => 'bonifico',
            ]);
        }
        // Un secondo ordine nello stesso carrello: resta un solo ordine nell'elenco.
        Order::query()->create([
            'number' => 'ORD-2026-00026', 'cart_ref' => 'ORD-2026-00025', 'type' => 'sim', 'dealer_id' => $this->dealer->id, 'user_id' => $this->dealerUser->id,
            'business_name' => 'Negozio Uno', 'delivery_address' => 'Via Roma 1', 'customer_email' => 'uno@example.com', 'order_date' => now(), 'total' => 5, 'payment_method' => 'bonifico',
        ]);

        $this->actingAs($this->dealerUser)->get('/ordini')->assertOk()
            ->assertSee('25 risultati')->assertSee('ORD-2026-00025')->assertDontSee('ORD-2026-00001<', false)->assertSee('page=2', false);
        $this->actingAs($this->dealerUser)->get('/ordini?page=2')->assertOk()->assertSee('ORD-2026-00001');
        $this->actingAs($this->dealerUser)->get('/ordini?q=00007')->assertOk()->assertSee('1 risultato')->assertSee('ORD-2026-00007');
    }

    public function test_registration_requests_search_filter_by_region_and_page(): void
    {
        for ($i = 1; $i <= 32; $i++) {
            RegistrationRequest::query()->create([
                'profile' => 'agent', 'name' => "Candidato {$i}", 'phone' => '333', 'email' => "c{$i}@example.com",
                'region' => $i === 7 ? 'Puglia' : 'Calabria', 'meeting_at' => now()->addDays($i), 'privacy_accepted_at' => now(),
            ]);
        }

        $this->actingAs($this->manager)->get('/manager')->assertOk()->assertSee('32 risultati')->assertSee('page=2', false);
        $this->actingAs($this->manager)->get('/manager?regione=Puglia')->assertOk()->assertSee('1 risultato')->assertSee('Candidato 7');
        $this->actingAs($this->manager)->get('/manager?q=c12%40example')->assertOk()->assertSee('Candidato 12')->assertDontSee('Candidato 13');
    }

    public function test_active_dealers_in_registries_are_all_reachable_and_searchable(): void
    {
        for ($i = 1; $i <= 60; $i++) {
            Dealer::query()->create(['business_name' => "Bottega {$i}", 'vat_number' => sprintf('IT%011d', $i), 'registry_completed_at' => now()->subMinutes($i)]);
        }

        $this->actingAs($this->manager)->get('/manager/anagrafiche')->assertOk()->assertSee('Dealer attivi (61)')->assertSee('Pagina 1 di 3');
        $this->actingAs($this->manager)->get('/manager/anagrafiche?page=3')->assertOk()->assertSee('Bottega 60');
        $this->actingAs($this->manager)->get('/manager/anagrafiche?q=00000000042')->assertOk()->assertSee('Bottega 42')->assertDontSee('Bottega 41');
    }

    public function test_agent_home_offers_a_quick_filter_only_for_long_portfolios(): void
    {
        $this->actingAs($this->agentUser)->get('/agente')->assertOk()->assertDontSee('data-quick-filter', false);

        for ($i = 1; $i <= 12; $i++) {
            Dealer::query()->create(['agent_id' => $this->agent->id, 'business_name' => "Negozio extra {$i}", 'registry_completed_at' => now()]);
        }
        $this->actingAs($this->agentUser)->get('/agente')->assertOk()->assertSee('data-quick-filter="#qf-portafoglio"', false);
    }
}
