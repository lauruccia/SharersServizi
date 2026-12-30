<?php

namespace Tests\Feature;

use App\Mail\CredentialsMail;
use App\Mail\RegistrySubmittedMail;
use App\Models\Agent;
use App\Models\Dealer;
use App\Models\Order;
use App\Models\OtherOperator;
use App\Models\ProductionRow;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class RegistryTest extends TestCase
{
    use RefreshDatabase;

    private User $agentUser;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        Storage::fake('local');
        $this->agentUser = User::factory()->create(['role' => 'agent', 'name' => 'Anna Bianchi']);
        Agent::query()->create(['user_id' => $this->agentUser->id]);
    }

    private function payload(array $extra = [], bool $documents = true): array
    {
        return array_merge([
            'business_name' => 'CAF Verdi Srl',
            'vat_number' => '01234567890',
            'sdi_code' => 'ABC1234',
            'iban' => 'IT60X0542811101000000123456',
            'pec' => 'cafverdi@pec.example.com',
            'legal_address' => 'Via Milano 3, Villa San Giovanni',
            'operating_address' => 'Corso Garibaldi 10, Villa San Giovanni',
            'email' => 'verdi@example.com',
            'legal_rep_mobile' => '3331112222',
            'expected_sim' => 40, 'expected_energy' => 10, 'expected_fiber' => 5,
            'billing_regime' => 'forfettario',
            'region' => 'Calabria', 'municipality' => 'Villa San Giovanni',
            'owner_name' => 'Carla Verdi', 'owner_birth_date' => '1980-05-17', 'employees_count' => 2, 'business_lines' => ['optima'],
            'privacy' => '1',
        ], $documents ? ['documents' => [
            'visura' => UploadedFile::fake()->create('visura.pdf', 200, 'application/pdf'),
            'documento' => UploadedFile::fake()->image('carta.jpg'),
            'foto_interna' => UploadedFile::fake()->image('interno.jpg'),
            'foto_esterna' => UploadedFile::fake()->image('esterno.png'),
        ]] : [], $extra);
    }

    public function test_agent_submits_a_new_dealer_and_manager_activates_it_with_credentials(): void
    {
        $this->actingAs($this->agentUser)->get('/agente/anagrafica')->assertOk();
        $this->actingAs($this->agentUser)->post('/agente/anagrafica', $this->payload())->assertRedirect('/agente')->assertSessionHasNoErrors();

        $dealer = Dealer::query()->with('documents')->sole();
        $this->assertSame($this->agentUser->agent->id, $dealer->agent_id);
        $this->assertSame('in_verifica', $dealer->registryState());
        $this->assertFalse($dealer->canOrder());
        $this->assertNull($dealer->user_id);
        $this->assertCount(4, $dealer->documents);
        foreach ($dealer->documents as $document) {
            Storage::disk('local')->assertExists($document->path);
        }
        Mail::assertSent(RegistrySubmittedMail::class, fn ($m) => $m->hasTo('affiliazioni@effepimaster.it') && ! str_contains($m->render(), 'IT60X0542811101000000123456'));

        $manager = User::factory()->create(['role' => 'admin']);
        $this->actingAs($manager)->get('/manager/anagrafiche')->assertOk()->assertSee('CAF Verdi Srl')->assertSee('IT60X0542811101000000123456');
        $this->actingAs($manager)->get('/manager/anagrafiche/documenti/'.$dealer->documents[0]->id)->assertOk();
        $this->actingAs($manager)->post("/manager/anagrafiche/{$dealer->id}/attiva")->assertRedirect()->assertSessionHasNoErrors();

        $dealer->refresh();
        $this->assertTrue($dealer->canOrder());
        $this->assertSame('dealer', $dealer->user->role);
        $this->assertTrue($dealer->user->must_change_password);
        Mail::assertSent(CredentialsMail::class, fn ($m) => $m->hasTo('verdi@example.com'));
    }

    public function test_agent_completes_the_registry_of_a_dealer_who_registered_from_the_home(): void
    {
        $dealerUser = User::factory()->create(['role' => 'dealer', 'email' => 'verdi@example.com']);
        $dealer = Dealer::query()->create(['user_id' => $dealerUser->id, 'agent_id' => $this->agentUser->agent->id, 'business_name' => 'CAF Verdi']);

        $this->actingAs($this->agentUser)->get('/agente/anagrafica/'.$dealer->id)->assertOk()->assertSee('CAF Verdi');
        $this->actingAs($this->agentUser)->post('/agente/anagrafica/'.$dealer->id, $this->payload())->assertRedirect('/agente')->assertSessionHasNoErrors();
        $this->assertSame(1, Dealer::query()->count());

        $manager = User::factory()->create(['role' => 'admin']);
        $this->actingAs($manager)->post("/manager/anagrafiche/{$dealer->id}/attiva")->assertRedirect();

        $this->assertTrue($dealer->fresh()->canOrder());
        $this->assertSame($dealerUser->id, $dealer->fresh()->user_id);
        Mail::assertNotSent(CredentialsMail::class); // aveva già il suo accesso
        $this->actingAs($dealerUser)->get('/ordini/nuovo')->assertOk()->assertSee('Cosa vuoi ordinare?');
    }

    public function test_registry_validation(): void
    {
        $this->actingAs($this->agentUser);
        $this->post('/agente/anagrafica', $this->payload(['vat_number' => '123']))->assertSessionHasErrors('vat_number');
        $this->post('/agente/anagrafica', $this->payload(['iban' => 'IT60 X054']))->assertSessionHasErrors('iban');
        $this->post('/agente/anagrafica', $this->payload(['billing_regime' => 'altro']))->assertSessionHasErrors('billing_regime');
        $this->post('/agente/anagrafica', $this->payload(['privacy' => null]))->assertSessionHasErrors('privacy');
        $this->post('/agente/anagrafica', $this->payload([], false))->assertSessionHasErrors('documents.visura');
        $this->post('/agente/anagrafica', $this->payload(['documents' => ['visura' => UploadedFile::fake()->create('virus.exe', 10)]]))->assertSessionHasErrors('documents.visura');
        $this->assertSame(0, Dealer::query()->count());
    }

    public function test_only_the_dealers_own_agent_can_fill_the_registry_and_only_managers_see_documents(): void
    {
        $other = User::factory()->create(['role' => 'agent']);
        Agent::query()->create(['user_id' => $other->id]);
        $this->actingAs($this->agentUser)->post('/agente/anagrafica', $this->payload());
        $dealer = Dealer::query()->with('documents')->sole();

        $this->actingAs($other)->get('/agente/anagrafica/'.$dealer->id)->assertForbidden();
        $this->actingAs($other)->post('/agente/anagrafica/'.$dealer->id, $this->payload())->assertForbidden();
        $this->actingAs($this->agentUser)->get('/manager/anagrafiche/documenti/'.$dealer->documents[0]->id)->assertForbidden();
        $this->actingAs($this->agentUser)->post("/manager/anagrafiche/{$dealer->id}/attiva")->assertForbidden();
        $this->actingAs(User::factory()->create(['role' => 'dealer']))->get('/agente/anagrafica')->assertForbidden();
    }

    public function test_resubmission_keeps_existing_documents(): void
    {
        $this->actingAs($this->agentUser)->post('/agente/anagrafica', $this->payload());
        $dealer = Dealer::query()->sole();

        $this->actingAs($this->agentUser)
            ->post('/agente/anagrafica/'.$dealer->id, $this->payload(['legal_rep_mobile' => '3339998888', 'documents' => ['visura' => UploadedFile::fake()->create('nuova-visura.pdf', 100, 'application/pdf')]], false))
            ->assertRedirect('/agente')->assertSessionHasNoErrors();

        $this->assertSame('3339998888', $dealer->fresh()->legal_rep_mobile);
        $this->assertSame(4, $dealer->documents()->count());
        $this->assertSame('nuova-visura.pdf', $dealer->documents()->where('type', 'visura')->sole()->original_name);
    }

    public function test_back_office_completes_the_registry_of_any_dealer_from_the_network_page(): void
    {
        $dealer = Dealer::query()->create(['business_name' => 'CAF Verdi']); // senza agente e senza accesso
        $manager = User::factory()->create(['role' => 'admin']);

        $this->actingAs($manager)->get('/manager/rete')->assertOk()
            ->assertSee('Completa dati')->assertSee(route('manager.network.registry', $dealer), false);
        $this->actingAs($manager)->get(route('manager.network.registry', $dealer))->assertOk()->assertSee('CAF Verdi');
        $this->actingAs($manager)->post(route('manager.network.registry.store', $dealer), $this->payload())
            ->assertRedirect(route('manager.network'))->assertSessionHasNoErrors();

        $dealer->refresh();
        $this->assertSame('in_verifica', $dealer->registryState());
        $this->assertSame($manager->id, $dealer->registry_submitted_by);
        $this->assertNull($dealer->agent_id);
        $this->assertCount(4, $dealer->documents);
        Mail::assertNotSent(RegistrySubmittedMail::class);

        // Da qui in poi il dealer si attiva come sempre da Anagrafiche; il back office può comunque correggerla.
        $this->actingAs($manager)->post("/manager/anagrafiche/{$dealer->id}/attiva")->assertRedirect()->assertSessionHasNoErrors();
        $this->assertTrue($dealer->fresh()->canOrder());
        $this->actingAs($manager)->get(route('manager.network.registry', $dealer))->assertOk();
        // L'agente invece non tocca più un'anagrafica attiva.
        $dealer->update(['agent_id' => $this->agentUser->agent->id]);
        $this->actingAs($this->agentUser)->get(route('registry.create', $dealer))->assertStatus(409);
    }

    public function test_back_office_edits_an_active_dealer_without_deactivating_it(): void
    {
        $manager = User::factory()->create(['role' => 'admin']);
        $dealerUser = User::factory()->create(['role' => 'dealer', 'email' => 'vecchia@example.com']);
        $dealer = Dealer::query()->create([
            'business_name' => 'CAF Verdi', 'user_id' => $dealerUser->id, 'agent_id' => $this->agentUser->agent->id,
            'registry_submitted_at' => now()->subDay(), 'registry_completed_at' => now()->subHour(),
        ]);
        $this->actingAs($manager)->post(route('manager.network.registry.store', $dealer), $this->payload(['expected_sim' => 99, 'billing_regime' => 'ritenuta_ridotta', 'privacy' => null]))
            ->assertRedirect(route('manager.network'))->assertSessionHasNoErrors();

        $dealer->refresh();
        $this->assertTrue($dealer->canOrder());
        $this->assertSame(99, (int) $dealer->expected_sim);
        $this->assertSame('ritenuta_ridotta', $dealer->billing_regime);
        $this->assertSame('verdi@example.com', $dealerUser->fresh()->email);
        Mail::assertNotSent(RegistrySubmittedMail::class);
    }

    public function test_back_office_creates_access_for_a_dealer_without_one_and_sends_credentials(): void
    {
        $manager = User::factory()->create(['role' => 'admin']);
        $dealer = Dealer::query()->create(['business_name' => 'CAF Verdi', 'email' => 'verdi@example.com']);

        $this->actingAs($manager)->post(route('manager.network.dealer-access', $dealer))->assertRedirect()->assertSessionHasNoErrors();
        $dealer->refresh();
        $this->assertNotNull($dealer->user_id);
        $this->assertTrue($dealer->user->must_change_password);
        Mail::assertSent(CredentialsMail::class, fn ($m) => $m->hasTo('verdi@example.com'));

        // Una seconda volta non crea un altro accesso.
        $this->actingAs($manager)->post(route('manager.network.dealer-access', $dealer))->assertStatus(409);
        // Chi non è back office non può.
        $this->actingAs($this->agentUser)->post(route('manager.network.dealer-access', $dealer))->assertForbidden();
    }

    public function test_network_registry_pages_are_for_back_office_only(): void
    {
        $dealer = Dealer::query()->create(['business_name' => 'CAF Verdi', 'agent_id' => $this->agentUser->agent->id]);

        $this->actingAs($this->agentUser)->get(route('manager.network.registry', $dealer))->assertForbidden();
        $this->actingAs($this->agentUser)->post(route('manager.network.registry.store', $dealer), $this->payload())->assertForbidden();
        $this->actingAs(User::factory()->create(['role' => 'capoarea']))->get(route('manager.network.registry', $dealer))->assertForbidden();
    }

    public function test_back_office_returns_the_registry_to_the_agent_with_a_note_and_agent_resubmits(): void
    {
        $this->actingAs($this->agentUser)->post('/agente/anagrafica', $this->payload())->assertSessionHasNoErrors();
        $dealer = Dealer::query()->sole();
        $manager = User::factory()->create(['role' => 'admin']);

        // Senza nota non si rimanda.
        $this->actingAs($manager)->post("/manager/anagrafiche/{$dealer->id}/rimanda", ['note' => ''])->assertSessionHasErrors('note');
        $this->assertSame('in_verifica', $dealer->fresh()->registryState());

        $this->actingAs($manager)->post("/manager/anagrafiche/{$dealer->id}/rimanda", ['note' => 'La visura è di due anni fa: caricane una recente.'])
            ->assertRedirect()->assertSessionHasNoErrors();
        $dealer->refresh();
        $this->assertSame('da_completare', $dealer->registryState());
        $this->assertTrue($dealer->registryReturned());
        $this->assertFalse($dealer->canOrder());
        $this->assertSame($manager->id, $dealer->registry_returned_by);

        // Non è più tra quelle da verificare, ma tra le rimandate; non si può attivare.
        $this->actingAs($manager)->get('/manager/anagrafiche')->assertOk()->assertSee("Rimandate all'agente (1)", false)->assertSee('La visura è di due anni fa');
        $this->actingAs($manager)->post("/manager/anagrafiche/{$dealer->id}/attiva")->assertStatus(409);

        // L'agente vede la nota nella sua area e nel modulo.
        $this->actingAs($this->agentUser)->get('/agente')->assertOk()->assertSee("rimandato l'anagrafica di CAF Verdi Srl", false)->assertSee('da correggere')->assertSee('La visura è di due anni fa');
        $this->actingAs($this->agentUser)->get('/agente/anagrafica/'.$dealer->id)->assertOk()->assertSee('La visura è di due anni fa');

        // Nuovo invio: torna in verifica e la nota sparisce.
        $this->actingAs($this->agentUser)->post('/agente/anagrafica/'.$dealer->id, $this->payload([], false))->assertSessionHasNoErrors();
        $dealer->refresh();
        $this->assertSame('in_verifica', $dealer->registryState());
        $this->assertFalse($dealer->registryReturned());
        $this->assertNull($dealer->registry_return_note);
        $this->actingAs($manager)->get('/manager/anagrafiche')->assertSee('Da verificare (1)')->assertDontSee("Rimandate all'agente", false);
    }

    public function test_only_back_office_can_return_and_only_submitted_registries(): void
    {
        $this->actingAs($this->agentUser)->post('/agente/anagrafica', $this->payload())->assertSessionHasNoErrors();
        $dealer = Dealer::query()->sole();

        $this->actingAs($this->agentUser)->post("/manager/anagrafiche/{$dealer->id}/rimanda", ['note' => 'x'])->assertForbidden();

        $manager = User::factory()->create(['role' => 'admin']);
        $this->actingAs($manager)->post("/manager/anagrafiche/{$dealer->id}/attiva")->assertRedirect();
        $this->actingAs($manager)->post("/manager/anagrafiche/{$dealer->id}/rimanda", ['note' => 'troppo tardi'])->assertStatus(409);
    }

    public function test_dealer_sees_that_a_correction_was_requested(): void
    {
        $u = User::factory()->create(['role' => 'dealer']);
        Dealer::query()->create([
            'user_id' => $u->id, 'business_name' => 'Bar Sport', 'agent_id' => $this->agentUser->agent->id,
            'registry_returned_at' => now(), 'registry_return_note' => 'Manca la foto esterna.',
        ]);

        $this->actingAs($u)->get('/dealer')->assertOk()->assertSee('Il back office ha chiesto una correzione')->assertSee('Anna Bianchi')->assertDontSee('Manca la foto esterna.');
    }

    /** Percorso completo segnalato dal cliente il 30/12/2026: Optima resta a chi ha inserito il dealer, Sharers passa a un altro agente. */
    public function test_optima_resta_all_agente_quando_sharers_passa_a_un_altro(): void
    {
        $stefania = $this->agentUser->agent;
        $robertoUser = User::factory()->create(['role' => 'agent', 'name' => 'Roberto Agente']);
        $roberto = Agent::query()->create(['user_id' => $robertoUser->id]);
        $admin = User::factory()->create(['role' => 'admin']);

        $this->actingAs($this->agentUser)->post('/agente/anagrafica', $this->payload())->assertSessionHasNoErrors();
        $dealer = Dealer::query()->sole();
        $this->actingAs($admin)->post("/manager/anagrafiche/{$dealer->id}/attiva")->assertSessionHasNoErrors();
        ProductionRow::query()->create(['dealer_id' => $dealer->id, 'contract_id' => 'C1', 'external_dealer_id' => 'X', 'service_raw' => 'X', 'service_type' => 'sim', 'outcome' => 'active',
            'is_consumer' => true, 'sims_sold' => 4, 'sims_portability' => 0, 'signed_at' => now()->toDateString(), 'signed_month' => now()->startOfMonth()->toDateString()]);

        $this->post(route('manager.directory.dealer.update', $dealer), ['business_name' => $dealer->business_name, 'email' => $dealer->email,
            'agent_id' => $stefania->id, 'products_agent' => (string) $roberto->id])->assertSessionHasNoErrors();
        // Il back office poi corregge l'anagrafica: gli agenti non cambiano.
        $this->post(route('manager.network.registry.store', $dealer), $this->payload(['operating_address' => 'Via Nuova 1'], false))->assertSessionHasNoErrors();

        $dealer = Dealer::query()->sole();
        $this->assertSame('Via Nuova 1', $dealer->operating_address);
        $this->assertSame([$stefania->id, $roberto->id], [$dealer->agent_id, $dealer->productsAgentId()]);

        // Contratti Optima: solo a Stefania.
        $this->assertSame([$dealer->id], Dealer::query()->visibleTo($this->agentUser)->pluck('id')->all());
        $this->assertSame([], Dealer::query()->visibleTo($robertoUser)->pluck('id')->all());
        $this->actingAs($this->agentUser)->get(route('production.dealer', $dealer))->assertOk();
        $this->actingAs($robertoUser->fresh())->get(route('production.dealer', $dealer))->assertNotFound();
        $this->get('/agente')->assertOk()->assertSee('CAF Verdi Srl')->assertSee('solo per Sharers e altri operatori');

        // Un carrello con entrambe le linee: l'ordine Optima a Stefania, le SIM degli altri operatori a Roberto.
        $dealer->user->update(['must_change_password' => false]);
        $iliad = OtherOperator::query()->where('name', 'Iliad')->value('id');
        $this->actingAs($dealer->user->fresh())->post('/ordini/carrello', ['dealer_id' => $dealer->id, 'sim_quantity' => 20, 'packages' => [$iliad => 50]])->assertSessionHasNoErrors();
        $this->get('/ordini/cassa')->assertOk();
        $this->post('/ordini/cassa', ['token' => session('order_cart.token'), 'delivery_address' => 'Via Roma 1', 'delivery_zip' => '89100', 'delivery_city' => 'Reggio Calabria',
            'delivery_province' => 'RC', 'delivery_phone' => '0965 123456', 'payment_method' => 'bonifico'])->assertSessionHasNoErrors();
        $this->assertSame(['optima' => $stefania->id, 'altri_operatori' => $roberto->id], Order::query()->orderBy('id')->pluck('agent_id', 'type')->all());
        $this->assertSame(['optima'], Order::query()->visibleTo($this->agentUser)->pluck('type')->all());
        $this->assertSame(['altri_operatori'], Order::query()->visibleTo($robertoUser)->pluck('type')->all());
    }
}
