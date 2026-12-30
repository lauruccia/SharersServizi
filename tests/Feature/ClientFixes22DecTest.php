<?php

namespace Tests\Feature;

use App\Models\Agent;
use App\Models\Dealer;
use App\Models\PayPlan;
use App\Models\ProductionRow;
use App\Models\Setting;
use App\Models\User;
use App\Services\EarningsCalculator;
use App\Services\FibraPortabilityFix;
use App\Services\PlanResolver;
use App\Services\RegistryDrafts;
use App\Support\Region;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** Correzioni chieste dal cliente il 21/12/2026: fibra con portabilità, prenota call, allegati dell'anagrafica. */
class ClientFixes22DecTest extends TestCase
{
    use RefreshDatabase;

    // --- Fibra -------------------------------------------------------------

    private function runFix(): void
    {
        Setting::query()->whereKey(FibraPortabilityFix::FLAG)->delete();
        FibraPortabilityFix::run();
    }

    private function fibra(string $month, int $qty, int $mnp): int
    {
        $rows = collect(range(1, $qty))->map(fn ($i) => new ProductionRow(['service_type' => 'fibra', 'outcome' => 'active', 'is_consumer' => true,
            'sims_sold' => 0, 'sims_portability' => 0, 'activation_type' => $i <= $mnp ? 'MIGRASOLODATI' : 'NUOVASUSOLODATI']));

        return (new EarningsCalculator)->month($rows, (new PlanResolver)->forDealer(null, Carbon::parse($month))['main'])['earnings']['fibra'];
    }

    public function test_la_fibra_con_portabilita_vale_20_euro_in_piu_da_dicembre(): void
    {
        $this->runFix();

        $this->assertSame(7000, $this->fibra('2026-12-01', 1, 1));             // 50 + 20
        $this->assertSame(5000, $this->fibra('2026-12-01', 1, 0));
        $this->assertSame(5 * 13000 + 2000, $this->fibra('2026-12-01', 5, 1)); // 130 a pezzo, 150 con portabilità
        $this->assertSame(7000, $this->fibra('2027-03-01', 1, 1));
        // I mesi già chiusi restano com'erano.
        $this->assertSame(12000, $this->fibra('2026-11-01', 1, 1));
        $this->assertSame(12000, $this->fibra('2026-01-01', 1, 1));
    }

    public function test_la_correzione_gira_una_volta_sola_e_non_tocca_il_resto_del_piano(): void
    {
        PayPlan::query()->where('kind', 'dealer')->whereNull('compensation_operator_id')->sole();
        $this->runFix();
        FibraPortabilityFix::run();

        [$old, $new] = PayPlan::query()->where('kind', 'dealer')->whereNull('compensation_operator_id')->with('items.tiers', 'assignments')->orderBy('valid_from')->get()->all();
        $this->assertSame(['2026-01-01', '2026-11-01'], [$old->valid_from->toDateString(), $old->valid_to->toDateString()]);
        $this->assertSame(['2026-12-01', null], [$new->valid_from->toDateString(), $new->valid_to]);
        $this->assertSame(1, $old->assignments->count());
        $flat = fn (PayPlan $p) => $p->items->reject(fn ($i) => $i->services === ['fibra'])
            ->map(fn ($i) => [$i->label, $i->services, $i->offer_codes, $i->tier_group, $i->extras, $i->tiers->map->only(['min_qty', 'max_qty', 'amount', 'mnp_amount', 'bonus'])->all()])->values()->all();
        $this->assertCount(4, $flat($new));
        $this->assertSame($flat($old), $flat($new));
    }

