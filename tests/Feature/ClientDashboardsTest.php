<?php

namespace Tests\Feature;

use App\Models\Agent;
use App\Models\Dealer;
use App\Models\HistoryMonth;
use App\Models\HistoryShop;
use App\Models\HistoryTotal;
use App\Models\MasterInvoiceImport;
use App\Models\MasterInvoiceRow;
use App\Models\ProductionRow;
use App\Models\SharersSite;
use App\Models\SharersSiteOrder;
use App\Models\Target;
use App\Models\User;
use App\Services\PortfolioAnalysis;
use App\Services\SharersSitesReport;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/** Dashboard del cliente nel portale (23/12/2026): analisi portafoglio, analisi punto vendita, produttività della rete, siti Sharers. */
class ClientDashboardsTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private Agent $agent;

    private Dealer $dealer;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-12-23 10:00:00');
        $this->admin = User::factory()->create(['role' => 'admin']);
        $this->agent = Agent::query()->create(['user_id' => User::factory()->create(['role' => 'agent', 'name' => 'Ada Verdi'])->id]);
        $this->dealer = Dealer::query()->create(['business_name' => 'Alfa Telefoni Srl', 'agent_id' => $this->agent->id, 'region' => 'Lazio']);

        $alfa = HistoryShop::query()->create(['name' => 'ALFA TELEFONI S.R.L.', 'portfolio' => 'Lazio', 'region' => 'Lazio', 'code_date' => '2023-01-10', 'note' => 'NOTA RISERVATA',
            'products' => ['mobile|c' => [30, 30000]], 'agent_name' => 'Ada Verdi']);
        $beta = HistoryShop::query()->create(['name' => 'BETA <b>SHOP</b>', 'portfolio' => 'Sicilia', 'region' => 'Sicilia', 'in_dashboard' => false]);
        foreach (['2026-05' => 10000, '2026-06' => 10000, '2026-07' => 10000, '2026-08' => 20000, '2026-09' => 20000, '2026-10' => 20000] as $m => $cents) {
            HistoryMonth::query()->create(['history_shop_id' => $alfa->id, 'month' => $m.'-01', 'master_cents' => $cents, 'shop_cents' => $cents * 3, 'sim' => 5, 'sim_cents' => $cents]);
        }
        HistoryMonth::query()->create(['history_shop_id' => $beta->id, 'month' => '2026-05-01', 'master_cents' => 5000, 'shop_cents' => 9000, 'luce' => 2, 'luce_cents' => 5000]);
        HistoryTotal::query()->create(['kind' => 'bonus', 'month' => '2026-10-01', 'cents' => 7700]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function invoice(string $month, array $rows): void
    {
        $import = MasterInvoiceImport::query()->create(['month' => $month.'-01', 'filename' => 'x.xlsx']);
        foreach ($rows as $r) {
            MasterInvoiceRow::query()->create($r + ['master_invoice_import_id' => $import->id, 'month' => $month.'-01', 'dealer_id' => null, 'dealer_name' => 'Senza dealer',
                'contract_type' => 'X', 'service_type' => 'altro', 'is_consumer' => true, 'sims' => 0]);
        }
    }

    private function contract(string $date, array $attrs = []): void
    {
        ProductionRow::query()->create($attrs + ['dealer_id' => $this->dealer->id, 'contract_id' => uniqid('C'), 'external_dealer_id' => 'X', 'customer_name' => 'CLIENTE', 'service_raw' => 'X',
            'service_type' => 'sim', 'outcome' => 'active', 'is_consumer' => true, 'signed_at' => $date, 'signed_month' => substr($date, 0, 7).'-01', 'sims_sold' => 4, 'sims_portability' => 0]);
    }

    public function test_history_is_linked_by_name_and_continued_with_portal_data(): void
    {
        $this->invoice('2026-11', [
            ['dealer_id' => $this->dealer->id, 'dealer_name' => 'ALFA', 'service_type' => 'sim', 'sims' => 6, 'amount_cents' => 6000],
            ['dealer_id' => $this->dealer->id, 'dealer_name' => 'ALFA', 'service_type' => 'gas', 'amount_cents' => -1500],
            ['amount_cents' => 2500], // bonus senza dealer
        ]);
        // Un invito di un mese già coperto dallo storico non si somma due volte.
        $this->invoice('2026-10', [['dealer_id' => $this->dealer->id, 'dealer_name' => 'ALFA', 'service_type' => 'sim', 'sims' => 9, 'amount_cents' => 99900]]);
        $this->contract('2026-12-05');

        $r = app(PortfolioAnalysis::class)->portfolio($this->admin);
        $this->assertSame($this->dealer->id, HistoryShop::query()->where('name', 'ALFA TELEFONI S.R.L.')->value('dealer_id'));
        $this->assertSame('2026-11', end($r['mesi']));
        $alfa = collect($r['dealers'])->firstWhere('n', 'ALFA TELEFONI S.R.L.');
        $this->assertEquals([100, 100, 100, 200, 200, 200, 45], $alfa['m']);
        $this->assertSame([6, 60], $alfa['td']['S'][6]);
        $this->assertSame(-1, $alfa['td']['G'][6][0]);
        $this->assertSame([36, 360], $alfa['pr']->{'Mobile|Consumer'});
        $this->assertSame(1, $alfa['sto']);
        $this->assertSame('Ada Verdi', $alfa['ag']);
        $this->assertEquals([0, 0, 0, 0, 0, 77, 25], $r['mon'][PortfolioAnalysis::BONUS]);

        // Punto vendita: dicembre arriva dal ReportDealer, compenso in attesa.
        $shop = collect(app(PortfolioAnalysis::class)->shops($this->admin)['shops'])->firstWhere('n', 'ALFA TELEFONI S.R.L.');
        $this->assertSame([5, 5, 5, 5, 5, 5, 6, 4], $shop['S']);
        $this->assertNull($shop['c'][7]);
        $this->assertEquals(600, $shop['c'][5]);
    }

    public function test_states_follow_the_rules_of_the_client_page(): void
    {
        $months = ['2026-05', '2026-06', '2026-07', '2026-08', '2026-09', '2026-10'];
        $state = fn (array $m, array $info = []) => PortfolioAnalysis::state($m, array_fill(0, 6, 0), $months, $info + ['code_date' => '2023-01-01'])['state'];

        $this->assertSame('In crescita', $state([100, 100, 100, 100, 100, 200]));
        $this->assertSame('In calo', $state([100, 100, 100, 50, 50, 50]));
        $this->assertSame('Stabile', $state([100, 100, 100, 100, 100, 120]));
        $this->assertSame('Fermo', $state([100, 0, 0, 0, 0, 0]));
        $this->assertSame('Ripartito', $state([0, 0, 0, 0, 10, 0]));
        $this->assertSame('Mai prodotto', $state([0, 0, 0, 0, 0, 0]));
        $this->assertSame('Nuovo – in avvio', $state([0, 0, 0, 0, 10, 0], ['code_date' => '2026-04-01']));
        $this->assertSame('Nuovo – non ancora partito', $state([0, 0, 0, 0, 0, 0], ['code_date' => '2026-09-01']));
        $action = PortfolioAnalysis::state([100, 100, 100, 100, 100, 100], [], $months, ['code_date' => '2023-01-01', 'reversals' => 4, 'products' => ['mobile|c' => [9, 9900], 'gas|c' => [1, 100]]])['action'];
        $this->assertSame('Solo SIM: proporre Energia/Gas/Fibra; 4 storni: controllare qualità contratti', $action);
    }

    public function test_only_the_back_office_sees_effepi_amounts_and_agents_only_their_shops(): void
    {
        $this->actingAs($this->admin)->get('/manager/analisi')->assertOk()->assertSee('Analisi portafoglio')->assertSee('NOTA RISERVATA')->assertDontSee('<b>SHOP</b>', false);
        $this->actingAs($this->admin)->get('/analisi-punto-vendita')->assertOk()->assertSee('BETA')->assertDontSee('NOTA RISERVATA');

        $this->actingAs($this->agent->user)->get('/manager/analisi')->assertForbidden();
        $this->actingAs($this->agent->user)->get('/analisi-punto-vendita')->assertOk()->assertSee('ALFA TELEFONI')->assertDontSee('BETA')->assertDontSee('NOTA RISERVATA');
        $other = Agent::query()->create(['user_id' => User::factory()->create(['role' => 'agent'])->id]);
        $this->actingAs($other->user)->get('/analisi-punto-vendita')->assertOk()->assertDontSee('ALFA');
        // Il dealer vede solo il suo negozio (deciso da Laura il 23/12/2026), senza importi di Effepi né confronti con altri negozi.
        $owner = User::factory()->create(['role' => 'dealer']);
        $this->actingAs($owner)->get('/analisi-punto-vendita')->assertOk()->assertDontSee('ALFA')->assertDontSee('BETA');
        $this->dealer->update(['user_id' => $owner->id]);
        $this->actingAs($owner->fresh())->get('/analisi-punto-vendita')->assertOk()->assertSee('ALFA TELEFONI')->assertDontSee('BETA')->assertDontSee('NOTA RISERVATA')
            ->assertSee('"owner":true', false)->assertSee('Analisi del negozio');
        $this->get('/manager/analisi')->assertForbidden();
        $this->assertCount(1, app(PortfolioAnalysis::class)->shops($owner->fresh())['shops']);
    }

    public function test_pages_work_without_history(): void
    {
        HistoryShop::query()->get()->each->delete();
        HistoryMonth::query()->delete();
        HistoryTotal::query()->delete();
        $this->actingAs($this->admin)->get('/manager/analisi')->assertOk()->assertSee('Ancora nessun compenso');
        $this->get('/analisi-punto-vendita')->assertOk()->assertSee('Ancora nessun negozio');
        $this->contract('2026-12-05');
        $this->get('/manager/analisi')->assertOk()->assertSee('Ancora nessun compenso');
        $this->get('/analisi-punto-vendita')->assertOk()->assertSee('Alfa Telefoni Srl');
    }

    public function test_history_shops_are_linked_by_hand(): void
    {
        $beta = HistoryShop::query()->where('portfolio', 'Sicilia')->first();
        $gamma = Dealer::query()->create(['business_name' => 'Gamma']);
        $this->actingAs($this->admin)->get('/manager/analisi/negozi')->assertOk()->assertSee('BETA')->assertDontSee('ALFA TELEFONI S.R.L.');
        $this->post('/manager/analisi/negozi/'.$beta->id, ['dealer_id' => $gamma->id, 'agent_name' => ' Ugo  Neri '])->assertSessionHasNoErrors();
        $this->assertSame([$gamma->id, 'Ugo Neri', true], [$beta->fresh()->dealer_id, $beta->fresh()->agent_name, $beta->fresh()->link_locked]);
        // Un dealer già abbinato non si può usare due volte.
        $this->post('/manager/analisi/negozi/'.$beta->id, ['dealer_id' => $this->dealer->id])->assertSessionHasErrors('dealer_id');
        $this->assertDatabaseHas('activity_logs', ['action' => 'history.shop_linked']);
    }

    public function test_dashboard_shows_network_totals_since_opening_and_month_against_target(): void
    {
        $this->contract('2026-12-05');
        Target::query()->create(['month' => '2026-12-01', 'agent_id' => $this->agent->id, 'sim' => 8]);

        $this->actingAs($this->admin)->get('/manager/panoramica?rete=agenti')->assertOk()
            ->assertSee('Totali dall\'apertura del codice', false)->assertSeeInOrder(['Ada Verdi', '34', 'su 8', '50%']);
        $this->get('/manager/panoramica?rete=dealer')->assertOk()->assertSee('Alfa Telefoni Srl')->assertSee('Avanzamento scaglioni');
        $this->get('/manager/panoramica')->assertOk()->assertSee('Senza capoarea');
    }

    public function test_sharers_targets_sites_and_site_orders(): void
    {
        $this->actingAs($this->admin);
        $this->post('/manager/dati/sharers/target', ['month' => '2026-12', 'target_amount' => '1.000,00', 'signups' => 4])->assertSessionHasNoErrors();
        $this->assertSame(['cents' => 100000, 'signups' => 4], SharersSitesReport::target(now()));
        $this->post('/manager/dati/sharers/siti', ['customer_name' => 'Negozio Delta', 'joined_at' => '2026-12-02', 'site' => 'https://www.Delta.it/', 'subscribers' => 120])->assertSessionHasNoErrors();
        $this->post('/manager/dati/sharers/siti', ['customer_name' => 'X', 'joined_at' => '2026-12-02', 'site' => 'javascript:alert(1)', 'subscribers' => 1])->assertSessionHasErrors('site');
        $order = ['order_site' => 'delta.it', 'ordered_at' => '2026-12-10', 'number' => 'A1', 'order_amount' => '59,90'];
        $this->post('/manager/dati/sharers/ordini-siti', $order)->assertSessionHasNoErrors();
        $this->post('/manager/dati/sharers/ordini-siti', $order)->assertSessionHasErrors('number');

        $this->get('/manager/panoramica?scheda=sharers')->assertOk()->assertSee('Target iscrizioni')->assertSee('1 / 4')->assertSee('Negozio Delta')->assertSee('delta.it')
            ->assertSee('120')->assertSee('59,90 €')->assertSee('Ordina adesso')->assertSee('Materiali Sharers');
        $this->get('/manager/dati/sharers')->assertOk()->assertSee('Target Sharers del mese');
    }

    public function test_sharers_sites_and_orders_are_imported_from_files_without_duplicates(): void
    {
        $this->actingAs($this->admin);
        $load = function (string $kind, string $csv, array $map) {
            $this->post('/manager/dati/file/'.$kind, ['file' => UploadedFile::fake()->createWithContent('f.csv', $csv)])->assertRedirect();
            $this->get('/manager/dati/file/'.$kind.'/colonne')->assertOk();

            return $this->post('/manager/dati/file/'.$kind.'/importa', ['map' => $map]);
        };
        $map = ['customer' => 0, 'site' => 1, 'date' => 2, 'subscribers' => 3];
        $load('sharers-siti', "Cliente;Sito;Adesione;Iscritti\nAlfa Telefoni Srl;alfa.it;02/12/2026;10\n", $map)->assertSessionHasNoErrors();
        $load('sharers-siti', "Cliente;Sito;Adesione;Iscritti\nAlfa Telefoni Srl;www.alfa.it;02/12/2026;25\n", $map)->assertSessionHasNoErrors();
        $this->assertSame([25, $this->dealer->id], [SharersSite::query()->sole()->subscribers, SharersSite::query()->sole()->dealer_id]);

        $csv = "Sito;Data;Importo;Ordine\nalfa.it;03/12/2026;12,50;1\nalfa.it;04/12/2026;20,00;2\n";
        $load('sharers-ordini-siti', $csv, ['site' => 0, 'date' => 1, 'amount' => 2, 'reference' => 3])->assertSessionHasNoErrors();
        $load('sharers-ordini-siti', $csv, ['site' => 0, 'date' => 1, 'amount' => 2, 'reference' => 3])->assertSessionHasErrors('map');
        $this->assertSame(3250, (int) SharersSiteOrder::query()->sum('amount_cents'));
    }
}
