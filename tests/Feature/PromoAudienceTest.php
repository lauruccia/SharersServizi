<?php

namespace Tests\Feature;

use App\Models\Agent;
use App\Models\Area;
use App\Models\AreaHead;
use App\Models\BusinessLine;
use App\Models\Dealer;
use App\Models\Order;
use App\Models\Promo;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Promo riservate (30/12/2026): chi le vede, chi le ordina, gestione di tante promo. */
class PromoAudienceTest extends TestCase
{
    use RefreshDatabase;

    private User $manager;

    private User $headUser;

    private User $agentUser;

    private User $otherAgentUser;

    private Agent $agent;

    private Dealer $withStore;

    private Dealer $noStore;

    private Dealer $elsewhere;

    protected function setUp(): void
    {
        parent::setUp();
        $this->manager = User::factory()->create(['role' => 'admin']);
        $this->headUser = User::factory()->create(['role' => 'capoarea']);
        $head = AreaHead::query()->create(['user_id' => $this->headUser->id]);
        $this->agentUser = User::factory()->create(['role' => 'agent']);
        $this->agent = Agent::query()->create(['user_id' => $this->agentUser->id, 'area_head_id' => $head->id]);
        $this->otherAgentUser = User::factory()->create(['role' => 'agent']);
        $other = Agent::query()->create(['user_id' => $this->otherAgentUser->id]);
        $this->withStore = $this->dealer('Con Store', ['agent_id' => $this->agent->id, 'has_sharers_store' => true, 'region' => 'Calabria']);
        $this->noStore = $this->dealer('Senza Store', ['agent_id' => $this->agent->id, 'region' => 'Calabria', 'line_optima' => true]);
        $this->elsewhere = $this->dealer('Altrove', ['agent_id' => $other->id, 'region' => 'Lazio']);
    }

    private function dealer(string $name, array $data): Dealer
    {
        return Dealer::query()->create($data + ['user_id' => User::factory()->create(['role' => 'dealer'])->id, 'business_name' => $name, 'registry_completed_at' => now(),
            'operating_address' => 'Via Roma 1', 'municipality' => 'Reggio', 'phone' => '0965123456']);
    }

    private function promo(?array $audience, string $name = 'Riservatissima', array $data = []): Promo
    {
        return Promo::query()->create($data + ['name' => $name, 'price' => 50, 'duration_hours' => 24, 'starts_at' => now()->subMinute(), 'ends_at' => now()->addDay(), 'audience' => $audience]);
    }

    /** @param list<string> $expected */
    private function assertSeenBy(array $expected, ?array $audience): void
    {
        Promo::query()->delete();
        $this->promo($audience);
        $people = ['store' => $this->withStore->user, 'nostore' => $this->noStore->user, 'altrove' => $this->elsewhere->user, 'agente' => $this->agentUser, 'altroagente' => $this->otherAgentUser, 'capoarea' => $this->headUser];
        $seen = [];
        foreach ($people as $key => $user) {
            $html = $this->actingAs($user->fresh())->get('/promo')->assertOk()->getContent();
            if (str_contains($html, 'Riservatissima')) {
                $seen[] = $key;
            }
        }
        $this->assertSame($expected, $seen, json_encode($audience));
    }

    public function test_each_criterion_reaches_only_its_recipients(): void
    {
        $area = Area::query()->create(['name' => 'Jonica']);
        $this->noStore->update(['area_id' => $area->id]);
        $line = BusinessLine::query()->create(['name' => 'Assicurazioni']);
        $this->elsewhere->customLines()->attach($line);
        $rule = fn (string $scope, $v) => ['rules' => [['scope' => $scope, $scope === 'region' ? 'value' : 'id' => $v]]];

        $this->assertSeenBy(['store', 'nostore', 'altrove', 'agente', 'altroagente', 'capoarea'], null);
        $this->assertSeenBy(['agente', 'altroagente'], ['roles' => ['agent']]);
        $this->assertSeenBy(['capoarea'], ['roles' => ['capoarea']]);
        $this->assertSeenBy(['store', 'agente', 'capoarea'], ['store' => 'yes']);
        $this->assertSeenBy(['store'], ['store' => 'yes', 'roles' => ['dealer']]);
        $this->assertSeenBy(['nostore', 'agente', 'capoarea'], ['lines' => ['optima']]);
        $this->assertSeenBy(['altrove', 'altroagente'], ['lines' => [$line->key()]]);
        $this->assertSeenBy(['altrove', 'altroagente'], $rule('region', 'lazio'));
        $this->assertSeenBy(['nostore', 'agente', 'capoarea'], $rule('area', $area->id));
        $this->assertSeenBy(['store', 'nostore', 'agente', 'capoarea'], $rule('area_head', $this->agent->area_head_id));
        $this->assertSeenBy(['altrove', 'altroagente'], $rule('agent', $this->elsewhere->agent_id));
        $this->assertSeenBy(['nostore', 'agente', 'capoarea'], $rule('dealer', $this->noStore->id));
        // Criteri insieme: devono valere tutti. Un destinatario eliminato non apre la promo a tutti.
        $this->assertSeenBy(['store', 'agente', 'capoarea'], ['store' => 'yes'] + $rule('region', 'Calabria'));
        $this->assertSeenBy([], $rule('dealer', 99999));
    }

