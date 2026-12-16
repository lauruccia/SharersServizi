<?php

namespace Tests\Feature;

use App\Models\Agent;
use App\Models\AreaHead;
use App\Models\Dealer;
use App\Models\ProductionRow;
use App\Models\Target;
use App\Models\User;
use App\Services\TierProgress;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Avanzamento verso lo scaglione successivo per dealer, agenti, capoarea e back office (16/12/2026). */
class TierProgressTest extends TestCase
{
    use RefreshDatabase;

    private array $n;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(now()->setDate(2026, 11, 20));
        $headUser = User::factory()->create(['role' => 'capoarea']);
        $head = AreaHead::query()->create(['user_id' => $headUser->id]);
        $agentUser = User::factory()->create(['role' => 'agent', 'name' => 'Agente Uno']);
        $agent = Agent::query()->create(['user_id' => $agentUser->id, 'area_head_id' => $head->id]);
        $dealerUser = User::factory()->create(['role' => 'dealer']);
        $mine = Dealer::query()->create(['user_id' => $dealerUser->id, 'agent_id' => $agent->id, 'business_name' => 'Negozio Mio']);
        $other = Dealer::query()->create(['business_name' => 'Negozio Altrui']);
        $this->row($mine, 'C1', ['sims_sold' => 3]);
        $this->row($other, 'C2', ['sims_sold' => 24]);
        $this->n = compact('headUser', 'agent', 'agentUser', 'dealerUser', 'mine', 'other');
    }

    private function row(Dealer $d, string $id, array $attrs): void
    {
        ProductionRow::query()->create($attrs + ['dealer_id' => $d->id, 'contract_id' => $id, 'external_dealer_id' => (string) $d->id, 'service_raw' => 'MOBILE_C',
            'service_type' => 'sim', 'outcome' => 'active', 'is_consumer' => true, 'sims_portability' => 0, 'offer_code' => 'S_MOB',
            'signed_at' => '2026-11-05', 'signed_month' => '2026-11-01']);
    }

    public function test_progress_shows_missing_pieces_and_extra_money(): void
    {
        $lines = (new TierProgress)->dealers(User::factory()->create(['role' => 'admin']), now());

        $sim = $lines->first(fn ($l) => $l['dealer']->is($this->n['mine']) && str_contains($l['label'], 'SIM 4,95'));
        $this->assertSame('SIM 4,95 + SIM 6,95', $sim['label']); // contano insieme: una riga sola
        $this->assertSame(3, $sim['done']);
        $this->assertSame(2.0, $sim['current']);
        $this->assertSame(7.0, $sim['next']);
        $this->assertSame(2, $sim['missing']);
        $this->assertSame(1500, $sim['extra']); // 3 SIM × (7 − 2) €

        $other = $lines->first(fn ($l) => $l['dealer']->is($this->n['other']) && str_contains($l['label'], 'SIM'));
        $this->assertSame(1, $other['missing']); // 24 → 25
        $this->assertSame(2 * 24 * 100, $other['extra']); // 24 × (12 − 10) €

        $fibra = $lines->first(fn ($l) => $l['dealer']->is($this->n['mine']) && $l['label'] === 'Fibra');
        $this->assertSame([0, 1, null], [$fibra['done'], $fibra['missing'], $fibra['current']]);

        // I più vicini: prima chi ha meno pezzi mancanti, esclusi quelli a zero pezzi.
        $closest = TierProgress::closest($lines);
        $this->assertTrue($closest->first()['dealer']->is($this->n['other']));
        $this->assertFalse($closest->contains(fn ($l) => $l['done'] === 0));
    }

    public function test_each_role_sees_only_below_and_agent_bands(): void
    {
        Target::query()->create(['month' => '2026-11-01', 'agent_id' => $this->n['agent']->id, 'productive_dealers' => 1, 'sim' => 20, 'luce_gas' => 2, 'fibra' => 1]);

        $this->actingAs($this->n['dealerUser'])->get(route('progress.index'))->assertOk()
            ->assertSee('I tuoi scaglioni')->assertDontSee('Negozio Altrui')->assertDontSee('Agente Uno');

        // Agente: 3 SIM su 20 = 15% → fascia base; all'80% servono 16 SIM, ne mancano 13.
        $res = $this->actingAs($this->n['agentUser'])->get(route('progress.index'))->assertOk()
            ->assertSee('Le tue fasce')->assertSee('Negozio Mio')->assertDontSee('Negozio Altrui');
        $sim = collect($res->viewData('agentRows')->first()['res']['progress'])->firstWhere('key', 'sim');
        $this->assertSame([3, 13, 80.0], [$sim['done'], $sim['missing'], $sim['next']['from']]);
        $this->assertSame(300, $sim['extra']); // 3 SIM × 1 €

        $this->actingAs($this->n['headUser'])->get(route('progress.index'))->assertOk()->assertSee('Agente Uno')->assertDontSee('Negozio Altrui');
        $this->actingAs(User::factory()->create(['role' => 'admin']))->get(route('progress.index', ['vicini' => 1]))->assertOk()
            ->assertSee('Negozio Altrui')->assertSee('Negozio Mio');

        // Home di agente e capoarea: i dealer vicini allo scaglione.
        $this->actingAs($this->n['agentUser'])->get(route('agent.area'))->assertOk()->assertSee('Vicini allo scaglione successivo')->assertSee('mancano 2 pezzi');
        $this->actingAs($this->n['dealerUser'])->get(route('dealer.area'))->assertOk()->assertSee('Tutti i tuoi scaglioni');
    }

    public function test_detail_per_item_sentence_filters_and_losses(): void
    {
        // 3 SIM 4,95 + 1 SIM 6,95 con portabilità: contano insieme (4), alla 5ª si passa da 2 a 7 € a pezzo.
        $this->row($this->n['mine'], 'C3', ['sims_sold' => 1, 'sims_portability' => 1, 'offer_code' => 'SMOB_5G_DE_0926']);
        $admin = User::factory()->create(['role' => 'admin']);
        $sim = (new TierProgress)->dealers($admin, now())->first(fn ($l) => $l['dealer']->is($this->n['mine']) && $l['category'] === 'sim');

        $parts = collect($sim['parts'])->keyBy('label');
        $this->assertSame([3, 0], [$parts['SIM 4,95']['qty'], $parts['SIM 4,95']['mnp']]);
        $this->assertSame([1, 1], [$parts['SIM 6,95']['qty'], $parts['SIM 6,95']['mnp']]);
        $this->assertSame(1, $sim['missing']);
        $this->assertSame($sim['extra'], $parts->sum('up'));
        $this->assertSame(700, $sim['new_value']); // la 5ª SIM a 7 €
        $this->assertSame($sim['extra'] + 700, $sim['gain']);

        $text = TierProgress::explain($sim);
        $this->assertStringContainsString('Hai fatto 4 SIM e prendi 2,00 € per SIM 4,95, 7,00 € per SIM 6,95', $text);
        $this->assertStringContainsString('Se ne fai 1 in più (arrivi a 5) passi a 7,00 € per SIM 4,95, 9,00 € per SIM 6,95', $text);
        $this->assertStringContainsString('su quelle già fatte, più 7,00 € per la nuova: in tutto +26,00 €', $text);

        // Back office: sezione "Cosa stanno perdendo" e filtri (dealer, voce, stato) con calcolo completo.
        $res = $this->actingAs($admin)->get(route('progress.index', ['dealer' => $this->n['mine']->id, 'voce' => 'sim', 'calcoli' => 1]))->assertOk()
            ->assertSee('Cosa stanno perdendo i dealer')->assertSee('Calcolo completo')->assertSee('di cui 1 in portabilità');
        $loss = $res->viewData('losses')->first();
        $this->assertSame(['SIM' => 4], $loss['done']);
        $this->assertSame(['SIM' => 1], $loss['missing']);
        $this->assertSame($sim['gain'], $loss['gain']);
        $this->assertSame(1, $res->viewData('dealers')->total());

        $this->actingAs($admin)->get(route('progress.index', ['stato' => 'zero', 'voce' => 'fibra']))->assertOk()->assertSee('Nessun pezzo nel mese');

        // Agente e dealer vedono il dettaglio ma non la sezione del back office.
        $this->actingAs($this->n['agentUser'])->get(route('progress.index'))->assertOk()->assertSee('Calcolo completo')->assertDontSee('Cosa stanno perdendo');
        $this->actingAs($this->n['dealerUser'])->get(route('progress.index'))->assertOk()->assertSee('Hai fatto 4 SIM');
    }
}
