<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Testate compatte (30/12/2026): la spiegazione sta nella finestra «Come funziona», i comandi restano tutti. */
class CompactHeadersTest extends TestCase
{
    use RefreshDatabase;

    public function test_back_office_pages_keep_explanation_and_commands_in_the_compact_header(): void
    {
        $manager = User::factory()->create(['role' => 'admin']);
        foreach (['/manager/ordini' => 'Segna pagato', '/manager/fatture' => 'DataStipula', '/manager/storni' => 'righe negative', '/manager/target' => 'premio trimestrale',
            '/manager/inviti-a-fatturare' => 'IVA e ritenuta', '/manager/materiali' => 'Nuovo materiale', '/produzione' => 'portabilità', '/materiali' => 'Condividi'] as $url => $text) {
            $this->actingAs($manager)->get($url)->assertOk()->assertSee('data-page-help', false)->assertSee($text);
        }
        $this->actingAs($manager)->get('/manager/ordini')->assertSee('Nuovo ordine per un dealer')->assertSee('Esporta per la fatturazione')->assertSee('name="dal"', false);
        $this->actingAs($manager)->get('/manager/materiali?sezione=faq')->assertOk()->assertDontSee('+ Nuovo materiale');
    }
}
