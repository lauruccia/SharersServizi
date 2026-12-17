<?php

namespace Tests\Feature;

use App\Mail\BillingInviteMail;
use App\Models\Agent;
use App\Models\BillingInviteSend;
use App\Models\CommissionAdjustment;
use App\Models\Dealer;
use App\Models\ProductionRow;
use App\Models\User;
use App\Services\BillingCalculator;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/** Invio degli inviti a fatturare ai dealer (16/12/2026): mese, controllo, Invia; area riservata, email e WhatsApp. */
class BillingInviteSendTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private Dealer $dealer;

    private Dealer $other;

    private Carbon $month;

    protected function setUp(): void
    {
        parent::setUp();
        $this->month = Carbon::create(2026, 11, 1);
        $this->admin = User::factory()->create(['role' => 'admin']);
        $agent = Agent::query()->create(['user_id' => User::factory()->create(['role' => 'agent', 'name' => 'Mario Agente'])->id]);
        $this->dealer = Dealer::query()->create([
            'user_id' => User::factory()->create(['role' => 'dealer', 'email' => 'login@example.com'])->id, 'agent_id' => $agent->id,
            'business_name' => '4 Tacche', 'email' => 'negozio@example.com', 'legal_rep_mobile' => '333 123 4567',
            'vat_number' => '01234567890', 'billing_regime' => 'ritenuta_ridotta',
        ]);
        $this->other = Dealer::query()->create(['user_id' => User::factory()->create(['role' => 'dealer'])->id, 'business_name' => 'Altro negozio']);

        // Piano per tutti da novembre 2026: 10 € a SIM.
        $this->actingAs($this->admin)->post(route('manager.pay-plans.store'), [
            'kind' => 'dealer', 'name' => 'Piano prova', 'active' => 1, 'valid_from' => '2026-11',
            'items' => [['label' => 'SIM', 'category' => 'sim', 'services' => ['sim'], 'unit' => 'sim', 'tiers' => [['min_qty' => 1, 'amount' => 10]]]],
            'assign' => ['all' => 1],
        ])->assertSessionHasNoErrors();

        foreach ([['C100', 2, 'ROSSI MARIO'], ['C101', 1, 'BIANCHI ANNA']] as [$id, $sims, $customer]) {
            ProductionRow::query()->create(['dealer_id' => $this->dealer->id, 'contract_id' => $id, 'external_dealer_id' => 'X', 'customer_name' => $customer,
                'service_raw' => 'MOBILE_C', 'service_type' => 'sim', 'outcome' => 'active', 'is_consumer' => true,
                'signed_at' => '2026-11-10', 'signed_month' => '2026-11-01', 'sims_sold' => $sims, 'sims_portability' => 0]);
        }
        CommissionAdjustment::query()->create(['dealer_id' => $this->dealer->id, 'month' => '2026-11-01', 'amount_cents' => -500, 'note' => 'Mancata attivazione fibra']);
    }

    public function test_regimes_change_vat_and_withholding(): void
    {
        $this->assertSame(['taxable' => 10000, 'vat' => 2200, 'document_total' => 12200, 'withholding' => 0, 'net' => 12200], BillingCalculator::invoice(10000, 'standard'));
        $this->assertSame(460, BillingCalculator::invoice(10000, 'ritenuta_ridotta')['withholding']);
        $this->assertSame(1150, BillingCalculator::invoice(10000, 'ritenuta_ordinaria')['withholding']);
        $this->assertSame(['taxable' => 10000, 'vat' => 0, 'document_total' => 10000, 'withholding' => 0, 'net' => 10000], BillingCalculator::invoice(10000, 'forfettario'));
        $this->assertStringContainsString('marca da bollo', implode(' ', BillingCalculator::invoiceNotes('forfettario', 10000)));
        $this->assertStringNotContainsString('marca da bollo', implode(' ', BillingCalculator::invoiceNotes('forfettario', 5000)));
    }

    public function test_admin_checks_the_month_and_the_preview_shows_contracts_like_optima(): void
    {
        // Dalla pagina Produzione si arriva all'invio del mese.
        $this->actingAs($this->admin)->get(route('production.index', ['period' => 'month', 'month' => '2026-11']))->assertOk()
            ->assertSee('Invia ai dealer')->assertSee(route('manager.billing-invites', ['mese' => '2026-11']), false);
        $this->actingAs($this->admin)->get(route('manager.billing-invites', ['mese' => '2026-11']))->assertOk()
            ->assertSee('4 Tacche')->assertSee('25,00 €')->assertSee('29,35 €')->assertSee('da inviare')->assertSee('+393331234567');

        // 3 SIM × 10 € − 5 € di rettifica = 25 €; IVA 5,50 €; ritenuta 23% sul 20% = 1,15 €.
        $this->actingAs($this->admin)->get(route('invites.dealer', [$this->dealer, '2026-11']))->assertOk()
            ->assertSee('Layout della fattura da emettere')->assertSee('Dettaglio contratti')
            ->assertSee('C100')->assertSee('ROSSI MARIO')->assertSee('20,00 €')->assertSee('Mancata attivazione fibra')
            ->assertSee('30,50 €')->assertSee('1,15 €')->assertSee('29,35 €')->assertSee('il dealer non l\'ha ancora ricevuto', false);
    }

    public function test_send_saves_a_copy_emails_the_dealer_and_opens_whatsapp(): void
    {
        Mail::fake();
        $this->actingAs($this->admin)->post(route('manager.billing-invites.send'), ['mese' => '2026-11', 'dealers' => [$this->dealer->id]])
            ->assertRedirect(route('manager.billing-invites', ['mese' => '2026-11']))->assertSessionHas('status');

        $send = BillingInviteSend::query()->sole();
        $this->assertSame(2500, $send->taxable_cents);
        $this->assertSame(2935, $send->net_cents);
        $this->assertSame('negozio@example.com', $send->email_to);
        $this->assertNotNull($send->emailed_at);
        Mail::assertSent(BillingInviteMail::class, fn ($m) => $m->hasTo('negozio@example.com') && $m->send->is($send));
        $this->assertStringContainsString('Apri l\'invito a fatturare', (new BillingInviteMail($send->fresh('dealer')))->render());

        // WhatsApp: link wa.me con il messaggio già scritto e il link all'invito.
        $wa = $this->actingAs($this->admin)->post(route('manager.billing-invites.whatsapp', $send));
        $wa->assertRedirect();
        $this->assertStringStartsWith('https://wa.me/393331234567?text=', $wa->headers->get('Location'));
        $this->assertStringContainsString(rawurlencode(route('billing-invites.show', $send)), $wa->headers->get('Location'));
        $this->assertNotNull($send->fresh()->whatsapp_at);

        // I dati cambiano dopo l'invio: la copia del dealer resta quella inviata, la pagina admin chiede di reinviare.
        CommissionAdjustment::query()->create(['dealer_id' => $this->dealer->id, 'month' => '2026-11-01', 'amount_cents' => 1000, 'note' => 'Bonus']);
        $this->actingAs($this->admin)->get(route('manager.billing-invites', ['mese' => '2026-11']))->assertSee('importi cambiati: reinvia');
        $this->actingAs($this->dealer->user)->get(route('billing-invites.show', $send))->assertOk()->assertSee('29,35 €')->assertDontSee('Bonus');

        $this->actingAs($this->admin)->post(route('manager.billing-invites.send'), ['mese' => '2026-11', 'dealers' => [$this->dealer->id]]);
        $send = BillingInviteSend::query()->sole();
        $this->assertSame(2, $send->version);
        $this->assertSame(3500, $send->taxable_cents);
    }

    public function test_dealer_sees_only_sent_invites_and_reading_is_tracked(): void
    {
        Mail::fake();
        // Prima dell'invio il dealer vede il calcolo, segnato come provvisorio (decisione di Laura del 17/12/2026).
        $this->actingAs($this->dealer->user)->get(route('invites.dealer', [$this->dealer, '2026-11']))->assertOk()
            ->assertSee('Calcolo provvisorio')->assertSee('ROSSI MARIO')->assertSee('29,35 €');
        $this->actingAs($this->dealer->user)->get(route('production.dealer', $this->dealer))->assertOk()
            ->assertSee(route('invites.dealer', [$this->dealer, now()->format('Y-m')]), false)->assertSee('Inviti ufficiali ricevuti');
        $this->actingAs($this->dealer->user)->get(route('billing-invites.index'))->assertOk()->assertSee('Non hai ancora ricevuto');

        $this->actingAs($this->admin)->post(route('manager.billing-invites.send'), ['mese' => '2026-11', 'dealers' => [$this->dealer->id]]);
        $send = BillingInviteSend::query()->sole();

        $this->actingAs($this->dealer->user)->get(route('dealer.area'))->assertOk()->assertSee('Nuovo invito a fatturare');
        $this->actingAs($this->dealer->user)->get(route('billing-invites.index'))->assertOk()->assertSee('Novembre 2026')->assertSee('nuovo');
        $this->actingAs($this->dealer->user)->get(route('invites.dealer', [$this->dealer, '2026-11']))->assertOk()
            ->assertSee('apri l\'invito inviato', false)->assertSee(route('billing-invites.show', $send), false);
        $this->actingAs($this->dealer->user)->get(route('billing-invites.show', $send))->assertOk()
            ->assertSee('Gentile Partner')->assertSee('ROSSI MARIO')->assertSee('inviato il');
        $this->assertNotNull($send->fresh()->viewed_at);
        $this->actingAs($this->dealer->user)->get(route('dealer.area'))->assertDontSee('Nuovo invito a fatturare');

        $csv = $this->actingAs($this->dealer->user)->get(route('billing-invites.show', [$send, 'formato' => 'csv']));
        $csv->assertOk();
        $this->assertStringContainsString('"Netto da pagare";;29,35', $csv->streamedContent());

        // Un altro dealer non lo vede; solo il back office invia.
        $this->actingAs($this->other->user)->get(route('billing-invites.show', $send))->assertNotFound();
        $this->actingAs($this->dealer->user)->post(route('manager.billing-invites.send'), ['mese' => '2026-11', 'dealers' => [$this->dealer->id]])->assertForbidden();
        $this->actingAs($this->dealer->user)->get(route('manager.billing-invites'))->assertForbidden();
    }

    public function test_missing_email_and_regime_are_flagged(): void
    {
        Mail::fake();
        $this->dealer->update(['email' => null, 'billing_regime' => null]);
        $this->dealer->user->update(['email' => 'login@example.com']);
        $this->other->update(['email' => null]);
        $this->other->user->forceFill(['email' => 'x@example.com'])->save();

        $this->actingAs($this->admin)->get(route('manager.billing-invites', ['mese' => '2026-11']))->assertOk()
            ->assertSee('da indicare in anagrafica')->assertSee('login@example.com');
        $this->actingAs($this->admin)->get(route('invites.dealer', [$this->dealer, '2026-11']))->assertSee('Regime fiscale non indicato in anagrafica');
        $this->actingAs($this->admin)->post(route('manager.billing-invites.send'), ['mese' => '2026-11', 'dealers' => []])->assertSessionHasErrors('dealers');
    }
}