    public function test_un_piano_gia_preparato_per_dicembre_resta_quello_in_uso_e_si_corregge(): void
    {
        $base = PayPlan::query()->where('kind', 'dealer')->whereNull('compensation_operator_id')->with('items.tiers')->sole();
        $dec = $base->replicate();
        $dec->fill(['name' => 'Dicembre', 'valid_from' => '2026-12-01'])->save();
        $dec->assignments()->create(['scope' => 'all']);
        $src = $base->items->first(fn ($i) => $i->services === ['fibra']);
        $item = $dec->items()->create($src->only(['position', 'label', 'category', 'services', 'unit', 'tier_group']));
        $item->tiers()->create(['min_qty' => 1, 'max_qty' => 4, 'amount' => 50, 'mnp_amount' => 70]);
        // Un importo scelto dall'admin non si tocca.
        $item->tiers()->create(['min_qty' => 5, 'amount' => 140, 'mnp_amount' => 30]);
        $this->runFix();

        $main = (new PlanResolver)->forDealer(null, Carbon::parse('2026-12-01'))['main'];
        $this->assertSame($dec->id, $main->id);
        $this->assertSame([20.0, 30.0], $main->items->first()->tiers->pluck('mnp_amount')->all());
    }

    public function test_un_piano_piu_recente_senza_errore_mantiene_la_precedenza(): void
    {
        $base = PayPlan::query()->where('kind', 'dealer')->whereNull('compensation_operator_id')->sole();
        $oct = PayPlan::query()->create(['name' => 'Ottobre', 'kind' => 'dealer', 'active' => true, 'additive' => false, 'valid_from' => '2026-10-01', 'params' => $base->params]);
        $oct->assignments()->create(['scope' => 'all']);
        $this->runFix();

        $main = fn (string $m) => (new PlanResolver)->forDealer(null, Carbon::parse($m))['main']->name;
        $this->assertStringStartsWith('Dealer Optima', $main('2026-09-01'));
        $this->assertStringStartsWith('Ottobre', $main('2026-11-01'));
        $this->assertStringStartsWith('Ottobre', $main('2026-12-01'));
    }

    // --- Prenota call ------------------------------------------------------

    public function test_il_calendario_si_carica_con_la_regione_scritta_male_o_fuori_elenco(): void
    {
        $this->assertSame('Lazio', Region::normalize(' LAZIO '));
        $this->assertSame('Emilia-Romagna', Region::normalize('emilia romagna'));
        $this->assertNull(Region::normalize('Lazo'));

        foreach (['lazio' => 'Lazio', 'Campania' => 'Campania'] as $saved => $shown) {
            $u = User::factory()->create(['role' => 'dealer']);
            Dealer::query()->create(['user_id' => $u->id, 'business_name' => 'Negozio', 'region' => $saved]);
            $this->actingAs($u)->get('/prenota-call')->assertOk()->assertSee('name="region" value="'.$shown.'"', false);
            $this->getJson('/videocall/giorni?mese='.now()->addMonth()->format('Y-m').'&regione='.$shown)->assertOk()->assertJsonStructure(['days']);
        }
        // Testo che non è una regione: la pagina la chiede.
        $u = User::factory()->create(['role' => 'dealer']);
        Dealer::query()->create(['user_id' => $u->id, 'business_name' => 'Negozio', 'region' => 'zona sud']);
        $this->actingAs($u)->get('/prenota-call')->assertOk()->assertSee('<select class="ef-input" id="appt-region"', false)->assertSee('Campania');
    }

    public function test_un_dealer_della_campania_prenota_e_va_al_manager_predefinito(): void
    {
        $this->travelTo('2026-11-10 09:00:00');
        $this->seed(DatabaseSeeder::class);
        Mail::fake();
        $u = User::factory()->create(['role' => 'dealer']);
        Dealer::query()->create(['user_id' => $u->id, 'business_name' => 'Negozio', 'region' => 'campania']);
        $this->actingAs($u)->post('/prenota-call', ['meeting_date' => '2026-11-11', 'meeting_time' => '14:30'])->assertSessionHasNoErrors();
        $a = $u->appointments()->with('manager')->sole();
        $this->assertSame(['Campania', 'roberto'], [$a->region, $a->manager->username]);
    }

    public function test_nella_rete_la_regione_si_sceglie_da_elenco_senza_perdere_i_valori_vecchi(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $d = Dealer::query()->create(['business_name' => 'Negozio', 'region' => 'zona sud']);
        $this->actingAs($admin)->get('/manager/rete')->assertOk()->assertSee('zona sud (da correggere)')->assertSee('<option value="Campania"', false);
        $this->actingAs($admin)->get('/manager/rete/agenti')->assertOk()->assertSee('<option value="Campania"', false);
        $this->actingAs($admin)->get('/manager/rete/capoarea')->assertOk()->assertSee('<option value="Campania"', false);
        $this->actingAs($admin)->post(route('manager.directory.dealer.update', $d), ['business_name' => 'Negozio', 'region' => 'CALABRIA'])->assertSessionHasNoErrors();
        $this->assertSame('Calabria', $d->fresh()->region);
    }

