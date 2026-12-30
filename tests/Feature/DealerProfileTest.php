<?php

namespace Tests\Feature;

use App\Models\ActivityLog;
use App\Models\Agent;
use App\Models\Area;
use App\Models\BusinessLine;
use App\Models\Dealer;
use App\Models\Order;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Tests\TestCase;

/** Scheda anagrafica ampliata, linee di business, filtri di Rete ed esportazione delle anagrafiche (richieste del 30/12/2026). */
class DealerProfileTest extends TestCase
{
    use RefreshDatabase;

    private User $manager;

    private Agent $anna;

    private Agent $bruno;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        Storage::fake('local');
        $this->manager = User::factory()->create(['role' => 'admin']);
        $this->anna = $this->agent('Anna Bianchi');
        $this->bruno = $this->agent('Bruno Neri');
    }

    private function agent(string $name): Agent
    {
        return Agent::query()->create(['user_id' => User::factory()->create(['role' => 'agent', 'name' => $name])->id]);
    }

    private function dealer(string $name, array $extra = []): Dealer
    {
        return Dealer::query()->create(['business_name' => $name] + $extra)->fresh();
    }

    private function registry(array $extra = []): array
    {
        return array_merge([
            'business_name' => 'CAF Verdi Srl', 'vat_number' => '01234567890', 'sdi_code' => 'ABC1234', 'iban' => 'IT60X0542811101000000123456',
            'pec' => 'cafverdi@pec.example.com', 'legal_address' => 'Via Milano 3', 'operating_address' => 'Corso Garibaldi 10',
            'email' => 'verdi@example.com', 'legal_rep_mobile' => '3331112222', 'expected_sim' => 40, 'expected_energy' => 10, 'expected_fiber' => 5,
            'billing_regime' => 'forfettario', 'privacy' => '1', 'region' => 'Calabria', 'municipality' => 'Villa San Giovanni',
            'owner_name' => 'Carla Verdi', 'owner_birth_date' => '1980-05-17', 'employees_count' => 3,
            'competitors' => "Vodafone\nEnel, vodafone", 'competitor_energy' => 12, 'competitor_sim' => 30, 'competitor_fiber' => 4,
            'business_lines_present' => '1', 'business_lines' => ['optima', 'operators'],
            'documents' => collect(['visura', 'documento', 'foto_interna', 'foto_esterna'])
                ->mapWithKeys(fn ($t) => [$t => UploadedFile::fake()->create($t.'.pdf', 50, 'application/pdf')])->all(),
        ], $extra);
    }

    /** @return list<string> negozi elencati nella pagina Rete */
    private function names(array $query): array
    {
        return $this->actingAs($this->manager)->get('/manager/rete/dealer?'.http_build_query($query))->assertOk()
            ->viewData('items')->pluck('business_name')->all();
    }

    private function export(array $query): array
    {
        $response = $this->actingAs($this->manager)->get('/manager/rete/dealer/esporta?'.http_build_query($query))->assertOk();
        $path = tempnam(sys_get_temp_dir(), 'exp').'.xlsx';
        file_put_contents($path, $response->streamedContent());
        $rows = IOFactory::load($path)->getActiveSheet()->toArray(null, false, false);
        unlink($path);
        $header = array_shift($rows);

        return array_map(fn ($r) => array_combine($header, $r), $rows);
    }

    public function test_agent_registry_saves_the_new_fields_and_back_office_sees_them(): void
    {
        $this->actingAs($this->anna->user)->get('/agente/anagrafica')->assertOk()->assertSee('Nome e cognome del titolare')->assertSee('Linee di business attivate');
        $this->post('/agente/anagrafica', $this->registry())->assertSessionHasNoErrors()->assertRedirect('/agente');

        $dealer = Dealer::query()->sole();
        $this->assertSame('Carla Verdi', $dealer->owner_name);
        $this->assertSame('1980-05-17', $dealer->owner_birth_date->toDateString());
        $this->assertSame(3, $dealer->employees_count);
        $this->assertSame(['Vodafone', 'Enel'], $dealer->competitors);
        $this->assertSame([12, 30, 4], [$dealer->competitor_energy, $dealer->competitor_sim, $dealer->competitor_fiber]);
        $this->assertSame(['optima', 'operators'], array_keys($dealer->businessLines()));
        $this->assertSame(['Calabria', 'Villa San Giovanni'], [$dealer->region, $dealer->municipality]);

        $this->actingAs($this->manager)->get('/manager/anagrafiche')->assertOk()->assertSee('Carla Verdi')->assertSee('17/05/1980')->assertSee('Vodafone, Enel');
        $this->actingAs($this->anna->user)->get('/agente/anagrafica/'.$dealer->id)->assertOk()->assertSee('1980-05-17')->assertSee("Vodafone\nEnel", false);
    }

    public function test_new_registries_need_the_owner_and_a_line_but_not_the_competitors(): void
    {
        $this->actingAs($this->anna->user);
        $missing = $this->registry(['owner_name' => '', 'owner_birth_date' => '', 'employees_count' => '', 'region' => '', 'municipality' => '']);
        unset($missing['business_lines']);
        $this->post('/agente/anagrafica', $missing)->assertSessionHasErrors(['owner_name', 'owner_birth_date', 'employees_count', 'business_lines', 'region', 'municipality']);
        $this->post('/agente/anagrafica', $this->registry(['owner_birth_date' => now()->addDay()->toDateString()]))->assertSessionHasErrors('owner_birth_date');
        $this->post('/agente/anagrafica', $this->registry(['business_lines' => ['altro']]))->assertSessionHasErrors('business_lines.0');
        $this->assertSame(0, Dealer::query()->count());

        $this->post('/agente/anagrafica', $this->registry(['competitors' => '', 'competitor_energy' => '', 'competitor_sim' => '', 'competitor_fiber' => '']))->assertSessionHasNoErrors();
        $this->assertNull(Dealer::query()->sole()->competitors);
    }

    public function test_back_office_can_correct_an_active_dealer_without_the_new_fields(): void
    {
        $dealer = $this->dealer('Attivo Srl', ['registry_completed_at' => now(), 'region' => 'Lazio']);
        $data = array_diff_key($this->registry(), array_flip(['owner_name', 'owner_birth_date', 'employees_count', 'business_lines', 'business_lines_present', 'region', 'municipality']));
        $this->actingAs($this->manager)->post("/manager/rete/dealer/{$dealer->id}/anagrafica", $data)->assertSessionHasNoErrors();
        $this->assertSame('Lazio', $dealer->fresh()->region);
    }

    public function test_manage_window_updates_profile_and_lines_and_a_reduced_form_keeps_them(): void
    {
        $dealer = $this->dealer('Rossi', ['line_optima' => true, 'owner_name' => 'Mario Rossi']);
        $url = route('manager.directory.dealer.update', $dealer);
        $this->actingAs($this->manager)->post($url, ['business_name' => 'Rossi'])->assertSessionHasNoErrors();
        $this->assertTrue($dealer->refresh()->line_optima);
        $this->assertSame('Mario Rossi', $dealer->owner_name);

        $this->post($url, ['business_name' => 'Rossi', 'owner_name' => 'Luca Rossi', 'competitors' => 'Tim', 'business_lines_present' => '1', 'business_lines' => ['sharers']])->assertSessionHasNoErrors();
        $this->assertSame(['sharers'], array_keys($dealer->refresh()->businessLines()));
        $this->assertSame(['Luca Rossi', ['Tim']], [$dealer->owner_name, $dealer->competitors]);

        // Nessuna spunta: tutte le linee tolte.
        $this->post($url, ['business_name' => 'Rossi', 'business_lines_present' => '1'])->assertSessionHasNoErrors();
        $this->assertSame([], $dealer->refresh()->businessLines());
    }

    public function test_network_filters_by_line_agent_and_territory(): void
    {
        $area = Area::query()->create(['name' => 'Sud']);
        $this->dealer('Uno', ['line_optima' => true, 'agent_id' => $this->anna->id, 'region' => 'Lazio']);
        // Optima con Anna, altri prodotti con Bruno.
        $this->dealer('Due', ['line_optima' => true, 'line_sharers' => true, 'agent_id' => $this->anna->id, 'products_agent_mode' => 'other', 'products_agent_id' => $this->bruno->id, 'region' => 'lazio ']);
        $this->dealer('Tre', ['line_operators' => true, 'area_id' => $area->id]);

        $this->assertSame(['Due', 'Tre', 'Uno'], $this->names([]));
        $this->assertSame(['Due', 'Uno'], $this->names(['linea' => 'optima']));
        $this->assertSame(['Due'], $this->names(['linea' => 'sharers']));
        $this->assertSame(['Tre'], $this->names(['linea' => 'operators']));
        $this->assertSame(['Due', 'Tre', 'Uno'], $this->names(['linea' => 'sim']));
        $this->assertSame(['Tre'], $this->names(['linea' => 'sim', 'agente' => 'nessuno']));
        $this->assertSame([], $this->names(['linea' => 'sim', 'agente' => $this->bruno->id])); // Bruno segue Due solo per Sharers
        $this->assertSame(['Due'], $this->names(['agente' => $this->bruno->id]));
        $this->assertSame([], $this->names(['agente' => $this->bruno->id, 'linea' => 'optima']));
        $this->assertSame([], $this->names(['agente' => $this->anna->id, 'linea' => 'sharers']));
        $this->assertSame(['Tre'], $this->names(['agente' => 'nessuno']));
        $this->assertSame(['Due', 'Uno'], $this->names(['regione' => 'Lazio']));
        $this->assertSame(['Tre'], $this->names(['regione' => 'nessuno']));
        $this->assertSame(['Tre'], $this->names(['area' => $area->id]));
        $this->assertSame(['Uno'], $this->names(['q' => 'un', 'linea' => 'optima']));
        $this->assertSame(['Due', 'Tre', 'Uno'], $this->names(['linea' => 'boh', 'agente' => ['x']]));

        $this->assertSame(['' => 2, 'optima' => 2, 'sharers' => 1, 'operators' => 0, 'sim' => 2],
            $this->get('/manager/rete/dealer?regione=Lazio')->viewData('lineCounts'));
    }

    public function test_export_follows_the_filters_and_is_logged(): void
    {
        $this->dealer('Zeta', ['line_optima' => true, 'agent_id' => $this->anna->id, 'region' => 'Lazio', 'vat_number' => '01234567890',
            'owner_name' => 'Carla Verdi', 'owner_birth_date' => '1980-05-17', 'employees_count' => 0, 'competitors' => ['Tim', 'Enel'], 'competitor_sim' => 7]);
        $this->dealer('Alfa', ['line_optima' => true, 'agent_id' => $this->bruno->id, 'region' => 'Lazio']);
        $this->dealer('Beta', ['line_sharers' => true]);

        $rows = $this->export(['linea' => 'optima']);
        $this->assertSame(['Zeta', 'Alfa'], array_column($rows, 'Ragione sociale')); // per agente: Anna, poi Bruno
        $this->assertSame(['01234567890', 'Carla Verdi', '17/05/1980', 0, 'Tim, Enel', 7, 'Anna Bianchi', 'Sì', 'No'], [
            $rows[0]['Partita IVA'], $rows[0]['Titolare'], $rows[0]['Data di nascita titolare'], $rows[0]['Dipendenti'], $rows[0]['Competitor'],
            $rows[0]['Attivazioni mensili competitor: SIM'], $rows[0]['Agente Optima'], $rows[0]['Linea Optima'], $rows[0]['Linea Sharers'],
        ]);
        $this->assertCount(3, $this->export([]));
        $this->assertSame(['Alfa'], array_column($this->export(['agente' => $this->bruno->id, 'regione' => 'Lazio']), 'Ragione sociale'));
        $this->assertSame(3, ActivityLog::query()->where('action', 'dealer.exported')->count());

        $csv = $this->get('/manager/rete/dealer/esporta?formato=csv&linea=sharers')->assertOk()->streamedContent();
        $this->assertStringContainsString('Beta', $csv);
        $this->assertStringNotContainsString('Alfa', $csv);

        $this->get('/manager/rete/dealer/esporta?linea=operators')->assertRedirect()->assertSessionHasErrors('export');
        $this->actingAs($this->anna->user)->get('/manager/rete/dealer/esporta')->assertForbidden();
    }

    public function test_lines_turn_on_by_themselves_from_orders_and_sharers(): void
    {
        $dealer = $this->dealer('Rossi');
        $order = ['dealer_id' => $dealer->id, 'business_name' => 'Rossi', 'delivery_address' => 'Via Roma 1', 'customer_email' => 'r@example.com',
            'order_date' => now()->toDateString(), 'total' => 10, 'payment_method' => 'bonifico'];
        Order::query()->create($order + ['type' => 'generico']);
        $this->assertSame([], $dealer->refresh()->businessLines());
        Order::query()->create($order + ['type' => 'altri_operatori']);
        $this->assertSame(['operators'], array_keys($dealer->refresh()->businessLines()));

        $dealer->update(['sharers_since' => '2026-12-01']);
        $this->assertTrue($dealer->refresh()->line_sharers);
        $dealer->update(['sharers_since' => null]);
        $this->assertFalse($dealer->refresh()->line_sharers);
        $dealer->update(['has_sharers_store' => true]);
        $this->assertTrue($dealer->refresh()->line_sharers);
    }

    public function test_back_office_adds_lines_ticks_them_and_filters_dealers_and_agents(): void
    {
        $uno = $this->dealer('Uno', ['line_optima' => true, 'agent_id' => $this->anna->id, 'products_agent_mode' => 'other', 'products_agent_id' => $this->bruno->id]);
        $this->dealer('Due', ['line_optima' => true, 'line_operators' => true, 'agent_id' => $this->anna->id]);
        $this->actingAs($this->manager)->post('/manager/rete/linee', ['line_name' => 'Rapicom'])->assertSessionHasNoErrors();
        $this->post('/manager/rete/linee', ['line_name' => ' rapicom '])->assertSessionHasErrors('line_name');
        $this->post('/manager/rete/linee', ['line_name' => 'OPTIMA'])->assertSessionHasErrors('line_name');
        $rapicom = BusinessLine::query()->sole();

        // Una linea dell'elenco e una scritta a mano, nella stessa finestra.
        $url = route('manager.directory.dealer.update', $uno);
        $base = ['business_name' => 'Uno', 'agent_id' => $this->anna->id, 'products_agent' => (string) $this->bruno->id, 'business_lines_present' => '1'];
        $this->post($url, $base + ['business_lines' => ['optima', $rapicom->key()], 'new_business_line' => 'Energia Plus'])->assertSessionHasNoErrors();
        $energia = BusinessLine::query()->where('name', 'Energia Plus')->sole();
        $this->assertSame(['Optima', 'Energia Plus', 'Rapicom'], array_values($uno->fresh()->businessLines()));

        $this->assertSame(['Uno'], $this->names(['linea' => $rapicom->key()]));
        $this->assertSame(['Uno'], $this->names(['linea' => $rapicom->key(), 'agente' => $this->bruno->id]));
        $this->assertSame([], $this->names(['linea' => $rapicom->key(), 'agente' => $this->anna->id]));
        $this->assertSame('Energia Plus, Rapicom', $this->export(['linea' => $rapicom->key()])[0]['Altre linee']);

        // Agenti: chi segue almeno un dealer su quella linea.
        $agents = fn (string $line) => $this->get('/manager/rete/agenti?linea='.$line)->assertOk()->viewData('items')->pluck('user.name')->values()->all();
        $this->assertSame(['Anna Bianchi', 'Bruno Neri'], $agents(''));
        $this->assertSame(['Anna Bianchi'], $agents('optima'));
        $this->assertSame(['Bruno Neri'], $agents($rapicom->key()));
        $this->assertSame(['Anna Bianchi'], $agents('sim'));
        $this->assertSame([], $agents('sharers'));
        $this->assertSame(2, $this->get('/manager/rete/agenti')->viewData('agentLines')[$this->anna->id]['sim']); // Due conta una volta sola

        // Scheda ridotta: le linee restano. Senza spunte: si tolgono.
        $this->post($url, ['business_name' => 'Uno'])->assertSessionHasNoErrors();
        $this->assertCount(3, $uno->fresh()->businessLines());
        $this->post($url, $base)->assertSessionHasNoErrors();
        $this->assertSame([], $uno->fresh()->businessLines());

        $uno->customLines()->attach($energia);
        $this->post('/manager/rete/linee/'.$energia->id, ['line_name' => 'Energia'])->assertSessionHasNoErrors();
        $this->assertSame(['Energia'], array_values($uno->fresh()->businessLines()));
        $this->post('/manager/rete/linee/'.$energia->id.'/elimina')->assertRedirect();
        $this->assertSame([], $uno->fresh()->businessLines());
        $this->assertSame(2, Dealer::query()->count());
    }

    public function test_agents_tick_added_lines_but_only_the_back_office_creates_them(): void
    {
        $line = BusinessLine::query()->create(['name' => 'Rapicom']);
        $this->actingAs($this->anna->user)->get('/agente/anagrafica')->assertOk()->assertSee('Rapicom')->assertDontSee('new_business_line');
        $this->post('/manager/rete/linee', ['line_name' => 'Altra'])->assertForbidden();
        $this->post('/agente/anagrafica', $this->registry(['business_lines' => [], 'new_business_line' => 'Altra']))->assertSessionHasErrors('business_lines');
        $this->post('/agente/anagrafica', $this->registry(['business_lines' => [$line->key()], 'new_business_line' => 'Altra']))->assertSessionHasNoErrors();
        $this->assertSame(['Rapicom'], array_values(Dealer::query()->sole()->businessLines()));
        $this->assertSame(1, BusinessLine::query()->count());

        // Il back office può completare un'anagrafica con la sola linea nuova; un nome fisso spunta la linea che c'è già.
        $dealer = $this->dealer('Tre');
        $data = $this->registry(['email' => 'tre@example.com', 'new_business_line' => 'sharers']);
        unset($data['business_lines']);
        $this->actingAs($this->manager)->post("/manager/rete/dealer/{$dealer->id}/anagrafica", $data)->assertSessionHasNoErrors();
        $this->assertSame(['sharers'], array_keys($dealer->fresh()->businessLines()));
    }

    public function test_export_of_the_ticked_dealers_only(): void
    {
        $a = $this->dealer('Alfa');
        $this->dealer('Beta');
        $c = $this->dealer('Gamma');
        $url = '/manager/rete/dealer/esporta';

        $this->actingAs($this->manager)->get('/manager/rete/dealer')->assertOk()->assertSee('Seleziona tutti i visibili (3)')->assertSee('aria-label="Seleziona Alfa"', false);
        $csv = $this->post($url, ['dealer_ids' => $a->id.','.$c->id.','.$a->id.',999999', 'formato' => 'csv'])->assertOk()
            ->assertDownload('anagrafiche-dealer-selezionati-'.now()->format('Y-m-d').'.csv')->streamedContent();
        $this->assertCount(3, explode("\n", trim($csv))); // intestazione, Alfa e Gamma
        $this->assertStringContainsString('Alfa', $csv);
        $this->assertStringNotContainsString('Beta', $csv);
        $this->assertSame(2, ActivityLog::query()->where('action', 'dealer.exported')->sole()->data['rows']);
        $this->post($url, ['dealer_ids' => (string) $a->id])->assertOk()->assertDownload('anagrafiche-dealer-selezionati-'.now()->format('Y-m-d').'.xlsx');

        $this->post($url, ['dealer_ids' => ''])->assertSessionHasErrors('dealer_ids');
        $this->post($url, ['dealer_ids' => '1 or 1=1'])->assertSessionHasErrors('dealer_ids');
        $this->post($url, ['dealer_ids' => '999999'])->assertSessionHasErrors('export');
        $this->actingAs($this->anna->user)->post($url, ['dealer_ids' => (string) $a->id])->assertForbidden();
    }
}
