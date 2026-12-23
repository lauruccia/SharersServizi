<?php

namespace Tests\Feature;

use App\Models\Agent;
use App\Models\Dealer;
use App\Models\MasterInvoiceImport;
use App\Models\Order;
use App\Models\OtherOperator;
use App\Models\PayPlan;
use App\Models\ProductionRow;
use App\Models\Target;
use App\Models\User;
use App\Services\AgentEarnings;
use App\Services\MasterRevenue;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Mail;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Tests\TestCase;

/**
 * Richieste del cliente dell'11/12/2026 (cartella Drive "EFFEPI MASTER"): fatture Optima → Effepi,
 * target, compensi agenti, Panoramica a schede, regime dell'agente, ordini dal back office.
 */
class ClientRequestsTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $agentUser;

    private Agent $agent;

    private Dealer $dealer;

    private int $seq = 1;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        $this->travelTo(Carbon::create(2026, 6, 15, 10));
        $this->admin = User::factory()->create(['role' => 'admin', 'name' => 'Roberto Rossi']);
        $this->agentUser = User::factory()->create(['role' => 'agent', 'name' => 'Agente Uno']);
        $this->agent = Agent::query()->create(['user_id' => $this->agentUser->id]);
        $this->dealer = Dealer::query()->create([
            'agent_id' => $this->agent->id, 'business_name' => 'Negozio Uno', 'contact_name' => 'Titolare',
            'email' => 'negozio@example.com', 'operating_address' => 'Via Roma 1', 'registry_completed_at' => now(), 'external_code' => 'D1',
        ]);
    }

    private function row(string $type, int $qty, Carbon $date, string $raw = 'MOBILE_C'): void
    {
        ProductionRow::query()->create([
            'dealer_id' => $this->dealer->id, 'contract_id' => 'C'.$this->seq++, 'external_dealer_id' => 'D1',
            'service_raw' => $raw, 'service_type' => $type, 'signed_at' => $date->toDateString(),
            'signed_month' => $date->copy()->startOfMonth()->toDateString(), 'outcome' => ProductionRow::OUTCOME_ACTIVE,
            'sims_sold' => $type === 'sim' ? $qty : 0, 'sims_portability' => 0, 'offer_code' => 'S_MOB_DE_0926',
        ]);
    }

    /** 10 SIM, 2 luce e 1 fibra nel mese dato. */
    private function production(Carbon $month): void
    {
        $this->row('sim', 10, $month->copy()->addDays(2));
        $this->row('luce', 1, $month->copy()->addDays(3), 'ENERGIA_C');
        $this->row('luce', 1, $month->copy()->addDays(4), 'ENERGIA_C');
        $this->row('fibra', 1, $month->copy()->addDays(5), 'ADSL_C');
    }

    private function target(?int $agentId, Carbon $month, array $values): void
    {
        Target::query()->create(['agent_id' => $agentId, 'month' => $month->copy()->startOfMonth()->toDateString()] + $values);
    }

    private function invoiceFile(array $rows): string
    {
        $sheet = new Spreadsheet;
        $sheet->getActiveSheet()->fromArray(array_merge([['DEALER', 'IdGruppo', 'IdCtr', 'DataStipula', 'IdClt', 'RagioneSociale', 'Bus_Con', 'TipoCtr', '# SIM', ' Totale a Ctr ', 'Note']], $rows));
        $path = tempnam(sys_get_temp_dir(), 'inv').'.xlsx';
        (new Xlsx($sheet))->save($path);

        return $path;
    }

    public function test_optima_invoices_build_the_master_revenue_by_signing_month(): void
    {
        $path = $this->invoiceFile([
            ['Negozio Uno', 1993538, 4031195, '01/05/2026', 541625, 'CLIENTE A', 'CONSUMER', 'MOBILE_C', 2, '20.00 €', null],
            ['Negozio Uno', 1993539, 4031196, '02/05/2026', 541626, 'CLIENTE B', 'BUSINESS', 'ENERGIA', 0, 20, null],
            ['Altro Negozio', 1976074, 4002534, '12/04/2026', 1315026, 'CLIENTE C', 'CONSUMER', 'GAS_C', 0, '-15.00 €', 'Disdetta Cliente'],
        ]);

        // Nessun mese da scegliere: le righe vanno nel mese della DataStipula.
        $this->actingAs($this->admin)->post(route('manager.invoices.store'), [
            'file' => new UploadedFile($path, 'Effepi Telefonia.xlsx', null, null, true),
        ])->assertRedirect(route('manager.invoices'))->assertSessionHas('status');

        $import = MasterInvoiceImport::query()->sole();
        $this->assertSame(3, $import->rows_count);
        $this->assertSame(2500, $import->total_cents);
        $this->assertSame('2026-05-01', $import->month->toDateString());
        $this->assertSame($this->dealer->id, $import->rows()->where('contract_id', '4031195')->value('dealer_id'));
        $this->assertSame('gas', $import->rows()->where('contract_id', '4002534')->value('service_type'));
        $this->assertSame(['2026-04' => -1500, '2026-05' => 4000], app(MasterRevenue::class)->byMonth(2026));

        $this->actingAs($this->admin)->get(route('manager.invoices'))->assertOk()->assertSee('25,00 €')->assertSee('Mesi di stipula');
        $this->actingAs($this->admin)->get(route('manager.dashboard'))->assertOk()
            ->assertSee('Fatturato totale del Master dal 1° gennaio')->assertSee('25,00 €')->assertSee('maggio 2026');

        $this->actingAs($this->admin)->post(route('manager.invoices.destroy', $import))->assertRedirect();
        $this->assertSame(0, app(MasterRevenue::class)->yearToDate()['total']);
    }

    public function test_reimporting_an_invoice_skips_the_rows_already_loaded(): void
    {
        $rows = [
            ['Negozio Uno', 1, 9001, '28/09/2026', 1, 'X', 'CONSUMER', 'MOBILE_C', 1, 10, null],
            ['Negozio Uno', 1, 9002, '03/10/2026', 2, 'Y', 'CONSUMER', 'ENERGIA_C', 0, 30, null],
        ];
        $upload = fn (array $r, string $name) => $this->actingAs($this->admin)->post(route('manager.invoices.store'), [
            'file' => new UploadedFile($this->invoiceFile($r), $name, null, null, true),
        ]);

        $upload($rows, 'ottobre.xlsx')->assertRedirect(route('manager.invoices'));
        $this->assertSame(['2026-09' => 1000, '2026-10' => 3000], app(MasterRevenue::class)->byMonth(2026));

        // Stesso file di nuovo: nessuna riga nuova, nessun raddoppio.
        $upload($rows, 'ottobre.xlsx')->assertSessionHasErrors('file');
        $this->assertSame(1, MasterInvoiceImport::query()->count());

        // Invito successivo con una riga già vista, una nuova e lo storno del contratto 9001.
        $upload([
            $rows[1],
            ['Negozio Uno', 1, 9003, '05/11/2026', 3, 'Z', 'CONSUMER', 'ADSL_C', 0, 40, null],
            ['Negozio Uno', 1, 9001, '28/09/2026', 1, 'X', 'CONSUMER', 'MOBILE_C', 1, -10, 'Disdetta Cliente'],
        ], 'novembre.xlsx')->assertRedirect()->assertSessionHas('status', fn ($s) => str_contains($s, '1 righe erano già caricate'));

        $this->assertSame(['2026-09' => 0, '2026-10' => 3000, '2026-11' => 4000], app(MasterRevenue::class)->byMonth(2026));
        $this->assertSame(2, MasterInvoiceImport::query()->latest('id')->first()->rows_count);
    }

    public function test_a_file_that_is_not_an_invoice_is_refused(): void
    {
        $sheet = new Spreadsheet;
        $sheet->getActiveSheet()->fromArray([['Id Dealer', 'Dealer'], [1, 'X']]);
        $path = tempnam(sys_get_temp_dir(), 'inv').'.xlsx';
        (new Xlsx($sheet))->save($path);

        $this->actingAs($this->admin)->from(route('manager.invoices'))->post(route('manager.invoices.store'), [
            'file' => new UploadedFile($path, 'report.xlsx', null, null, true), 'month' => '2026-05',
        ])->assertSessionHasErrors('file');
        $this->assertSame(0, MasterInvoiceImport::query()->count());
    }

    public function test_targets_are_saved_and_copied_from_the_previous_month(): void
    {
        $this->actingAs($this->admin)->post(route('manager.targets.update'), [
            'month' => '2026-06',
            'master' => ['sim' => 500, 'sim_mnp' => 100, 'luce_gas' => 80, 'fibra' => 20],
            'agents' => [$this->agent->id => ['productive_dealers' => 5, 'sim' => 60, 'luce_gas' => 10, 'fibra' => 3]],
        ])->assertRedirect();
        $this->assertSame(500, Target::master(now())->sim);
        $this->assertSame(60, Target::forAgent($this->agent->id, now())->sim);

        $this->actingAs($this->admin)->post(route('manager.targets.copy'), ['month' => '2026-07'])->assertRedirect();
        $this->assertSame(2, Target::query()->where('month', '2026-07-01')->count());
        $this->actingAs($this->admin)->get(route('manager.targets', ['mese' => '2026-07']))->assertOk()->assertSee('value="60"', false);
    }

    public function test_agent_earnings_follow_the_bands_bonus_and_quarterly_prize(): void
    {
        $earnings = app(AgentEarnings::class);
        $june = now()->startOfMonth();
        $this->production($june);

        // Target al 100% su tutto: fascia 100% (SIM 2, luce/gas 10, fibra 10) + fisso + bonus.
        $this->target($this->agent->id, $june, ['productive_dealers' => 1, 'sim' => 10, 'luce_gas' => 2, 'fibra' => 1]);
        $res = $earnings->month($this->agent, $june);
        $this->assertSame(['sim' => 2000, 'luce_gas' => 2000, 'fibra' => 1000], $res['commissions']);
        $this->assertTrue($res['all_targets_met']);
        $this->assertSame(50000, $res['bonus']);
        $this->assertSame(0, $res['quarterly'], 'aprile e maggio senza target: niente premio');
        $this->assertSame(100000 + 5000 + 50000, $res['total']);
        $this->assertSame(0, $res['missed']);

        // Aprile e maggio al 100%: a giugno matura il premio trimestrale.
        foreach ([now()->copy()->subMonths(2)->startOfMonth(), now()->copy()->subMonth()->startOfMonth()] as $m) {
            $this->production($m);
            $this->target($this->agent->id, $m, ['productive_dealers' => 1, 'sim' => 10, 'luce_gas' => 2, 'fibra' => 1]);
        }
        $this->assertSame(100000, $earnings->month($this->agent, $june)['quarterly']);

        // SIM al 50%: SIM nella fascia base (0 €), niente bonus; perde la differenza con la fascia 100% e il bonus.
        Target::query()->where('month', $june->toDateString())->update(['sim' => 20]);
        $res = $earnings->month($this->agent, $june);
        $this->assertSame(0, $res['commissions']['sim']);
        $this->assertFalse($res['all_targets_met']);
        $this->assertSame(0, $res['bonus'] + $res['quarterly']);
        $this->assertSame(2000 + 50000, $res['missed']);

        $ytd = $earnings->yearToDate($this->agent);
        $this->assertCount(6, $ytd['months']);
        $this->assertSame(array_sum(array_column($ytd['months'], 'total')), $ytd['total']);
    }

    public function test_admin_edits_the_agent_plan_and_sees_the_agent_report(): void
    {
        $this->production(now()->startOfMonth());
        $plan = PayPlan::query()->where('kind', 'agent')->sole();
        $payload = fn (array $simTiers) => [
            'name' => 'Agenti', 'active' => 1, 'valid_from' => '2020-01', 'assign' => ['all' => 1],
            'params' => ['fixed' => 1200, 'bonus' => 500, 'quarterly' => 1000, 'productive_min' => 2],
            'items' => [
                ['label' => 'SIM', 'category' => 'sim', 'tier_basis' => 'target', 'tiers' => $simTiers],
                ['label' => 'Luce/Gas', 'category' => 'luce_gas', 'tier_basis' => 'target', 'tiers' => [['min_qty' => 0, 'amount' => 5], ['min_qty' => 100, 'amount' => 10]]],
                ['label' => 'Fibra', 'category' => 'fibra', 'tier_basis' => 'target', 'tiers' => [['min_qty' => 0, 'amount' => 5], ['min_qty' => 100, 'amount' => 10]]],
            ],
        ];
        // Due scaglioni che partono dallo stesso numero: rifiutato.
        $this->actingAs($this->admin)->post(route('manager.pay-plans.update', $plan), $payload([['min_qty' => 0, 'amount' => 0.5], ['min_qty' => 0, 'amount' => 2]]))
            ->assertSessionHasErrors('items');

        $this->actingAs($this->admin)->post(route('manager.pay-plans.update', $plan), $payload([['min_qty' => 0, 'amount' => 0.5], ['min_qty' => 100, 'amount' => 2]]))
            ->assertRedirect();
        $this->assertSame(1200.0, (float) $plan->fresh()->param('fixed'));

        $this->actingAs($this->admin)->get(route('manager.agent-plan'))->assertOk()
            ->assertSee('Agente Uno')->assertSee('1.220,00 €'); // senza target: fascia base, 1.200 fisso + 10 SIM × 0,50 + 2 × 5 + 1 × 5
        $this->actingAs($this->admin)->get(route('manager.agent-plan.show', $this->agent))->assertOk()
            ->assertSee('Guadagnato dal 1° gennaio')->assertSee('Mese per mese');
        // Il piano è riservato al back office.
        $this->actingAs($this->agentUser)->get(route('manager.agent-plan'))->assertForbidden();
    }

    public function test_agent_area_shows_earned_since_january_and_what_is_at_stake(): void
    {
        $this->production(now()->startOfMonth());
        $this->target($this->agent->id, now(), ['productive_dealers' => 1, 'sim' => 20, 'luce_gas' => 2, 'fibra' => 1]);

        $this->actingAs($this->agentUser)->get(route('agent.area'))->assertOk()
            ->assertSee('Guadagnato dal 1° gennaio')
            ->assertSee('Perdi se non raggiungi')
            ->assertSee('520,00 €');
    }

    public function test_dashboard_tabs_render(): void
    {
        $this->target(null, now(), ['sim' => 40, 'sim_mnp' => 10, 'luce_gas' => 4, 'fibra' => 2]);
        $this->production(now()->startOfMonth());
        Order::query()->create([
            'type' => 'altri_operatori', 'dealer_id' => $this->dealer->id, 'agent_id' => $this->agent->id, 'business_name' => 'Negozio Uno',
            'delivery_address' => 'Via Roma 1', 'customer_email' => 'n@example.com', 'order_date' => now()->toDateString(),
            'shipping_cost' => 8, 'total' => 458, 'payment_method' => 'bonifico',
        ])->items()->create(['description' => 'SIM Iliad (pacchetto da 50 pezzi)', 'quantity' => 50, 'unit_price' => 12.5, 'amount' => 625]);

        $this->actingAs($this->admin)->get(route('manager.dashboard'))->assertOk()
            ->assertSee('Buongiorno, Roberto')->assertSee('Target totale del Master')->assertSee('10 / 40')
            ->assertSee('Importa fatture')->assertSee('Produttività della rete');
        $this->actingAs($this->admin)->get(route('manager.dashboard', ['scheda' => 'altri']))->assertOk()
            ->assertSee('Iliad')->assertSee('625,00 €')->assertSee('400,00 €')->assertSee('100,00 €'); // costo 50 × 8, margine 50 × 2
        $this->actingAs($this->admin)->get(route('manager.dashboard', ['scheda' => 'promo']))->assertOk();

        // Senza servizi nascosti tutte le schede sono visibili.
        config(['effepi.hidden_services' => []]);
        foreach (['sharers', 'fidelity'] as $tab) {
            $this->actingAs($this->admin)->get(route('manager.dashboard', ['scheda' => $tab]))->assertOk()->assertSee('Punti Fidelity Card')->assertDontSee('Target totale del Master');
        }

        // Nasconderne una è solo una riga di configurazione: niente scheda, e l'indirizzo diretto torna su Optima.
        config(['effepi.hidden_dashboard_tabs' => ['fidelity']]);
        $this->actingAs($this->admin)->get(route('manager.dashboard', ['scheda' => 'fidelity']))->assertOk()->assertSee('Target totale del Master')->assertDontSee('Punti Fidelity Card');
    }

    public function test_agent_billing_regime_is_saved(): void
    {
        $this->actingAs($this->admin)->post(route('manager.directory.agent.update', $this->agent), [
            'name' => 'Agente Uno', 'email' => $this->agentUser->email, 'billing_regime' => 'forfettario',
        ])->assertRedirect();
        $this->assertSame('forfettario', $this->agent->fresh()->billing_regime);

        $this->actingAs($this->admin)->post(route('manager.directory.agent.update', $this->agent), [
            'name' => 'Agente Uno', 'email' => $this->agentUser->email, 'billing_regime' => 'altro',
        ])->assertSessionHasErrors('billing_regime');
    }

    public function test_back_office_can_buy_for_a_dealer(): void
    {
        $this->actingAs($this->admin)->get('/ordini/nuovo/sim')->assertRedirect(route('orders.shop').'#sim');
        $this->actingAs($this->admin)->get('/ordini/nuovo')->assertOk()->assertSee('Negozio Uno')->assertSee('Ordine libero');
        $this->actingAs($this->admin)->post('/ordini/carrello', [
            'dealer_id' => $this->dealer->id,
            'packages' => [OtherOperator::query()->where('name', 'Iliad')->value('id') => 50],
        ])->assertRedirect(route('orders.checkout'));
        $this->actingAs($this->admin)->post('/ordini/cassa', [
            'token' => session('order_cart.token'), 'delivery_address' => 'Via Roma 1', 'delivery_zip' => '00100',
            'delivery_city' => 'Roma', 'delivery_province' => 'RM', 'delivery_phone' => '333 1234567', 'payment_method' => 'bonifico',
        ])->assertRedirect();
        $order = Order::query()->sole();
        $this->assertSame($this->agent->id, $order->agent_id);
        $this->assertSame('633.00', $order->total); // 50 × 12,50 + 8
    }
}
