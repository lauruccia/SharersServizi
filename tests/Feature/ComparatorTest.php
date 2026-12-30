<?php

namespace Tests\Feature;

use App\Models\ActivityLog;
use App\Models\Agent;
use App\Models\BillComparison;
use App\Models\ContractRequest;
use App\Models\Dealer;
use App\Models\User;
use App\Services\BillComparator;
use App\Services\ComparatorRates;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** Comparatore bollette nel portale (30/12/2026): prezzi modificabili, confronti salvati, passaggio al contratto. */
class ComparatorTest extends TestCase
{
    use RefreshDatabase;

    private User $manager;

    private User $agentUser;

    private User $dealerUser;

    private Dealer $dealer;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-12-30 10:00:00');
        $this->manager = User::factory()->create(['role' => 'admin']);
        $this->agentUser = User::factory()->create(['role' => 'agent']);
        $agent = Agent::query()->create(['user_id' => $this->agentUser->id]);
        $this->dealerUser = User::factory()->create(['role' => 'dealer']);
        $this->dealer = Dealer::query()->create(['user_id' => $this->dealerUser->id, 'agent_id' => $agent->id, 'business_name' => 'Negozio Uno', 'registry_completed_at' => now()]);
    }

    /** L'esempio del file del cliente: luce 200 kWh, gas 50 Smc, due SIM, fibra 29,90 + 3,00. */
    private function inputs(array $over = []): array
    {
        return array_replace_recursive([
            'seg' => 'priv',
            'luce' => ['mode' => 'm', 'month' => '2026-11', 'pick' => null, 'bills' => [['name' => '', 'cons' => 200, 'qc' => 52, 'qf' => 12]]],
            'gas' => ['mode' => 'm', 'month' => '2026-11', 'pick' => null, 'bills' => [['name' => '', 'cons' => 50, 'qc' => 58, 'qf' => 16.5]]],
            'sim' => ['n' => 2, 'fees' => [9.99, 7.99]],
            'net' => ['mode' => 'm', 'type' => 'consumo', 'c1' => 29.9, 'c2' => null, 'voc' => null, 'mod' => 3],
        ], $over);
    }

    private function save(User $user, array $extra = [], array $inputs = []): BillComparison
    {
        $this->actingAs($user)->post(route('comparator.store'), ['payload' => json_encode($this->inputs($inputs))] + $extra)->assertSessionHasNoErrors();

        return BillComparison::query()->latest('id')->firstOrFail();
    }

    public function test_formulas_match_the_client_file(): void
    {
        $r = BillComparator::calculate($this->inputs(), ComparatorRates::current());
        $rows = collect($r['rows'])->keyBy('key');
        // Luce Mista consigliata: 100 × (0,24885 + 0,066) + 100 × 0,23 + 9 = 63,485
        $this->assertSame('Luce Mista', $rows['luce']['offer']);
        $this->assertEqualsWithDelta(63.485, $rows['luce']['new'], 0.00001);
        // Gas: 50 × (0,964699 + 0,20) + 8,70 = 66,93495
        $this->assertEqualsWithDelta(66.93495, $rows['gas']['new'], 0.00001);
        $this->assertEqualsWithDelta(17.98, $rows['sim']['save'], 0.00001);
        $this->assertEqualsWithDelta(13.0, $rows['fibra']['save'], 0.00001);
        $this->assertEqualsWithDelta(0.515 + 7.56505 + 17.98 + 13, $r['month'], 0.00001);

        // Condominio bimestrale con due bollette: media dei due mesi, importi riportati al mese.
        $r = BillComparator::calculate($this->inputs(['seg' => 'cond', 'gas' => ['bills' => [['cons' => null]]],
            'luce' => ['mode' => 'b', 'month' => '2026-10', 'bills' => [['name' => 'Scala A'], ['name' => '', 'cons' => 100, 'qc' => null, 'qf' => null]]]]), ComparatorRates::current());
        $this->assertCount(2, $r['rows']);
        $this->assertSame('Bolletta 1 · Scala A', $r['rows'][0]['label']);
        $this->assertSame('Ottobre – Novembre 2026', $r['rows'][0]['detail']['period']);
        $this->assertEqualsWithDelta((200 * (0.237425 + 0.0165 + 0.0275 + 0.0055) + 30) / 2, $r['rows'][0]['new'], 0.00001);
        $this->assertNull($r['rows'][1]['save']);
    }

    public function test_only_back_office_updates_prices_and_comparator_uses_them(): void
    {
        $this->actingAs($this->agentUser)->get(route('manager.comparator'))->assertForbidden();
        $this->assertFalse(ComparatorRates::outdated());

        $this->travelTo('2027-01-04 10:00:00');
        $this->assertTrue(ComparatorRates::outdated());
        $page = $this->actingAs($this->manager)->get(route('manager.comparator'))->assertOk()->assertSee('Manca il PUN o il PSV di dicembre 2026');
        $page->assertSee('name="pun[2026-12]"', false);

        $form = ['pun' => [], 'psv' => []];
        foreach (ComparatorRates::current()['pun'] as $m => $v) {
            $form['pun'][$m] = str_replace('.', ',', (string) $v);
            $form['psv'][$m] = (string) ComparatorRates::current()['psv'][$m];
        }
        $this->post(route('manager.comparator.indexes'), array_replace_recursive($form, ['pun' => ['2026-12' => '250,5'], 'psv' => ['2026-12' => '0,98']]))->assertSessionHasErrors('pun.2026-12');
        $this->post(route('manager.comparator.indexes'), array_replace_recursive($form, ['pun' => ['2026-12' => '0,2505'], 'psv' => ['2026-12' => '0,98']]))->assertSessionHasNoErrors();
        $this->assertFalse(ComparatorRates::outdated());
        $this->assertSame(0.2505, ComparatorRates::current()['pun']['2026-12']);
        $this->assertSame(0.24885, ComparatorRates::current()['pun']['2026-11']);

        $values = collect(ComparatorRates::current()['values'])->map(fn ($v) => str_replace('.', ',', (string) $v))->all();
        $this->post(route('manager.comparator.values'), ['valid_from' => '2027-01-01', 'values' => ['priv_gas_spread' => '0,30'] + $values])->assertSessionHasNoErrors();
        $this->assertEquals(['priv_gas_spread' => ['before' => 0.2, 'after' => 0.3]], ActivityLog::query()->where('action', 'comparator.values_updated')->firstOrFail()->data['changed']);
        $c = $this->save($this->dealerUser, [], ['gas' => ['month' => '2026-12']]);
        $this->assertEqualsWithDelta(50 * (0.98 + 0.30) + 8.7, collect($c->result['rows'])->firstWhere('key', 'gas')['new'], 0.00001);
        $this->get(route('tools.comparatore'))->assertSee('Offerta valida dal 1 gennaio 2027')->assertSee('aggiornati a dicembre 2026');
    }

    public function test_agent_sees_the_button_and_the_menu(): void
    {
        $html = $this->actingAs($this->agentUser)->get(route('agent.area'))->assertOk()->getContent();
        $this->assertSame(2, substr_count($html, 'href="'.route('tools.comparatore').'"')); // testata e menu
        $this->get(route('agent.area', ['scheda' => 'promo']))->assertSee('Comparatore bollette');
        $this->get(route('tools.comparatore'))->assertOk()->assertSee('Confronti salvati')->assertDontSee('PUN, PSV e tariffe')->assertSee('Per quale dealer')->assertSee('Negozio Uno');
    }

    public function test_saved_comparisons_follow_the_hierarchy(): void
    {
        $mine = $this->save($this->dealerUser, ['customer_name' => 'Mario Rossi', 'customer_phone' => '333 1234567']);
        $this->assertSame($this->dealer->id, $mine->dealer_id);
        $this->get(route('comparator.show', $mine))->assertOk()->assertSee('333 1234567')->assertSee('Passa al contratto')->assertSee('wa.me/393331234567');
        $this->get(route('comparator.print', $mine))->assertOk()->assertSee('Mario Rossi')->assertSee('Negozio Uno');

        // L'agente lo vede ma senza il telefono del cliente e senza poterlo eliminare.
        $this->actingAs($this->agentUser)->get(route('comparator.show', $mine))->assertOk()->assertDontSee('1234567')->assertDontSee('Elimina il confronto');
        $this->post(route('comparator.destroy', $mine))->assertForbidden();
        $this->actingAs($this->manager)->get(route('comparator.saved', ['q' => 'rossi']))->assertOk()->assertSee('Mario Rossi')->assertSee('1 risultato');

        $otherUser = User::factory()->create(['role' => 'dealer']);
        $other = Dealer::query()->create(['user_id' => $otherUser->id, 'business_name' => 'Altro Negozio', 'registry_completed_at' => now()]);
        $this->actingAs($otherUser)->get(route('comparator.show', $mine))->assertNotFound();
        $this->get(route('tools.comparatore', ['da' => $mine->id]))->assertNotFound();
        $this->get(route('comparator.saved'))->assertDontSee('Mario Rossi');

        // Confronto dell'agente: privato finché non sceglie un dealer, e solo tra i suoi.
        $private = $this->save($this->agentUser);
        $this->actingAs($this->dealerUser)->get(route('comparator.show', $private))->assertNotFound();
        $shared = $this->save($this->agentUser, ['dealer_id' => $this->dealer->id]);
        $this->actingAs($this->dealerUser)->get(route('comparator.show', $shared))->assertOk()->assertSee('Passa al contratto');
        $this->actingAs($this->agentUser)->post(route('comparator.store'), ['payload' => json_encode($this->inputs()), 'dealer_id' => $other->id])->assertSessionHasErrors('dealer_id');

        $this->actingAs($this->dealerUser)->post(route('comparator.destroy', $mine))->assertRedirect(route('comparator.saved'));
        $this->assertModelMissing($mine);
    }

    public function test_bad_data_is_refused(): void
    {
        $this->actingAs($this->dealerUser);
        foreach ([['seg' => 'x'], ['luce' => ['month' => '2030-01']], ['luce' => ['bills' => [['cons' => -5]]]], ['sim' => ['n' => 9]],
            ['luce' => ['bills' => [['cons' => null]]], 'gas' => ['bills' => [['cons' => null]]], 'sim' => ['n' => 0], 'net' => ['mode' => 'n']]] as $bad) {
            $this->post(route('comparator.store'), ['payload' => json_encode($this->inputs($bad))])->assertSessionHasErrors('payload');
        }
        $this->post(route('comparator.store'), ['payload' => '"testo"'])->assertSessionHasErrors('payload');
        $this->assertSame(0, BillComparison::query()->count());
    }

    public function test_contract_form_starts_from_the_comparison(): void
    {
        $c = $this->save($this->dealerUser, ['customer_name' => 'Mario Rossi', 'customer_phone' => '3331234567']);
        $html = $this->get(route('contracts.create', ['confronto' => $c->id]))->assertOk()->assertSee('value="Mario Rossi"', false)->assertSee('value="3331234567"', false)->getContent();
        foreach (['luce', 'gas', 'sim', 'fibra'] as $s) {
            $this->assertMatchesRegularExpression('/name="services\[\]" value="'.$s.'"\s+checked/', $html);
        }
        // Un confronto altrui non precompila nulla.
        $otherUser = User::factory()->create(['role' => 'dealer']);
        Dealer::query()->create(['user_id' => $otherUser->id, 'business_name' => 'Altro', 'registry_completed_at' => now()]);
        $this->actingAs($otherUser)->get(route('contracts.create', ['confronto' => $c->id]))->assertOk()->assertDontSee('Mario Rossi');

        // L'invio della pratica collega il confronto al contratto.
        Mail::fake();
        Storage::fake('local');
        $this->actingAs($this->dealerUser)->post(route('contracts.store'), [
            'confronto' => $c->id, 'kind' => 'consumer', 'customer_name' => 'Mario Rossi', 'phone' => '3331234567', 'email' => 'mario@example.com', 'services' => ['luce'], 'type_luce' => 'Switch',
            'payment' => 'bollettino', 'identity_document' => 'carta_identita', 'call_day' => '2027-01-11', 'call_time' => '10:00', 'informed' => '1', 'authorized' => '1',
            'documents' => ['identita' => [UploadedFile::fake()->image('ci.jpg')], 'fattura_luce' => [UploadedFile::fake()->create('luce.pdf', 50, 'application/pdf')]],
        ])->assertSessionHasNoErrors();
        $this->assertSame(ContractRequest::query()->sole()->id, $c->fresh()->contract_request_id);
        $this->actingAs($this->dealerUser)->get(route('comparator.show', $c))->assertOk()->assertSee('Contratto inviato')->assertDontSee('Passa al contratto');
    }
}
