<?php

namespace Tests\Feature;

use App\Models\Agent;
use App\Models\AreaHead;
use App\Models\Dealer;
use App\Models\Resource;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class MaterialsTest extends TestCase
{
    use RefreshDatabase;

    private User $manager;

    private User $agentUser;

    private User $dealerUser;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('uploads');
        config(['effepi.hidden_services' => ['sharers', 'rapicom']]);
        $this->manager = User::factory()->create(['role' => 'admin']);
        $this->agentUser = User::factory()->create(['role' => 'agent']);
        $agent = Agent::query()->create(['user_id' => $this->agentUser->id]);
        $this->dealerUser = User::factory()->create(['role' => 'dealer']);
        Dealer::query()->create(['user_id' => $this->dealerUser->id, 'agent_id' => $agent->id, 'business_name' => 'Negozio Uno', 'registry_completed_at' => now()]);
    }

    private function material(array $attrs): Resource
    {
        return Resource::query()->create($attrs + ['kind' => 'moduli', 'url' => 'https://example.com/x', 'audience' => 'all']);
    }

    public function test_page_shows_only_what_each_role_may_see(): void
    {
        $this->material(['title' => 'Locandina Optima', 'kind' => 'grafica', 'operator' => 'optima']);
        $this->material(['title' => 'Listino riservato agenti', 'kind' => 'listini', 'audience' => 'agent']);
        $this->material(['title' => 'Guida solo dealer', 'kind' => 'guide', 'audience' => 'dealer']);
        $this->material(['title' => 'Grafica Rapicom', 'kind' => 'grafica', 'operator' => 'rapicom']);
        $this->material(['title' => 'Modulo ritirato', 'active' => false]);

        $this->actingAs($this->dealerUser)->get('/materiali')->assertOk()
            ->assertSee('Locandina Optima')->assertSee('Guida solo dealer')
            ->assertDontSee('Listino riservato agenti')->assertDontSee('Grafica Rapicom')->assertDontSee('Modulo ritirato');

        $this->actingAs($this->agentUser)->get('/materiali')->assertOk()
            ->assertSee('Listino riservato agenti')->assertDontSee('Guida solo dealer');

        $headUser = User::factory()->create(['role' => 'capoarea']);
        AreaHead::query()->create(['user_id' => $headUser->id]);
        $this->actingAs($headUser)->get('/materiali')->assertOk()->assertSee('Listino riservato agenti');
    }

    public function test_search_and_filters(): void
    {
        $this->material(['title' => 'Modulo recesso', 'description' => 'Per disdire il contratto']);
        $this->material(['title' => 'Locandina Natale', 'kind' => 'grafica', 'operator' => 'optima']);
        $this->material(['title' => 'Video formazione', 'kind' => 'video', 'url' => 'https://youtu.be/dQw4w9WgXcQ']);

        $this->actingAs($this->dealerUser)->get('/materiali?q=disdire')->assertOk()
            ->assertSee('Modulo recesso')->assertDontSee('Locandina Natale');
        $this->actingAs($this->dealerUser)->get('/materiali?tipo=grafica')->assertOk()
            ->assertSee('Locandina Natale')->assertDontSee('Modulo recesso');
        $this->actingAs($this->dealerUser)->get('/materiali?operatore=generali')->assertOk()
            ->assertSee('Modulo recesso')->assertDontSee('Locandina Natale');
        // Anteprima del video YouTube.
        $this->actingAs($this->dealerUser)->get('/materiali?tipo=video')->assertSee('img.youtube.com/vi/dQw4w9WgXcQ', false);
    }

    public function test_download_counts_and_respects_visibility(): void
    {
        $this->actingAs($this->manager)->post('/manager/materiali', [
            'kind' => 'moduli', 'title' => 'Modulo recesso', 'audience' => 'all',
            'files' => [UploadedFile::fake()->create('recesso cliente.pdf', 120, 'application/pdf')],
        ])->assertRedirect()->assertSessionHasNoErrors();
        $file = Resource::query()->firstOrFail();
        $this->assertSame('recesso cliente.pdf', $file->file_name);

        $this->actingAs($this->dealerUser)->get("/materiali/{$file->id}/scarica")->assertOk()
            ->assertHeader('content-disposition', 'attachment; filename=modulo-recesso.pdf');
        $this->assertSame(1, $file->fresh()->downloads);

        $hidden = $this->material(['title' => 'Solo agenti', 'audience' => 'agent']);
        $this->actingAs($this->dealerUser)->get("/materiali/{$hidden->id}/scarica")->assertNotFound();
        $this->actingAs($this->agentUser)->get("/materiali/{$hidden->id}/scarica")->assertRedirect('https://example.com/x');
    }

    public function test_back_office_uploads_many_files_edits_hides_and_reorders(): void
    {
        $this->actingAs($this->manager)->post('/manager/materiali', [
            'kind' => 'grafica', 'operator' => 'optima', 'audience' => 'dealer',
            'files' => [UploadedFile::fake()->image('locandina_natale.jpg'), UploadedFile::fake()->image('vetrofania-negozio.png')],
        ])->assertRedirect()->assertSessionHasNoErrors();

        [$a, $b] = Resource::query()->orderBy('position')->get()->all();
        $this->assertSame('Locandina natale', $a->title);
        $this->assertSame('Vetrofania negozio', $b->title);
        $this->assertSame('dealer', $a->audience);

        $this->actingAs($this->manager)->post("/manager/materiali/{$b->id}/sposta", ['dir' => 'su'])->assertRedirect();
        $this->assertSame([$b->id, $a->id], Resource::query()->orderBy('position')->pluck('id')->all());

        $this->actingAs($this->manager)->post("/manager/materiali/{$a->id}/visibile")->assertRedirect();
        $this->assertFalse($a->fresh()->active);
        $this->actingAs($this->dealerUser)->get('/materiali')->assertDontSee('Locandina natale')->assertSee('Vetrofania negozio');

        $old = $b->file_path;
        $this->actingAs($this->manager)->post("/manager/materiali/{$b->id}", [
            'title' => 'Vetrofania 2027', 'kind' => 'grafica', 'operator' => 'optima', 'audience' => 'all', 'active' => '1', 'featured' => '1',
            'file' => UploadedFile::fake()->image('nuova.png'),
        ])->assertRedirect()->assertSessionHasNoErrors();
        $b->refresh();
        $this->assertSame('Vetrofania 2027', $b->title);
        $this->assertTrue($b->featured);
        Storage::disk('uploads')->assertMissing($old);
        Storage::disk('uploads')->assertExists($b->file_path);

        $this->actingAs($this->manager)->get('/manager/materiali')->assertOk()->assertSee('Vetrofania 2027')->assertSee('Nascosto');
        $this->actingAs($this->dealerUser)->get('/dealer')->assertOk()->assertSee('Vetrofania 2027')->assertSee('Tutti i materiali');
    }

    public function test_title_is_required_for_a_single_link_and_users_cannot_manage(): void
    {
        $this->actingAs($this->manager)->post('/manager/materiali', ['kind' => 'video', 'url' => 'https://youtu.be/dQw4w9WgXcQ'])
            ->assertSessionHasErrors('title');
        $m = $this->material(['title' => 'Qualcosa']);
        $this->actingAs($this->dealerUser)->post("/manager/materiali/{$m->id}", ['title' => 'x', 'kind' => 'moduli', 'audience' => 'all'])->assertForbidden();
        $this->actingAs($this->dealerUser)->post("/manager/materiali/{$m->id}/visibile")->assertForbidden();
    }

    public function test_pdf_preview_is_saved_by_the_back_office_and_shown_to_users(): void
    {
        $this->actingAs($this->manager)->post('/manager/materiali', [
            'kind' => 'listini', 'title' => 'Listino gennaio', 'files' => [UploadedFile::fake()->create('listino.pdf', 200, 'application/pdf')],
        ])->assertSessionHasNoErrors();
        $pdf = Resource::query()->firstOrFail();

        // Senza anteprima salvata la pagina chiede al browser di disegnarla.
        $this->actingAs($this->manager)->get('/manager/materiali')->assertSee('data-pdf-preview', false)->assertSee('data-pdf-save', false);
        $this->actingAs($this->dealerUser)->get('/materiali')->assertSee('data-pdf-preview', false)->assertDontSee('data-pdf-save', false);

        $this->actingAs($this->dealerUser)->post("/manager/materiali/{$pdf->id}/anteprima", ['preview' => UploadedFile::fake()->image('a.jpg')])->assertForbidden();
        $this->actingAs($this->manager)->post("/manager/materiali/{$pdf->id}/anteprima", ['preview' => UploadedFile::fake()->image('a.jpg', 640, 900)])
            ->assertOk()->assertJsonStructure(['url']);
        $pdf->refresh();
        Storage::disk('uploads')->assertExists($pdf->preview_path);

        $this->actingAs($this->dealerUser)->get('/materiali')->assertSee($pdf->previewUrl(), false)->assertDontSee('data-pdf-preview', false);

        // Un nuovo file cancella la vecchia anteprima; eliminando il materiale sparisce tutto.
        $oldPreview = $pdf->preview_path;
        $this->actingAs($this->manager)->post("/manager/materiali/{$pdf->id}", [
            'title' => 'Listino febbraio', 'kind' => 'listini', 'audience' => 'all', 'active' => '1',
            'file' => UploadedFile::fake()->create('listino-2.pdf', 200, 'application/pdf'),
        ])->assertSessionHasNoErrors();
        Storage::disk('uploads')->assertMissing($oldPreview);
        $this->assertNull($pdf->fresh()->preview_path);
    }

    public function test_preview_is_only_for_pdf_files(): void
    {
        $link = $this->material(['title' => 'Un link']);
        $this->actingAs($this->manager)->post("/manager/materiali/{$link->id}/anteprima", ['preview' => UploadedFile::fake()->image('a.jpg')])->assertStatus(422);
    }

    public function test_bulk_actions_on_selected_materials(): void
    {
        $a = $this->material(['title' => 'Uno', 'kind' => 'moduli']);
        $b = $this->material(['title' => 'Due', 'kind' => 'moduli']);
        $c = $this->material(['title' => 'Tre', 'kind' => 'moduli']);
        $ids = "{$a->id},{$b->id}";

        $this->actingAs($this->manager)->post('/manager/materiali/azioni', ['ids' => $ids, 'azione' => 'nascondi'])->assertRedirect()->assertSessionHas('status');
        $this->assertFalse($a->fresh()->active);
        $this->assertTrue($c->fresh()->active);

        $this->actingAs($this->manager)->post('/manager/materiali/azioni', ['ids' => $ids, 'azione' => 'tipo', 'tipo' => 'listini'])->assertRedirect();
        $this->assertSame('listini', $b->fresh()->kind);

        $this->actingAs($this->manager)->post('/manager/materiali/azioni', ['ids' => $ids, 'azione' => 'operatore', 'operatore' => 'optima'])->assertRedirect();
        $this->assertSame('optima', $a->fresh()->operator);
        $this->actingAs($this->manager)->post('/manager/materiali/azioni', ['ids' => (string) $a->id, 'azione' => 'operatore', 'operatore' => 'generale'])->assertRedirect();
        $this->assertNull($a->fresh()->operator);

        $this->actingAs($this->manager)->post('/manager/materiali/azioni', ['ids' => $ids, 'azione' => 'tipo'])->assertSessionHasErrors('tipo');
        $this->actingAs($this->dealerUser)->post('/manager/materiali/azioni', ['ids' => $ids, 'azione' => 'elimina'])->assertForbidden();

        $this->actingAs($this->manager)->post('/manager/materiali/azioni', ['ids' => $ids, 'azione' => 'elimina'])->assertRedirect();
        $this->assertSame([$c->id], Resource::query()->pluck('id')->all());
    }

    public function test_long_lists_are_paged_and_sections_are_short(): void
    {
        foreach (range(1, 30) as $i) {
            $this->material(['title' => sprintf('Modulo numero %02d', $i), 'kind' => 'moduli', 'position' => $i]);
        }
        $this->material(['title' => 'Listino Optima', 'kind' => 'listini', 'operator' => 'optima']);

        // Vista a sezioni: pochi per tipo e il link "Vedi tutti".
        $this->actingAs($this->dealerUser)->get('/materiali')->assertOk()
            ->assertSee('Modulo numero 04')->assertDontSee('Modulo numero 05')->assertSee('Vedi tutti (30)')
            ->assertSee('Tutti gli operatori');
        // Con il tipo scelto: pagine da 24.
        $this->actingAs($this->dealerUser)->get('/materiali?tipo=moduli')->assertSee('Modulo numero 24')->assertDontSee('Modulo numero 25');
        $this->actingAs($this->dealerUser)->get('/materiali?tipo=moduli&page=2')->assertSee('Modulo numero 30');
        // Operatore scelto.
        $this->actingAs($this->dealerUser)->get('/materiali?operatore=optima')->assertSee('Listino Optima')->assertDontSee('Modulo numero 01');

        // Back office: 25 per pagina, filtro dei nascosti.
        $this->actingAs($this->manager)->get('/manager/materiali')->assertOk()->assertSee('Modulo numero 25')->assertDontSee('Modulo numero 26');
        Resource::query()->where('title', 'Modulo numero 01')->update(['active' => false]);
        $this->actingAs($this->manager)->get('/manager/materiali?stato=nascosti')->assertSee('Modulo numero 01')->assertDontSee('Modulo numero 02');
        $this->actingAs($this->manager)->get('/manager/materiali?sezione=faq')->assertOk()->assertSee('Nuova domanda')->assertDontSee('Modulo numero 02');
    }
}