    // --- Allegati ----------------------------------------------------------

    private function registry(array $extra = []): array
    {
        return array_merge([
            'business_name' => 'CAF Verdi Srl', 'vat_number' => '01234567890', 'sdi_code' => 'ABC1234', 'iban' => 'IT60X0542811101000000123456',
            'pec' => 'v@pec.example.com', 'legal_address' => 'Via Milano 3', 'operating_address' => 'Corso Garibaldi 10', 'email' => 'verdi@example.com',
            'legal_rep_mobile' => '3331112222', 'expected_sim' => 40, 'expected_energy' => 10, 'expected_fiber' => 5, 'billing_regime' => 'forfettario', 'privacy' => '1',
            'region' => 'Calabria', 'municipality' => 'Villa San Giovanni', 'owner_name' => 'Carla Verdi', 'owner_birth_date' => '1980-05-17',
            'employees_count' => 2, 'business_lines' => ['optima'],
        ], $extra);
    }

    public function test_gli_allegati_restano_quando_un_dato_e_sbagliato(): void
    {
        Storage::fake('local');
        Mail::fake();
        $u = User::factory()->create(['role' => 'agent']);
        Agent::query()->create(['user_id' => $u->id]);
        $key = RegistryDrafts::newKey();
        $this->actingAs($u)->from('/agente/anagrafica')->post('/agente/anagrafica', $this->registry(['draft' => $key, 'vat_number' => '123', 'documents' => [
            'visura' => UploadedFile::fake()->create('visura.pdf', 200, 'application/pdf'),
            'documento' => UploadedFile::fake()->image('carta.jpg'),
            'foto_interna' => UploadedFile::fake()->image('interno.jpg'),
            'foto_esterna' => UploadedFile::fake()->create('virus.exe', 10),
        ]]))->assertRedirect('/agente/anagrafica')->assertSessionHasErrors(['vat_number', 'documents.foto_esterna'])->assertSessionDoesntHaveErrors('documents.visura');

        $this->get('/agente/anagrafica')->assertOk()->assertSee('Conservato: visura.pdf')->assertSee('Conservato: carta.jpg')->assertDontSee('virus.exe')->assertSee($key);
        // Un'altra anagrafica aperta da capo non vede questi file.
        $this->get('/agente/anagrafica')->assertOk()->assertDontSee('Conservato:');

        $this->post('/agente/anagrafica', $this->registry(['draft' => $key, 'documents' => ['foto_esterna' => UploadedFile::fake()->image('esterno.png')]]))
            ->assertRedirect('/agente')->assertSessionHasNoErrors();
        $docs = Dealer::query()->sole()->documents;
        $this->assertEqualsCanonicalizing(['visura.pdf', 'carta.jpg', 'interno.jpg', 'esterno.png'], $docs->pluck('original_name')->all());
        $docs->each(fn ($d) => Storage::disk('local')->assertExists($d->path));
        $this->assertSame([], Storage::disk('local')->allFiles('registry-drafts'));
    }

    public function test_gli_allegati_messi_da_parte_non_si_usano_da_un_altro_accesso_e_scadono(): void
    {
        Storage::fake('local');
        Mail::fake();
        $key = RegistryDrafts::newKey();
        Storage::disk('local')->put('registry-drafts/'.$key.'/vecchio.pdf', 'x');
        touch(Storage::disk('local')->path('registry-drafts/'.$key.'/vecchio.pdf'), now()->subDays(2)->getTimestamp());

        $u = User::factory()->create(['role' => 'agent']);
        Agent::query()->create(['user_id' => $u->id]);
        $this->actingAs($u)->post('/agente/anagrafica', $this->registry(['draft' => $key]))->assertSessionHasErrors('documents.visura');
        Storage::disk('local')->assertMissing('registry-drafts/'.$key.'/vecchio.pdf');
    }
}