    public function test_agent_of_the_other_products_and_agents_without_dealers_are_reached(): void
    {
        $this->withStore->update(['products_agent_mode' => 'other', 'products_agent_id' => $this->elsewhere->agent_id]);
        $this->assertSeenBy(['store', 'altrove', 'agente', 'altroagente', 'capoarea'], ['rules' => [['scope' => 'agent', 'id' => $this->elsewhere->agent_id]]]);

        $new = User::factory()->create(['role' => 'agent']);
        $agent = Agent::query()->create(['user_id' => $new->id]);
        $this->promo(['roles' => ['agent'], 'rules' => [['scope' => 'agent', 'id' => $agent->id]]], 'Solo per il nuovo');
        $this->actingAs($new)->get('/promo')->assertSee('Solo per il nuovo');
        $this->actingAs($this->agentUser)->get('/promo')->assertDontSee('Solo per il nuovo');
    }

    public function test_reserved_promo_is_hidden_everywhere_and_cannot_be_ordered_by_others(): void
    {
        $promo = $this->promo(['store' => 'yes']);
        $order = fn (User $u, Dealer $d) => $this->actingAs($u->fresh())->post('/ordini/carrello', ['dealer_id' => $d->id, 'promos' => [$promo->id => 1]]);

        $this->actingAs($this->noStore->user)->get('/dealer')->assertDontSee('promo dedicata attiva');
        $this->actingAs($this->noStore->user)->get('/dealer?scheda=promo')->assertDontSee('Riservatissima');
        $this->actingAs($this->noStore->user)->get('/ordini/nuovo')->assertDontSee('Riservatissima');
        $order($this->noStore->user, $this->noStore)->assertSessionHasErrors('order');
        $order($this->agentUser, $this->noStore)->assertSessionHasErrors('order');
        $order($this->manager, $this->noStore)->assertSessionHasErrors('order');
        $this->get('/ordini/cassa')->assertRedirect();

        $this->actingAs($this->agentUser)->get('/ordini/nuovo?dealer='.$this->noStore->id)->assertDontSee('Riservatissima')->assertSee('per altri tuoi dealer');
        $this->actingAs($this->agentUser)->get('/ordini/nuovo?dealer='.$this->withStore->id)->assertSee('Riservatissima');
        $this->actingAs($this->withStore->user)->get('/dealer')->assertSee('promo dedicata attiva');
        $order($this->withStore->user, $this->withStore)->assertSessionHasNoErrors()->assertRedirect('/ordini/cassa');

        // Destinatari cambiati mentre è già nel carrello: alla cassa si ferma.
        $promo->update(['audience' => ['rules' => [['scope' => 'dealer', 'id' => $this->elsewhere->id]]]]);
        $this->get('/ordini/cassa')->assertRedirect()->assertSessionHasErrors('order');
        $this->assertSame(0, Order::query()->count());
    }

    public function test_agent_only_promo_is_ordered_by_the_agent_and_not_by_the_dealer(): void
    {
        $promo = $this->promo(['roles' => ['agent']]);
        $cart = ['dealer_id' => $this->noStore->id, 'promos' => [$promo->id => 2]];
        $this->actingAs($this->agentUser)->post('/ordini/carrello', $cart)->assertSessionHasNoErrors();
        $this->actingAs($this->noStore->user)->post('/ordini/carrello', $cart)->assertSessionHasErrors('order');
    }

    public function test_manager_publishes_and_edits_a_reserved_promo(): void
    {
        $base = ['name' => 'TV', 'price' => 199, 'duration_hours' => 48, 'category' => ' Elettronica  casa '];
        $this->actingAs($this->manager)->get('/manager/promo/nuova')->assertOk()->assertSee('Chi la vede')->assertSee('Con Store');
        $this->post('/manager/promo', $base + ['audience' => ['roles' => ['dealer', 'agent'], 'scope' => 'some', 'store' => 'yes', 'assign' => ['region' => ['Calabria'], 'dealer' => [(string) $this->withStore->id]]]])->assertSessionHasNoErrors();
        $promo = Promo::query()->sole();
        $this->assertEquals(['roles' => ['dealer', 'agent'], 'store' => 'yes', 'rules' => [['scope' => 'region', 'value' => 'Calabria'], ['scope' => 'dealer', 'id' => $this->withStore->id]]], $promo->audience);
        $this->assertSame('Elettronica casa', $promo->category);

        $this->get('/manager/promo')->assertOk()->assertSee('Solo dealer e agenti')->assertSee('Con store')->assertSee('Regione: Calabria')->assertSee('1 dealer · 1 agente');
        $this->get("/manager/promo/{$promo->id}/modifica")->assertOk()->assertSee('Salva le modifiche');
        $ends = $promo->ends_at;
        $this->post("/manager/promo/{$promo->id}", ['name' => 'TV 43', 'price' => 189, 'extend_hours' => 24, 'audience' => ['roles' => ['dealer', 'agent', 'capoarea'], 'scope' => 'all', 'store' => 'yes']])->assertSessionHasNoErrors();
        $promo->refresh();
        $this->assertNull($promo->audience);
        $this->assertSame('TV 43', $promo->name);
        $this->assertTrue($promo->ends_at->equalTo($ends->addDay()));
        $this->assertSame('Offerta 72h', $promo->label());
    }

