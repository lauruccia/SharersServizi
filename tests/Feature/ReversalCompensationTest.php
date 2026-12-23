<?php

namespace Tests\Feature;

use App\Mail\BillingInviteMail;
use App\Models\Agent;
use App\Models\AreaHead;
use App\Models\BillingInviteSend;
use App\Models\CommissionAdjustment;
use App\Models\Dealer;
use App\Models\MasterInvoiceImport;
use App\Models\ProductionRow;
use App\Models\User;
use App\Services\AgentEarnings;
use App\Services\AreaHeadEarnings;
use App\Services\BillingInvite;
use App\Services\DateRange;
use App\Services\MasterEarnings;
use App\Services\ProductionReport;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/** Storni dell'invito Optima → Effepi nei compensi e inviti a fatturare di agenti e capoarea (deciso da Laura il 22/12/2026). */
class ReversalCompensationTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private AreaHead $head;

    private Agent $agent;

    private Dealer $dealer;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        Carbon::setTestNow('2027-03-20 10:00:00');
        $this->admin = User::factory()->create(['role' => 'admin']);
        $this->head = AreaHead::query()->create(['user_id' => User::factory()->create(['role' => 'capoarea', 'name' => 'Carla Capo', 'email' => 'capo@example.com'])->id, 'phone' => '333 7654321']);
        $this->agent = Agent::query()->create(['area_head_id' => $this->head->id, 'user_id' => User::factory()->create(['role' => 'agent', 'name' => 'Ada Agente'])->id, 'phone' => '333 1112223']);
        $this->dealer = Dealer::query()->create(['user_id' => User::factory()->create(['role' => 'dealer'])->id, 'agent_id' => $this->agent->id, 'business_name' => 'Negozio Uno', 'email' => 'n@example.com']);
        foreach ([['SIM1', 'sim', 5], ['LUCE1', 'luce', 0], ['LUCE2', 'luce', 0], ['FIBRA1', 'fibra', 0]] as [$id, $type, $sims]) {
            ProductionRow::query()->create(['dealer_id' => $this->dealer->id, 'contract_id' => $id, 'external_dealer_id' => 'X', 'service_raw' => strtoupper($type), 'customer_name' => 'Cliente '.$id,
                'service_type' => $type, 'outcome' => 'active', 'is_consumer' => true, 'sims_sold' => $sims, 'sims_portability' => 0, 'signed_at' => '2027-02-05', 'signed_month' => '2027-02-01']);
        }
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    /** Invito Optima → Effepi con gli storni dati: [contratto, SIM]. */
    private function invite(string $month, array $contracts): void
    {
        $import = MasterInvoiceImport::query()->create(['month' => $month.'-01', 'filename' => 'invito.xlsx', 'rows_count' => count($contracts), 'total_cents' => 0]);
        foreach ($contracts as [$id, $sims]) {
            DB::table('master_invoice_rows')->insert(['master_invoice_import_id' => $import->id, 'month' => '2027-02-01', 'dealer_id' => $this->dealer->id, 'dealer_name' => 'NEGOZIO UNO', 'signed_at' => '2027-02-05',
                'contract_id' => $id, 'contract_type' => 'X', 'service_type' => 'altro', 'sims' => $sims, 'amount_cents' => -1500, 'note' => 'Disdetta Cliente']);
        }
    }

    private function line(string $month): ?array
    {
        $from = Carbon::parse($month.'-01');

        return app(ProductionReport::class)->build($this->admin, new DateRange('month', $from, $from->copy()->endOfMonth()->startOfDay(), ['month' => $month]))->first();
    }

    private function row(string $contract): ProductionRow
    {
        return ProductionRow::query()->where('contract_id', $contract)->first();
    }

    public function test_lo_storno_toglie_i_compensi_del_contratto_nel_mese_dell_invito(): void
    {
        $feb = $this->line('2027-02');
        $byRow = $feb['months']['2027-02']['by_row'];
        $simPay = $byRow[$this->row('SIM1')->id];
        $lucePay = $byRow[$this->row('LUCE1')->id];
        $this->assertGreaterThan(0, $simPay);
        $this->assertGreaterThan(0, $lucePay);
        $agentFeb = app(AgentEarnings::class)->month($this->agent, Carbon::parse('2027-02-01'));
        $headFeb = app(AreaHeadEarnings::class)->month($this->head, Carbon::parse('2027-02-01'));
        $masterFeb = app(MasterEarnings::class)->month(Carbon::parse('2027-02-01'));

        // Stornate 2 SIM su 5, un contratto luce, e un contratto che il portale non conosce.
        $this->invite('2027-03', [['SIM1', 2], ['LUCE1', 0], ['IGNOTO', 0]]);
        $expected = -((int) round($simPay * 2 / 5) + $lucePay);

        $march = $this->line('2027-03');
        $this->assertSame($expected, $march['earnings']['reversal']);
        $this->assertSame($expected, $march['earnings']['total']);
        $this->assertSame(0, $march['derived']['activations']);
        $this->assertSame($feb['earnings']['total'], $this->line('2027-02')['earnings']['total'], 'il mese di stipula non cambia');

        foreach ([[AgentEarnings::class, $this->agent, $agentFeb], [AreaHeadEarnings::class, $this->head, $headFeb]] as [$class, $who, $before]) {
            $res = app($class)->month($who, Carbon::parse('2027-03-01'));
            $unit = -(int) round((2 * $before['bands']['sim']['sim'] + $before['bands']['luce_gas']['luce_gas']) * 100);
            $this->assertSame($unit, $res['reversal']);
            $this->assertSame($res['fixed'] + $res['reversal'], $res['total']);
            $this->assertSame($before['total'], app($class)->month($who, Carbon::parse('2027-02-01'))['total']);
        }
        $this->assertLessThan(0, app(AgentEarnings::class)->month($this->agent, Carbon::parse('2027-03-01'))['reversal']);

        $master = app(MasterEarnings::class)->month(Carbon::parse('2027-03-01'));
        $this->assertSame(-(2 * $masterFeb['items']['sim_495_na']['rate'] + $masterFeb['items']['energy']['rate']), $master['reversals']);
        $this->assertSame($master['reversals'], $master['total']);

        // Lo stesso contratto stornato di nuovo il mese dopo non si toglie due volte; della SIM restano 3 pezzi.
        $this->invite('2027-04', [['LUCE1', 0], ['SIM1', 5]]);
        $this->assertSame(-(int) round($simPay * 3 / 5), $this->line('2027-04')['earnings']['reversal']);

        // Pagine: storni, scheda del dealer, invito con il dettaglio.
        $this->actingAs($this->admin)->get(route('manager.reversals', ['mese' => '2027-03']))->assertOk()
            ->assertSee('Compensi tolti ai dealer')->assertSee(ProductionReport::eur($expected))->assertSee('contratto non trovato nel ReportDealer');
        $this->get(route('manager.reversals', ['formato' => 'csv']))->assertOk();
        $this->get(route('production.dealer', ['dealer' => $this->dealer, 'period' => 'month', 'month' => '2027-03']))->assertOk()->assertSee('Contratti stornati')->assertSee('LUCE1');
        $this->get(route('manager.master-earnings', ['mese' => '2027-03']))->assertOk()->assertSee('storni');
        $this->get(route('invites.dealer', [$this->dealer, '2027-03']))->assertOk()->assertSee('Storno: Disdetta Cliente')->assertSee('2 contratti stornati da Optima')->assertDontSee('Bonus di scaglione');
        $this->get(route('invites.agent', [$this->agent, '2027-03']))->assertOk()->assertSee('2 contratti stornati da Optima');
        $this->actingAs($this->dealer->user)->get(route('production.dealer', ['dealer' => $this->dealer, 'period' => 'month', 'month' => '2027-03']))->assertOk()->assertSee('Contratti stornati');
    }

    public function test_contratto_annullato_nel_report_si_toglie_solo_se_era_gia_stato_fatturato(): void
    {
        $before = $this->line('2027-02')['earnings']['total'];
        $pay = $this->line('2027-02')['months']['2027-02']['by_row'][$this->row('LUCE1')->id];
        $this->invite('2027-03', [['LUCE1', 0]]);

        // Annullato prima di essere fatturato: febbraio scende, a marzo non c'è niente da togliere.
        $this->row('LUCE1')->update(['outcome' => 'excluded']);
        $this->assertLessThan($before, $this->line('2027-02')['earnings']['total']);
        $this->assertNull($this->line('2027-03'));
        $this->actingAs($this->admin)->get(route('manager.reversals'))->assertSee('mai pagato al dealer');

        // Annullato dopo l'invito inviato al dealer: febbraio resta com'era e si toglie a marzo.
        $this->row('LUCE1')->update(['outcome' => 'active']);
        $this->post(route('manager.billing-invites.send'), ['mese' => '2027-02', 'dealers' => [$this->dealer->id]])->assertSessionHasNoErrors();
        $this->row('LUCE1')->update(['outcome' => 'excluded']);
        $this->assertSame($before, $this->line('2027-02')['earnings']['total']);
        $this->assertSame(-$pay, $this->line('2027-03')['earnings']['total']);
        $this->get(route('manager.billing-invites', ['mese' => '2027-02']))->assertOk()->assertDontSee('importi cambiati: reinvia');

        // «Non conta» scelto a mano dall'admin vince sempre.
        $this->row('LUCE1')->update(['force_count' => false]);
        $this->assertNull($this->line('2027-03'));
    }

    public function test_gli_storni_che_superano_i_compensi_passano_al_mese_dopo(): void
    {
        $pay = $this->line('2027-02')['months']['2027-02']['by_row'];
        $owed = -array_sum(array_map(fn ($c) => $pay[$this->row($c)->id], ['LUCE1', 'LUCE2']));
        $doc = fn (string $m) => app(BillingInvite::class)->document($this->dealer, Carbon::parse($m.'-01'), $this->admin);
        $cents = fn (array $d, string $label) => collect($d['lines'])->firstWhere('label', $label)['cents'] ?? null;
        $feb = $doc('2027-02')['billing']['taxable'];
        $this->invite('2027-03', [['LUCE1', 0], ['LUCE2', 0]]);

        // Marzo: nessun compenso, invito a zero e tutto rinviato; febbraio non cambia.
        $this->assertSame([0, $owed, -$owed], [$doc('2027-03')['billing']['taxable'], $doc('2027-03')['deferred'], $cents($doc('2027-03'), 'Storni rinviati')]);
        $this->assertSame([$feb, 0], [$doc('2027-02')['billing']['taxable'], $doc('2027-02')['deferred']]);

        // Aprile: 10 € di compensi, il resto passa ancora avanti. Maggio copre tutto, giugno è pulito.
        $adjust = fn (string $m, int $c) => CommissionAdjustment::query()->create(['dealer_id' => $this->dealer->id, 'month' => $m.'-01', 'amount_cents' => $c, 'note' => 'Bonus']);
        $adjust('2027-04', 1000);
        $adjust('2027-05', 50000);
        $adjust('2027-06', -700);
        $this->assertSame([$owed, 0, $owed + 1000], [$cents($doc('2027-04'), 'Storni riportati'), $doc('2027-04')['billing']['taxable'], $doc('2027-04')['deferred']]);
        $this->assertSame([$owed + 1000, 50000 + $owed + 1000, 0], [$cents($doc('2027-05'), 'Storni riportati'), $doc('2027-05')['billing']['taxable'], $doc('2027-05')['deferred']]);
        // Una rettifica negativa da sola non si riporta.
        $this->assertSame([-700, 0, null], [$doc('2027-06')['billing']['taxable'], $doc('2027-06')['deferred'], $cents($doc('2027-06'), 'Storni riportati')]);

        $this->actingAs($this->admin)->get(route('manager.billing-invites', ['mese' => '2027-03']))->assertOk()->assertSee('di storni al mese dopo')->assertSee('niente da fatturare');
        $this->get(route('invites.dealer', [$this->dealer, '2027-03']))->assertOk()->assertSee('si toglieranno dal mese dopo');
        $this->get(route('invites.dealer', [$this->dealer, '2027-05']))->assertOk()->assertSee('Storni riportati')->assertDontSee('si toglieranno dal mese dopo');

        // Anche per il capoarea: fisso di 2 € a marzo, storni più alti.
        $head = app(BillingInvite::class)->document($this->head, Carbon::parse('2027-04-01'), $this->admin);
        $march = app(AreaHeadEarnings::class)->month($this->head, Carbon::parse('2027-03-01'));
        $this->assertSame(min(0, $march['total']), $cents($head, 'Storni riportati') ?? 0);
    }

    public function test_invito_a_fatturare_del_capoarea_con_il_suo_regime(): void
    {
        $this->actingAs($this->admin)->post(route('manager.directory.areahead.update', $this->head), ['name' => 'Carla Capo', 'email' => 'capo@example.com', 'phone' => '333 7654321', 'billing_regime' => 'forfettario'])->assertSessionHasNoErrors();
        $this->head->refresh();
        $this->get(route('manager.network', 'capoarea'))->assertOk()->assertSee('Forfettario');

        $month = Carbon::parse('2027-02-01');
        $doc = app(BillingInvite::class)->document($this->head, $month, $this->admin);
        $total = app(AreaHeadEarnings::class)->month($this->head, $month)['total'];
        $this->assertSame([$total, 0, $total], [$doc['billing']['taxable'], $doc['billing']['vat'], $doc['billing']['net']]);
        $this->assertSame('CA'.$this->head->id.'-202702', $doc['reference']);

        $url = route('invites.area-head', [$this->head, '2027-02']);
        $this->get($url)->assertOk()->assertSee('Gentile Capoarea')->assertSee('regime forfettario');
        $this->get($url.'?formato=xlsx')->assertOk();
        $this->actingAs($this->head->user)->get(route('areahead.area'))->assertOk()->assertSee('Ordina per un dealer');
        $this->get($url)->assertOk()->assertSee('Calcolo provvisorio');
        $this->actingAs($this->agent->user)->get($url)->assertForbidden();
        $other = AreaHead::query()->create(['user_id' => User::factory()->create(['role' => 'capoarea'])->id]);
        $this->actingAs($other->user)->get($url)->assertNotFound();

        // Invio a capoarea e agenti: area riservata, email, WhatsApp.
        foreach ([['capoarea', 'area_heads', $this->head], ['agenti', 'agents', $this->agent]] as [$kind, $field, $party]) {
            $this->actingAs($this->admin)->get(route('manager.billing-invites', ['mese' => '2027-02', 'a' => $kind]))->assertOk()->assertSee($party->user->name)->assertSee('da inviare');
            $this->post(route('manager.billing-invites.send'), ['mese' => '2027-02', 'a' => $kind])->assertSessionHasErrors($field);
            $this->post(route('manager.billing-invites.send'), ['mese' => '2027-02', 'a' => $kind, $field => [$party->id]])->assertSessionHasNoErrors();
            Mail::assertSent(BillingInviteMail::class, fn ($m) => $m->hasTo($party->user->email) && str_contains($m->render(), $party->user->name));
        }
        $send = BillingInviteSend::query()->where('area_head_id', $this->head->id)->sole();
        $this->assertStringStartsWith('https://wa.me/393337654321', $this->post(route('manager.billing-invites.whatsapp', $send))->headers->get('Location'));

        // Il back office che lo apre non lo segna come letto; il capoarea sì. L'agente non lo vede.
        $this->get(route('billing-invites.show', $send))->assertOk();
        $this->assertNull($send->fresh()->viewed_at);
        $this->actingAs($this->agent->user)->get(route('billing-invites.show', $send))->assertNotFound();
        $this->actingAs($this->agent->user)->get(route('agent.area'))->assertOk()->assertSee('Nuovo invito a fatturare');
        $this->actingAs($this->dealer->user)->get(route('billing-invites.show', $send))->assertNotFound();
        $this->actingAs($this->head->user)->get(route('areahead.area'))->assertSee('Nuovo invito a fatturare');
        $this->get(route('billing-invites.index'))->assertOk()->assertSee('A te')->assertSee('Ada Agente');
        $this->get(route('billing-invites.show', $send))->assertOk()->assertSee('Gentile Capoarea');
        $this->assertNotNull($send->fresh()->viewed_at);
    }
}
