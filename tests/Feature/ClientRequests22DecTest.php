<?php

namespace Tests\Feature;

use App\Mail\ContractRequestMail;
use App\Mail\OrderPaidMail;
use App\Models\ActivityLog;
use App\Models\Agent;
use App\Models\ContractRequest;
use App\Models\DataImport;
use App\Models\Dealer;
use App\Models\FidelityCard;
use App\Models\FidelityMovement;
use App\Models\Order;
use App\Models\ProductionRow;
use App\Models\SharersPurchase;
use App\Models\Ticket;
use App\Models\User;
use App\Services\AgentEarnings;
use App\Services\BillingInvite;
use App\Services\DataFileImporter;
use App\Services\ReversalReport;
use App\Services\StripeCheckout;
use App\Support\CustomerCall;
use App\Support\Iban;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** Richieste del cliente implementate il 22/12/2026. */
class ClientRequests22DecTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private Agent $optimaAgent;

    private Agent $productsAgent;

    private Dealer $dealer;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-12-22 10:00:00');
        Storage::fake('local');
        $this->admin = $this->user('admin', 'Roberto');
        $this->optimaAgent = Agent::query()->create(['user_id' => $this->user('agent', 'Agente Optima')->id, 'phone' => '333 1112223']);
        $this->productsAgent = Agent::query()->create(['user_id' => $this->user('agent', 'Agente Prodotti')->id, 'phone' => '333 4445556']);
        $this->dealer = $this->dealer('Negozio Uno', 'Lazio', $this->optimaAgent);
    }

    private function user(string $role, string $name): User
    {
        return User::query()->create(['name' => $name, 'email' => str_replace(' ', '.', mb_strtolower($name)).'@example.com', 'username' => str_replace(' ', '.', mb_strtolower($name)), 'password' => 'password123', 'role' => $role]);
    }

    private function dealer(string $name, ?string $region, ?Agent $agent): Dealer
    {
        return Dealer::query()->create(['user_id' => $this->user('dealer', $name)->id, 'business_name' => $name, 'region' => $region, 'agent_id' => $agent?->id, 'registry_completed_at' => now()]);
    }

    private function order(array $data = []): Order
    {
        $order = Order::query()->create($data + [
            'type' => 'altri_operatori', 'dealer_id' => $this->dealer->id, 'agent_id' => $this->optimaAgent->id, 'business_name' => $this->dealer->business_name,
            'delivery_address' => 'Via Roma 1', 'customer_email' => 'n@example.com', 'order_date' => now()->toDateString(),
            'shipping_cost' => 8, 'total' => 108, 'payment_method' => 'bonifico',
        ]);
        $order->update(['number' => 'ORD-2026-'.$order->id]);
        $order->items()->create(['description' => 'SIM Iliad (pacchetto da 50 pezzi)', 'quantity' => 10, 'unit_price' => 10, 'amount' => 100]);

        return $order->refresh();
    }

    private function csv(string $content): UploadedFile
    {
        return UploadedFile::fake()->createWithContent('dati.csv', $content);
    }

    // --- Area dealer -------------------------------------------------------

    public function test_il_dealer_vede_telefono_dell_agente_e_comparatore_prima_degli_ordini(): void
    {
        $this->actingAs($this->dealer->user)->get(route('dealer.area'))->assertOk()
            ->assertSee('333 1112223')->assertDontSee('333 4445556')
            ->assertSeeInOrder(['Comparatore bollette', 'Ordina adesso'])
            ->assertSee(route('contracts.create'));
        $this->get(route('tools.comparatore'))->assertOk();

        $this->dealer->update(['products_agent_mode' => 'other', 'products_agent_id' => $this->productsAgent->id]);
        $this->actingAs($this->dealer->user->fresh())->get(route('dealer.area'))->assertSee('333 1112223')->assertSee('333 4445556');
    }

    // --- Ordine pagato -----------------------------------------------------

    public function test_ordine_segnato_pagato_avvisa_la_gestione_ordini_una_volta(): void
    {
        Mail::fake();
        $order = $this->order();
        $this->actingAs($this->admin)->post(route('manager.orders.paid', $order))->assertRedirect();
        $this->actingAs($this->admin)->post(route('manager.orders.paid', $order))->assertRedirect();
        Mail::assertSent(OrderPaidMail::class, 1);
        Mail::assertSent(OrderPaidMail::class, fn ($m) => $m->hasTo(config('effepi.mail.orders')) && str_contains($m->render(), 'Negozio Uno'));

        $this->get(route('manager.dashboard'))->assertOk()->assertSee('Da preparare e spedire')->assertSee('pagamento=pagato', false);
        $this->assertSame(1, Order::query()->toShip()->count());
        $order->update(['status' => 'spedito']);
        $this->assertSame(0, Order::query()->toShip()->count());
    }

    public function test_pagamento_con_carta_avvisa_una_volta_anche_se_stripe_lo_conferma_due_volte(): void
    {
        Mail::fake();
        $order = $this->order();
        $order->update(['stripe_session_id' => 'cs_1']);
        $session = ['id' => 'cs_1', 'payment_status' => 'paid', 'client_reference_id' => $order->groupRef(), 'amount_total' => 10800];
        $this->assertSame(1, app(StripeCheckout::class)->settle($session));
        $this->assertSame(0, app(StripeCheckout::class)->settle($session));
        Mail::assertSent(OrderPaidMail::class, 1);
        $this->assertSame('carta', $order->fresh()->payment_method);
    }

    // --- Agente diverso ----------------------------------------------------

    public function test_agente_diverso_per_optima_e_altri_prodotti(): void
    {
        $this->actingAs($this->admin)->post(route('manager.network.assign', $this->dealer), ['agent_id' => $this->optimaAgent->id, 'products_agent' => $this->productsAgent->id])->assertRedirect();
        $dealer = $this->dealer->fresh();
        $this->assertSame($this->optimaAgent->id, $dealer->agentForOrder('optima')->id);
        $this->assertSame($this->productsAgent->id, $dealer->agentForOrder('altri_operatori')->id);

        // Ognuno vede le sue parti: l'agente prodotti non vede l'ordine Optima.
        $optima = $this->order(['type' => 'optima']);
        $other = $this->order(['agent_id' => $this->productsAgent->id]);
        $this->assertTrue($optima->visibleTo($this->optimaAgent->user));
        $this->assertFalse($optima->visibleTo($this->productsAgent->user));
        $this->assertTrue($other->visibleTo($this->productsAgent->user));

        $this->actingAs($this->productsAgent->user)->get(route('agent.area'))->assertOk()->assertSee('Negozio Uno');
        $this->assertSame([$dealer->id], Dealer::query()->followedBy($this->productsAgent)->pluck('id')->all());

        $this->actingAs($this->admin)->post(route('manager.network.assign', $dealer), ['agent_id' => $this->optimaAgent->id, 'products_agent' => 'none'])->assertRedirect();
        $this->assertNull($dealer->fresh()->agentForOrder('altri_operatori'));
        $this->get(route('manager.network', 'dealer'))->assertOk();
    }

    public function test_cambiare_solo_l_agente_optima_non_tocca_quello_degli_altri_prodotti(): void
    {
        $this->dealer->update(['products_agent_mode' => 'other', 'products_agent_id' => $this->productsAgent->id]);
        $this->actingAs($this->admin)->post(route('manager.network.assign', $this->dealer), ['agent_id' => ''])->assertRedirect();
        $this->assertSame($this->productsAgent->id, $this->dealer->fresh()->productsAgentId());
    }

    public function test_affidare_sharers_a_un_altro_agente_lascia_optima_al_suo(): void
    {
        $this->actingAs($this->admin);
        $optima = $this->optimaAgent->user->name;
        $products = $this->productsAgent->user->name;
        $summary = 'Optima: '.$optima.' · Sharers e altri operatori: '.$products;

        // Dalla finestra degli agenti e dalla scheda del dealer: cambia solo il secondo agente.
        $this->post(route('manager.network.assign', $this->dealer), ['agent_id' => $this->optimaAgent->id, 'products_agent' => (string) $this->productsAgent->id])
            ->assertSessionHas('status', fn ($s) => str_contains($s, $summary));
        $this->assertSame([$this->optimaAgent->id, $this->productsAgent->id], [$this->dealer->fresh()->agent_id, $this->dealer->fresh()->productsAgentId()]);

        $this->dealer->fresh()->update(['products_agent_mode' => 'same', 'products_agent_id' => null]);
        $this->post(route('manager.directory.dealer.update', $this->dealer), ['business_name' => $this->dealer->business_name, 'agent_id' => $this->optimaAgent->id, 'products_agent' => (string) $this->productsAgent->id])
            ->assertSessionHas('status', fn ($s) => str_contains($s, $summary));
        $this->assertSame([$this->optimaAgent->id, $this->productsAgent->id], [$this->dealer->fresh()->agent_id, $this->dealer->fresh()->productsAgentId()]);

        // Il registro conserva l'agente di prima e quello di dopo.
        $log = ActivityLog::query()->where('action', 'dealer.updated')->latest('id')->first();
        $this->assertSame([null, $this->productsAgent->id], [$log->data['before']['products_agent_id'], $log->data['after']['products_agent_id']]);

        $this->get(route('manager.network', 'dealer'))->assertOk()->assertSee('Sharers e altri operatori: '.$products)->assertSee('data-optima-agent="'.$this->dealer->business_name.'"', false);
    }

    // --- Segnalazioni ------------------------------------------------------

    public function test_tipi_di_segnalazione_optima_e_fidelity(): void
    {
        config(['effepi.hidden_services' => []]);
        Mail::fake();
        foreach (['optima' => 'Pratica ferma', 'fidelity' => 'Punti mancanti'] as $category => $subject) {
            $this->actingAs($this->dealer->user)->post(route('tickets.store'), ['category' => $category, 'subject' => $subject, 'message' => 'Mi aiutate?', 'body' => 'Mi aiutate?'])->assertSessionHasNoErrors();
        }
        $this->assertSame(['fidelity', 'optima'], Ticket::query()->orderBy('category')->pluck('category')->all());
        $this->actingAs($this->admin)->get(route('manager.tickets'))->assertOk()->assertSee('Fidelity');
    }

    // --- Documenti per contratti -------------------------------------------

    private function contract(array $data = []): array
    {
        return $data + [
            'kind' => 'consumer', 'customer_name' => 'Mario Bianchi', 'phone' => '3331234567', 'email' => 'mario@example.com', 'services' => ['luce'], 'type_luce' => 'Switch',
            'payment' => 'iban', 'iban' => 'IT60 X054 2811 1010 0000 0123 456', 'identity_document' => 'carta_identita',
            'call_day' => '2026-12-28', 'call_time' => '10:00', 'informed' => '1', 'authorized' => '1',
            'documents' => ['identita' => [UploadedFile::fake()->image('ci.jpg')], 'fattura_luce' => [UploadedFile::fake()->create('luce.pdf', 50, 'application/pdf')]],
        ];
    }

    public function test_il_dealer_invia_una_pratica_e_il_back_office_la_lavora(): void
    {
        Mail::fake();
        $this->actingAs($this->dealer->user)->get(route('contracts.create'))->assertOk();
        $this->post(route('contracts.store'), $this->contract())->assertSessionHasNoErrors()->assertRedirect();
        $contract = ContractRequest::query()->sole();
        $this->assertSame('IT60X0542811101000000123456', $contract->iban);
        $this->assertNotSame($contract->iban, DB::table('contract_requests')->value('iban')); // cifrato nel database
        $this->assertSame(['fattura_luce', 'identita'], $contract->files->pluck('type')->sort()->values()->all());
        Mail::assertSent(ContractRequestMail::class, function ($m) {
            $html = $m->render();

            return $m->hasTo(config('effepi.mail.backoffice')) && ! str_contains($html, 'IT60') && ! str_contains($html, 'Bianchi');
        });

        $file = $contract->files->first();
        $this->get(route('contracts.show', $contract))->assertOk()->assertSee('Mario Bianchi');
        $this->get(route('contracts.index'))->assertOk()->assertSee('Mario Bianchi');
        $this->get(route('contracts.file', $file))->assertOk();
        $other = $this->dealer('Negozio Due', null, null);
        $this->actingAs($other->user)->get(route('contracts.show', $contract))->assertForbidden();
        $this->get(route('contracts.file', $file))->assertForbidden();
        $this->actingAs($this->optimaAgent->user)->get(route('contracts.file', $file))->assertForbidden();

        $this->actingAs($this->admin)->get(route('manager.contracts'))->assertOk()->assertSee('Mario Bianchi');
        $this->get(route('manager.contracts.show', $contract))->assertOk();
        $this->get(route('contracts.file', $file))->assertOk();
        $this->post(route('manager.contracts.purge', $contract))->assertStatus(409);
        $this->post(route('manager.contracts.update', $contract), ['status' => 'da_integrare'])->assertSessionHasErrors('staff_note');
        $this->post(route('manager.contracts.update', $contract), ['status' => 'da_integrare', 'staff_note' => 'Manca il retro'])->assertSessionHasNoErrors();
        Mail::assertSent(ContractRequestMail::class, fn ($m) => $m->hasTo($this->dealer->user->email));

        $this->actingAs($this->dealer->user)->post(route('contracts.files', $contract), ['type' => 'identita', 'files' => [UploadedFile::fake()->image('retro.jpg')]])->assertSessionHasNoErrors();
        $this->assertSame('ricevuta', $contract->fresh()->status);

        $this->actingAs($this->admin)->post(route('manager.contracts.update', $contract), ['status' => 'completata']);
        $this->post(route('manager.contracts.purge', $contract))->assertRedirect();
        $this->assertNull($contract->fresh()->iban);
        $this->assertSame([], Storage::disk('local')->allFiles('contract-requests'));
        $this->get(route('manager.contracts.show', $contract))->assertOk();
    }

    public function test_la_pratica_controlla_documenti_iban_e_orario_e_non_perde_i_file(): void
    {
        Mail::fake();
        $this->actingAs($this->dealer->user);
        $draft = (string) \Illuminate\Support\Str::uuid();
        $this->post(route('contracts.store'), $this->contract(['draft' => $draft, 'iban' => 'IT60X0542811101000000123457']))->assertSessionHasErrors('iban');
        // Secondo invio senza ricaricare i file.
        $this->post(route('contracts.store'), $this->contract(['draft' => $draft, 'documents' => [], 'call_day' => '2026-12-23']))->assertSessionHasErrors('call_day')->assertSessionDoesntHaveErrors('documents.identita');
        $this->post(route('contracts.store'), $this->contract(['draft' => $draft, 'documents' => []]))->assertSessionHasNoErrors();
        $this->assertSame(2, ContractRequest::query()->sole()->files()->count());

        $this->post(route('contracts.store'), $this->contract(['identity_document' => 'patente', 'services' => ['luce', 'sim'], 'type_sim' => ContractRequest::SIM_TYPES[0]]))
            ->assertSessionHasErrors(['documents.tessera_sanitaria', 'documents.sim_optima', 'documents.sim_vecchia']);
        $this->post(route('contracts.store'), $this->contract(['kind' => 'business', 'payment' => 'bollettino']))
            ->assertSessionHasErrors(['sdi_code', 'payment', 'documents.visura']);
        $this->post(route('contracts.store'), ['services' => 'x', 'iban' => ['a'], 'documents' => 'x'])->assertSessionHasErrors('customer_name');
    }

    public function test_chiamata_al_cliente_dopo_48_ore_lavorative(): void
    {
        // Martedì 22 alle 10: 23, 24, poi Natale e Santo Stefano (sabato).
        $this->assertSame('2026-12-24 10:00', CustomerCall::earliest(Carbon::parse('2026-12-22 10:00'))->format('Y-m-d H:i'));
        $this->assertSame('2026-12-29 09:15', CustomerCall::earliest(Carbon::parse('2026-12-23 18:30'))->format('Y-m-d H:i'));
        $this->assertFalse(CustomerCall::isWorkingDay(Carbon::parse('2027-03-29'))); // Pasquetta
        $this->assertTrue(Iban::valid('IT60X0542811101000000123456'));
        $this->assertFalse(Iban::valid('IT60X0542811101000000123457'));
    }

    // --- Storni ------------------------------------------------------------

    public function test_pagina_storni_con_filtri_ed_export(): void
    {
        $import = DB::table('master_invoice_imports')->insertGetId(['month' => '2026-10-01', 'filename' => 'ottobre.xlsx']);
        foreach ([['Disdetta Cliente', -1500], ['Switch Prevalente', -500], [null, 2000]] as [$note, $cents]) {
            DB::table('master_invoice_rows')->insert(['master_invoice_import_id' => $import, 'month' => '2026-09-01', 'signed_at' => '2026-09-15', 'dealer_id' => $this->dealer->id, 'dealer_name' => 'NEGOZIO UNO',
                'customer_name' => '=1+1', 'contract_type' => 'GAS', 'service_type' => 'gas', 'amount_cents' => $cents, 'note' => $note]);
        }
        $this->actingAs($this->admin)->get(route('manager.reversals'))->assertOk()->assertSee('-20,00')->assertSee('Disdetta Cliente');
        $this->assertSame(-500, (new ReversalReport)->rows('effepi', ['motivo' => 'Switch Prevalente'])->sum('cents'));
        $this->assertCount(0, (new ReversalReport)->rows('dealer'));
        // Contratti di settembre stornati nell'invito di ottobre: contano in ottobre.
        $this->assertCount(2, (new ReversalReport)->rows('effepi', ['mese' => '2026-10']));
        $this->assertCount(0, (new ReversalReport)->rows('effepi', ['mese' => '2026-09']));
        $csv = $this->get(route('manager.reversals', ['formato' => 'csv']));
        $csv->assertOk();
        $this->assertStringNotContainsString(';=1+1', str_replace('"', '', $csv->streamedContent()));
        $this->get(route('manager.reversals', ['formato' => 'xlsx']))->assertOk();
        $this->actingAs($this->optimaAgent->user)->get(route('manager.reversals'))->assertForbidden();
    }

    // --- Panoramica --------------------------------------------------------

    public function test_panoramica_filtrata_per_prodotto_regione_e_agente(): void
    {
        $due = $this->dealer('Negozio Due', 'Campania', $this->productsAgent);
        $tre = $this->dealer('Negozio Tre', null, null);
        foreach ([[$this->dealer, 'sim'], [$due, 'fibra'], [$tre, 'luce']] as [$d, $service]) {
            ProductionRow::query()->create(['contract_id' => 'C'.$d->id, 'external_dealer_id' => 'X'.$d->id, 'service_raw' => $service, 'signed_at' => '2026-12-05', 'signed_month' => '2026-12-01', 'dealer_id' => $d->id, 'dealer_name' => $d->business_name,
                'service_type' => $service, 'outcome' => 'active', 'is_consumer' => true, 'sims_sold' => $service === 'sim' ? 1 : 0, 'sims_portability' => 0]);
        }
        $names = fn (array $q) => $this->actingAs($this->admin)->get(route('manager.dashboard', $q))->assertOk()->viewData('topDealers')->map(fn ($l) => $l['dealer']->business_name)->sort()->values()->all();
        $this->assertSame(['Negozio Due', 'Negozio Tre', 'Negozio Uno'], $names([]));
        $this->assertSame(['Negozio Due'], $names(['prodotto' => 'fibra']));
        $this->assertSame(['Negozio Uno'], $names(['regione' => 'Lazio']));
        $this->assertSame(['Negozio Tre'], $names(['regione' => 'nessuna']));
        $this->assertSame(['Negozio Due'], $names(['agente' => $this->productsAgent->id]));
        $this->assertSame(['Negozio Tre'], $names(['agente' => '0']));
        $this->assertSame([], $names(['regione' => 'Lazio', 'prodotto' => 'fibra']));
        // Valori inventati: nessun filtro, nessun errore.
        $this->assertCount(3, $names(['regione' => 'Atlantide', 'prodotto' => 'x', 'agente' => 'x']));
        // Cambiando periodo i filtri restano.
        $this->get(route('manager.dashboard', ['regione' => 'Lazio']))->assertSee('name="regione" value="Lazio"', false);
    }

    // --- Sharers -----------------------------------------------------------

    public function test_import_sharers_uno_per_cento_all_agente_dei_prodotti(): void
    {
        $this->dealer->update(['products_agent_mode' => 'other', 'products_agent_id' => $this->productsAgent->id]);
        $csv = "Negozio;Data;Ordine;Totale;Trasporto\nNegozio Uno;05/12/2026;A1;1.230,00;10,00\nNegozio Uno;06/12/2026;A2;610,00;0\nBottega Ignota;07/12/2026;A3;122,00;0\n";
        $go = function () use ($csv) {
            $this->actingAs($this->admin)->post(route('manager.data.upload', 'sharers'), ['file' => $this->csv($csv)])->assertRedirect(route('manager.data.mapping', 'sharers'));
            $this->get(route('manager.data.mapping', 'sharers'))->assertOk()->assertSee('Trasporto');

            return $this->post(route('manager.data.import', 'sharers'), ['map' => ['dealer' => 0, 'date' => 1, 'reference' => 2, 'amount' => 3, 'shipping' => 4], 'vat' => 'inclusa']);
        };
        $go()->assertSessionHasNoErrors()->assertRedirect(route('manager.data', 'sharers'));
        $go()->assertSessionHasErrors('map'); // stesso file: niente doppioni
        $this->assertSame([100000, 50000, 10000], SharersPurchase::query()->orderBy('id')->pluck('taxable_cents')->all());
        $this->assertSame('2026-12-05', $this->dealer->fresh()->sharers_since->toDateString());

        $month = Carbon::parse('2026-12-01');
        $this->assertSame(1500, app(AgentEarnings::class)->month($this->productsAgent, $month)['sharers']); // 1% di 1.500 €
        $this->assertSame(0, app(AgentEarnings::class)->month($this->optimaAgent, $month)['sharers']);

        $this->get(route('manager.data', 'sharers'))->assertOk()->assertSee('Bottega Ignota');
        $this->get(route('manager.dashboard', ['scheda' => 'sharers']))->assertOk()->assertSee('1.600,00')->assertSee('15,00')->assertSee('da abbinare');
        $this->actingAs($this->productsAgent->user)->get(route('agent.area'))->assertOk()->assertSee('Acquisti Sharers');

        // Il nome sconosciuto si abbina una volta e l'agente prende la sua quota.
        $this->actingAs($this->admin)->post(route('manager.data.match', 'sharers'), ['dealer_name' => 'Bottega Ignota', 'dealer_id' => $this->dealer->id])->assertSessionHasNoErrors();
        $this->assertSame(1600, app(AgentEarnings::class)->month($this->productsAgent, $month)['sharers']);

        // Se il dealer cambia agente, gli acquisti passati restano di chi lo seguiva.
        $this->dealer->fresh()->update(['products_agent_mode' => 'same', 'products_agent_id' => null]);
        $this->assertSame(1600, app(AgentEarnings::class)->month($this->productsAgent, $month)['sharers']);

        $this->post(route('manager.data.destroy', DataImport::query()->sole()))->assertRedirect();
        $this->assertSame(0, SharersPurchase::query()->count());
    }

    public function test_acquisto_sharers_a_mano_e_rivenditore(): void
    {
        $this->actingAs($this->admin)->post(route('manager.data.purchase'), ['dealer_id' => $this->dealer->id, 'purchased_at' => '2026-12-10', 'amount' => '1.234,50', 'reference' => 'F1'])->assertSessionHasNoErrors();
        $this->post(route('manager.data.purchase'), ['dealer_id' => $this->dealer->id, 'purchased_at' => '2026-12-10', 'amount' => '1', 'reference' => 'F1'])->assertSessionHasErrors('reference');
        $purchase = SharersPurchase::query()->sole();
        $this->assertSame([123450, $this->optimaAgent->id], [$purchase->taxable_cents, $purchase->agent_id]);
        $this->get(route('manager.data', 'sharers'))->assertOk()->assertSee('1.234,50');
        $this->post(route('manager.data.reseller'), ['dealer_id' => $this->dealer->id])->assertRedirect();
        $this->assertNull($this->dealer->fresh()->sharers_since);
        $this->post(route('manager.data.purchase.destroy', $purchase))->assertRedirect();
        $this->assertSame(0, SharersPurchase::query()->count());
        $this->actingAs($this->optimaAgent->user)->get(route('manager.data', 'sharers'))->assertForbidden();
    }

    // --- Fidelity ----------------------------------------------------------

    /** In sospeso dal 23/12/2026: con la configurazione di partenza non compare da nessuna parte e i dati restano. */
    public function test_fidelity_card_in_sospeso(): void
    {
        Mail::fake();
        FidelityCard::query()->create(['dealer_id' => $this->dealer->id, 'dealer_name' => 'Negozio Uno', 'number' => '1001', 'type' => 'fisica', 'active' => true]);
        $this->actingAs($this->admin)->get(route('manager.dashboard', ['scheda' => 'fidelity']))->assertOk()->assertSee('Target totale del Master')->assertDontSee('Fidelity')->assertSee('Dati Sharers');
        $this->get(route('manager.data', 'sharers'))->assertOk()->assertDontSee('Fidelity');
        $this->get(route('manager.tickets'))->assertOk()->assertDontSee('Fidelity');
        $this->get(route('manager.data', 'fidelity'))->assertNotFound();
        $this->get(route('manager.data.mapping', 'fidelity-carte'))->assertNotFound();
        $this->post(route('manager.data.upload', 'fidelity-movimenti'))->assertNotFound();
        $this->post(route('manager.data.card'), ['dealer_id' => $this->dealer->id, 'number' => '1002', 'type' => 'fisica'])->assertNotFound();
        $this->post(route('manager.data.movement'))->assertNotFound();

        $this->actingAs($this->dealer->user)->get(route('tickets.create'))->assertOk()->assertDontSee('Fidelity');
        $this->post(route('tickets.store'), ['category' => 'fidelity', 'subject' => 'Punti', 'body' => 'Mi aiutate?'])->assertSessionHasErrors('category');
        $this->assertSame(1, FidelityCard::query()->count());
    }

    public function test_fidelity_card_da_file_e_a_mano(): void
    {
        config(['effepi.hidden_services' => []]);
        $importer = app(DataFileImporter::class);
        $path = fn (string $csv) => tap(tempnam(sys_get_temp_dir(), 'fid').'.csv', fn ($p) => file_put_contents($p, $csv));
        $cards = $path("Negozio;Carta;Cliente;Tipo;Attivazione;Stato\nNegozio Uno;1001;Anna Verdi;Fisica;01/12/2026;attiva\nNegozio Uno;1002;Luca Neri;Digitale;15/11/2026;disattivata\nAltro Shop;1003;Ada Blu;app;;si\n");
        $map = ['dealer' => 0, 'number' => 1, 'customer' => 2, 'type' => 3, 'date' => 4, 'status' => 5];
        $res = $importer->import('fidelity-carte', $cards, 'carte.csv', $map, false, $this->admin);
        $this->assertSame([3, 0, 1], [$res['rows'], $res['updated'], $res['unmatched']]);
        $this->assertSame([true, false, true], FidelityCard::query()->orderBy('number')->pluck('active')->all());

        $moves = $path("Carta;Data;Punti\n1001;02/12/2026;300\n1001;10/12/2026;-50\n1002;20/11/2026;100\n9999;01/12/2026;5\n");
        $res = $importer->import('fidelity-movimenti', $moves, 'punti.csv', ['number' => 0, 'date' => 1, 'points' => 2], false, $this->admin);
        $this->assertSame([3, 1], [$res['rows'], $res['unknown_cards']]);

        $view = $this->actingAs($this->admin)->get(route('manager.dashboard', ['scheda' => 'fidelity', 'mese' => '2026-12']))->assertOk()->assertSee('Anna Verdi')->assertSee('Altro Shop');
        $t = $view->viewData('fidelity');
        $this->assertSame([3, 1, 2, 2, 400, 50, 350, 300, 50, 1], [$t['cards'], $t['physical'], $t['digital'], $t['active'], $t['issued'], $t['redeemed'], $t['balance'], $t['month_issued'], $t['month_redeemed'], $t['new']]);
        $this->get(route('manager.dashboard', ['scheda' => 'fidelity', 'q' => 'neri']))->assertSee('Luca Neri')->assertDontSee('Anna Verdi');
        $this->get(route('manager.data', 'fidelity'))->assertOk()->assertSee('Altro Shop');

        $this->post(route('manager.data.card'), ['dealer_id' => $this->dealer->id, 'number' => '2001', 'type' => 'fisica', 'customer_name' => 'Pia'])->assertSessionHasNoErrors();
        $this->post(route('manager.data.movement'), ['card_number' => '2001', 'moved_at' => '2026-12-20', 'direction' => 'redeemed', 'points' => 20])->assertSessionHasNoErrors();
        $this->assertSame(20, (int) FidelityMovement::query()->latest('id')->first()->redeemed);
        $this->post(route('manager.data.movement'), ['card_number' => 'zzz', 'moved_at' => '2026-12-20', 'direction' => 'issued', 'points' => 20])->assertSessionHasErrors('card_number');
    }
}