    public function test_an_unfinished_choice_never_becomes_a_promo_for_everyone(): void
    {
        $base = ['name' => 'TV', 'price' => 199, 'duration_hours' => 48];
        $this->actingAs($this->manager)->post('/manager/promo', $base + ['audience' => ['roles' => ['dealer'], 'scope' => 'some']])->assertSessionHasErrors('audience.scope');
        $this->post('/manager/promo', $base + ['audience' => ['scope' => 'all']])->assertSessionHasErrors('audience.roles');
        $this->post('/manager/promo', $base + ['audience' => ['roles' => ['dealer'], 'scope' => 'some', 'assign' => ['all' => ['1']]]])->assertSessionHasErrors();
        $this->assertSame(0, Promo::query()->count());
    }

    public function test_reach_preview_counts_people(): void
    {
        $this->actingAs($this->manager)->postJson('/manager/promo/destinatari/anteprima', ['audience' => ['roles' => ['dealer', 'agent', 'capoarea'], 'scope' => 'some', 'store' => 'yes']])
            ->assertOk()->assertJson(['dealer' => 1, 'agent' => 1, 'capoarea' => 1, 'names' => ['Con Store']]);
        $this->actingAs($this->agentUser)->postJson('/manager/promo/destinatari/anteprima')->assertForbidden();
    }

    public function test_many_promos_have_search_filters_pages_and_bulk_actions(): void
    {
        foreach (range(1, 30) as $i) {
            $this->promo($i % 2 ? null : ['store' => 'yes'], sprintf('Articolo %02d', $i), ['category' => $i <= 10 ? 'Smartphone' : 'Casa', 'price' => 100 - $i, 'ends_at' => now()->addHours($i)]);
        }
        $this->actingAs($this->manager)->get('/manager/promo')->assertSee('Articolo 25')->assertDontSee('Articolo 26');
        $this->get('/manager/promo?page=2')->assertSee('Articolo 26')->assertDontSee('Articolo 25');
        $this->get('/manager/promo?categoria=Smartphone&destinatari=store')->assertSee('Articolo 02')->assertDontSee('Articolo 03')->assertDontSee('Articolo 12');
        $this->get('/manager/promo?q=articolo+07')->assertSee('Articolo 07')->assertDontSee('Articolo 08');

        $this->actingAs($this->withStore->user)->get('/promo')->assertSee('30 promo per te')->assertSee('Articolo 24')->assertDontSee('Articolo 25');
        $this->get('/promo?categoria=Smartphone&ordina=prezzo')->assertSeeInOrder(['Articolo 10', 'Articolo 01'])->assertDontSee('Articolo 11');
        $this->get('/dealer?scheda=promo&q=casa&page=1')->assertOk()->assertSee('Articolo 11')->assertDontSee('Articolo 02');

        $ids = Promo::query()->orderBy('id')->limit(2)->pluck('id');
        $this->actingAs($this->manager)->post('/manager/promo/azioni', ['ids' => $ids->implode(','), 'azione' => 'destinatari'])->assertRedirect(route('manager.promos.audience', ['ids' => $ids->implode(',')]));
        $this->get(route('manager.promos.audience', ['ids' => $ids->implode(',')]))->assertOk()->assertSee('Destinatari di 2 promo');
        $this->post('/manager/promo/destinatari', ['ids' => $ids->implode(','), 'audience' => ['roles' => ['agent'], 'scope' => 'all']])->assertSessionHasNoErrors();
        $this->assertSame(2, Promo::query()->get()->where('audience', ['roles' => ['agent']])->count());

        $this->post('/manager/promo/azioni', ['ids' => $ids->implode(','), 'azione' => 'prolunga'])->assertSessionHasErrors('ore');
        $this->post('/manager/promo/azioni', ['ids' => $ids->implode(','), 'azione' => 'chiudi'])->assertSessionHasNoErrors();
        $this->assertSame(28, Promo::query()->active()->count());
        $this->travel(1)->minutes();
        $this->get('/manager/promo?stato=scadute')->assertSee('Articolo 01')->assertSee('Ripubblica')->assertDontSee('Articolo 03');
        $this->post('/manager/promo/azioni', ['ids' => $ids->implode(','), 'azione' => 'ripubblica', 'ore' => 72])->assertSessionHasNoErrors();
        $this->assertSame(['roles' => ['agent']], Promo::query()->latest('id')->first()->audience);
        $this->assertSame(32, Promo::query()->count());
    }
}
