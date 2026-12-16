<?php

namespace Tests\Feature;

use App\Models\Dealer;
use App\Models\OptimaDealerInvite;
use App\Models\User;
use App\Services\OptimaDealerInviteImporter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Tests\TestCase;

/** Inviti a fatturare di Optima ai dealer: lettura del PDF, import da Excel/CSV, confronto col portale. */
class OptimaInvitesTest extends TestCase
{
    use RefreshDatabase;

    /** Testo come lo estrae il lettore PDF dall'invito Optima (dati inventati). */
    private const PDF_TEXT = "Spett.le Negozio Prova Srl\nOggetto: invito a fatturare-Proforma Fattura \nGentile Partner , \nin riferimento al contratto Retail Partner stipulato con Optima Italia S\t.p.A., in calce il riepilogo \ndettagliato dei compensi da Voi maturati mese Ottobre \t2026 pari a € 197. \nDi seguito l’esempio del layout della fattura da emettere\t. \nID Invito a Fatturare: 28296\nImponibile\t197\nDealer Id Ctr Data StipulaId ClienteRagione Sociale\tBus-Con Tipo Contratto TotaleACtr Note\nNegozio \nProva Srl\n4072169 28/10/2026 1335730 ROSSI \nMARIO\tCONSUMER ADSL_C\t150,00\nNegozio \nProva Srl\n4055043 16/10/2026 762368 BIANCHI SRL\nBUSINESS ENERGIA\t75,00\n\nDealer Id Ctr Data StipulaId ClienteRagione Sociale\tBus-Con Tipo Contratto TotaleACtr Note\nNegozio \nProva Srl\n4044096 09/10/2026 948348 VERDI LUCA\tCONSUMER MOBILE_C 22,00\nNegozio \nProva Srl\n2 01/01/2020 3 Mancata Attivazione Fibra CONSUMER ADSL_C\t-50,00 Mancata \nAttivazione \nFibra\nDi seguito i dati per la fatturazione\t: \nOptima Italia S.p.A. \nNapoli, 30/11/2026153:2 01/01/2020 3 Mancata Attivazione Fibra CONSUMER ADSL_C\t-50,00 Mancata";

    public function test_pdf_text_is_read_like_the_optima_layout(): void
    {
        $r = app(OptimaDealerInviteImporter::class)->parsePdfText(self::PDF_TEXT);
        $this->assertSame('Negozio Prova Srl', $r['dealer']);
        $this->assertSame('2026-10-01', $r['month']->toDateString());
        $this->assertSame('28296', $r['invite_number']);
        $this->assertSame(19700, $r['declared_cents']);
        $this->assertCount(4, $r['rows']); // la riga ripetuta nel piè di pagina non si conta
        $this->assertSame(19700, array_sum(array_column($r['rows'], 'amount_cents')));
        $this->assertSame('ROSSI MARIO', $r['rows'][0]['customer_name']);
        $this->assertFalse($r['rows'][1]['is_consumer']);
        $this->assertSame('Mancata Attivazione Fibra', $r['rows'][3]['note']);
    }

    public function test_excel_with_many_dealers_is_imported_and_compared(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $dealer = Dealer::query()->create(['business_name' => 'Negozio Prova Srl', 'registry_completed_at' => now()]);
        $sheet = new Spreadsheet;
        $sheet->getActiveSheet()->fromArray([
            ['Dealer', 'Id Ctr', 'Data Stipula', 'Id Cliente', 'Ragione Sociale', 'Bus-Con', 'Tipo Contratto', 'TotaleACtr', 'Note'],
            ['Negozio Prova Srl', 4072169, '28/10/2026', 1, 'ROSSI MARIO', 'CONSUMER', 'ADSL_C', '150,00', null],
            ['Negozio Prova Srl', 4044096, '09/10/2026', 2, 'VERDI LUCA', 'CONSUMER', 'MOBILE_C', 22, null],
            ['Altro Negozio', 4000001, '01/10/2026', 3, 'NERI', 'BUSINESS', 'ENERGIA', 75, null],
        ]);
        $path = tempnam(sys_get_temp_dir(), 'odi').'.xlsx';
        (new Xlsx($sheet))->save($path);

        $this->actingAs($admin)->post(route('manager.optima-invites.store'), [
            'files' => [new UploadedFile($path, 'inviti-ottobre.xlsx', null, null, true)], 'month' => '2026-10',
        ])->assertRedirect(route('manager.optima-invites', ['mese' => '2026-10']))->assertSessionHas('status', fn ($s) => str_contains($s, '1 non abbinati'));

        $this->assertSame(2, OptimaDealerInvite::query()->count());
        $mine = OptimaDealerInvite::query()->where('dealer_id', $dealer->id)->sole();
        $this->assertSame(17200, $mine->total_cents);

        $this->actingAs($admin)->get(route('manager.optima-invites', ['mese' => '2026-10']))->assertOk()
            ->assertSee('Negozio Prova Srl')->assertSee('172,00 €')->assertSee('non abbinato');
        $this->actingAs($admin)->get(route('manager.optima-invites.show', $mine))->assertOk()
            ->assertSee('Pagati da Optima ma non nel ReportDealer (2)');
        $this->actingAs($admin)->get(route('invites.dealer', [$dealer, '2026-10']))->assertOk()->assertSee('Invito Optima dello stesso mese');

        // Ricaricare lo stesso dealer e mese sostituisce l'invito.
        $this->actingAs($admin)->post(route('manager.optima-invites.store'), [
            'files' => [new UploadedFile($path, 'inviti-ottobre.xlsx', null, null, true)], 'month' => '2026-10',
        ]);
        $this->assertSame(2, OptimaDealerInvite::query()->count());
    }

    public function test_only_back_office_imports_invites(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'agent']))->get(route('manager.optima-invites'))->assertForbidden();
    }
}
