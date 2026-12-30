<?php

namespace Tests\Feature;

use App\Models\Agent;
use App\Models\AreaHead;
use App\Models\Dealer;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Tests\TestCase;

/** Regime fiscale sui compensi, inviti a fatturare e compensi agenti visti dal capoarea (15/12/2026). */
class BillingInviteTest extends TestCase
{
    use RefreshDatabase;

    private User $headUser;

    private Agent $agent;

    private Agent $otherAgent;

    private Dealer $dealer;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(Carbon::create(2026, 11, 15, 10)); // fisso unico di 1.000 €: da dicembre 2026 è a fasce (AgentFixedTiers)
        $this->headUser = User::factory()->create(['role' => 'capoarea']);
        $head = AreaHead::query()->create(['user_id' => $this->headUser->id]);
        $other = AreaHead::query()->create(['user_id' => User::factory()->create(['role' => 'capoarea'])->id]);
        $this->agent = Agent::query()->create([
            'user_id' => User::factory()->create(['role' => 'agent', 'name' => 'Mario Agente'])->id,
            'area_head_id' => $head->id, 'billing_regime' => 'ritenuta_ridotta',
        ]);
        $this->otherAgent = Agent::query()->create(['user_id' => User::factory()->create(['role' => 'agent'])->id, 'area_head_id' => $other->id]);
        $this->dealer = Dealer::query()->create([
            'user_id' => User::factory()->create(['role' => 'dealer'])->id, 'agent_id' => $this->agent->id,
            'business_name' => 'Negozio Uno', 'email' => 'n@example.com', 'vat_number' => '01234567890', 'billing_regime' => 'forfettario',
        ]);
    }

    public function test_agent_invite_applies_the_billing_regime(): void
    {
        $month = now()->format('Y-m');
        // Fisso 1.000 €: ritenuta 23% sul 20% = 46 €, IVA 220 €, netto 1.174 €.
        $this->actingAs($this->agent->user)->get(route('invites.agent', [$this->agent, $month]))->assertOk()
            ->assertSee('Invito a fatturare')->assertSee('Mario Agente')->assertSee('1.000,00 €')
            ->assertSee('220,00 €')->assertSee('46,00 €')->assertSee('1.174,00 €')->assertSee('Stampa o salva in PDF');

        $this->actingAs($this->agent->user)->get(route('agent.area'))->assertOk()
            ->assertSee('Netto da pagare')->assertSee('1.174,00 €')->assertSee(route('invites.agent', [$this->agent, $month]), false);
    }

    public function test_invite_downloads_as_excel_and_csv(): void
    {
        $url = route('invites.agent', [$this->agent, now()->format('Y-m')]);
        $csv = $this->actingAs($this->agent->user)->get($url.'?formato=csv');
        $csv->assertOk()->assertDownload('invito-a-fatturare-mario-agente-'.now()->format('Y-m').'.csv');
        $text = $csv->streamedContent();
        $this->assertStringContainsString('"Netto da pagare";;1174,00', $text);
        $this->assertStringContainsString('"Ritenuta d\'acconto 23% sul 20%";;-46,00', $text);

        $xlsx = $this->actingAs($this->agent->user)->get($url.'?formato=xlsx');
        $xlsx->assertOk()->assertDownload();
        $path = tempnam(sys_get_temp_dir(), 'inv').'.xlsx';
        file_put_contents($path, $xlsx->streamedContent());
        $ws = IOFactory::load($path)->getActiveSheet();
        $this->assertSame('Invito a fatturare', $ws->getCell('A1')->getValue());
        $this->assertEquals(1174, $ws->getCell('C'.$ws->getHighestRow())->getValue());
    }

    public function test_invites_follow_the_hierarchy(): void
    {
        $month = now()->format('Y-m');
        $this->actingAs($this->headUser)->get(route('invites.agent', [$this->agent, $month]))->assertOk();
        $this->actingAs($this->headUser)->get(route('invites.agent', [$this->otherAgent, $month]))->assertNotFound();
        $this->actingAs($this->agent->user)->get(route('invites.agent', [$this->otherAgent, $month]))->assertNotFound();
        $this->actingAs($this->dealer->user)->get(route('invites.agent', [$this->agent, $month]))->assertNotFound();

        // Il dealer vede il calcolo anche prima dell'invio, segnato come provvisorio (17/12/2026).
        $this->actingAs($this->dealer->user)->get(route('invites.dealer', [$this->dealer, $month]))->assertOk()->assertSee('Calcolo provvisorio');
        $this->actingAs($this->agent->user)->get(route('invites.dealer', [$this->dealer, $month]))->assertOk()
            ->assertSee('Negozio Uno')->assertSee('P.IVA 01234567890')->assertSee('non dovuta');
        $this->actingAs($this->agent->user)->get(route('invites.dealer', [$this->dealer, $month]))->assertOk();
        $this->actingAs($this->otherAgent->user)->get(route('invites.dealer', [$this->dealer, $month]))->assertNotFound();
        $this->actingAs($this->agent->user)->get(route('invites.agent', [$this->agent, '2026-13']))->assertNotFound();
    }

    public function test_area_head_sees_the_compensation_of_his_agents_only(): void
    {
        $this->actingAs($this->headUser)->get(route('areahead.area'))->assertOk()
            ->assertSee('Compensi dei tuoi agenti')->assertSee('Mario Agente')->assertSee('1.000,00 €')
            ->assertSee('Ritenuta d&#039;acconto 23% sul 20%', false);
    }
}
