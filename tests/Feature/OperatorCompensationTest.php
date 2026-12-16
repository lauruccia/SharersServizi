<?php

namespace Tests\Feature;

use App\Models\CompensationOperator;
use App\Models\Dealer;
use App\Models\OperatorContract;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Tests\TestCase;

/** Piani compensi dealer per gli altri operatori, con scaglioni a mano e import dei contratti a colonne scelte (15/12/2026). */
class OperatorCompensationTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        return User::factory()->create(['role' => 'admin']);
    }

    private function xlsx(array $rows): UploadedFile
    {
        $sheet = new Spreadsheet;
        $sheet->getActiveSheet()->fromArray($rows);
        $path = tempnam(sys_get_temp_dir(), 'opc').'.xlsx';
        (new Xlsx($sheet))->save($path);

        return new UploadedFile($path, 'contratti.xlsx', null, null, true);
    }

    private function operatorWithTiers(User $admin): CompensationOperator
    {
        $this->actingAs($admin)->post(route('manager.compensation-operators.store'), ['name' => 'Enel Prova'])->assertRedirect();
        $op = CompensationOperator::query()->where('name', 'Enel Prova')->sole();
        $this->actingAs($admin)->post(route('manager.compensation-operators.update', $op), [
            'name' => 'Enel Prova', 'active' => 1,
            'tiers' => [
                ['product' => 'luce', 'min_qty' => 1, 'amount' => 20],
                ['product' => 'luce', 'min_qty' => 3, 'amount' => 30],
                ['product' => 'gas', 'min_qty' => 1, 'amount' => 15],
                ['product' => null, 'min_qty' => null, 'amount' => null],
            ],
        ])->assertSessionHasNoErrors();

        return $op->fresh('tiers');
    }

    public function test_admin_creates_an_operator_with_manual_tiers(): void
    {
        $admin = $this->admin();
        $op = $this->operatorWithTiers($admin);
        $this->assertCount(3, $op->tiers);
        $this->assertSame(20.0, $op->amountFor('luce', 2));
        $this->assertSame(30.0, $op->amountFor('luce', 5));
        $this->assertSame(0.0, $op->amountFor('sim', 5));

        $this->actingAs($admin)->get(route('manager.compensation-operators'))->assertOk()->assertSee('Enel Prova');
        $this->actingAs($admin)->get(route('manager.compensation-operators.show', $op))->assertOk()->assertSee('Enel Prova');

        $this->actingAs($admin)->post(route('manager.compensation-operators.update', $op), [
            'name' => 'Enel Prova', 'tiers' => [['product' => 'gas', 'min_qty' => 5, 'amount' => 10]],
        ])->assertSessionHasErrors('tiers');
        $this->assertCount(3, $op->fresh()->tiers);
    }

    public function test_contracts_are_imported_with_chosen_columns_and_go_in_the_dealer_invite(): void
    {
        $admin = $this->admin();
        $op = $this->operatorWithTiers($admin);
        $dealerUser = User::factory()->create(['role' => 'dealer']);
        $dealer = Dealer::query()->create(['user_id' => $dealerUser->id, 'business_name' => 'Negozio Prova S.r.l.', 'email' => 'p@example.com', 'registry_completed_at' => now()]);

        $file = $this->xlsx([
            ['Punto vendita', 'Codice', 'Data firma', 'Fornitura'],
            ['NEGOZIO PROVA SRL', 'A1', '05/10/2026', 'Energia elettrica'],
            ['Negozio Prova Srl', 'A2', '12/10/2026', 'Luce'],
            ['Negozio Prova Srl', 'A3', '20/10/2026', 'luce casa'],
            ['Negozio Prova Srl', 'A4', '21/10/2026', 'Gas naturale'],
            ['Sconosciuto', 'A5', '21/10/2026', 'Gas'],
        ]);
        $this->actingAs($admin)->post(route('manager.compensation-operators.upload', $op), ['file' => $file])
            ->assertRedirect(route('manager.compensation-operators.mapping', $op));
        $this->actingAs($admin)->get(route('manager.compensation-operators.mapping', $op))->assertOk()->assertSee('Data firma');

        $this->actingAs($admin)->post(route('manager.compensation-operators.import', $op), [
            'map' => ['dealer' => 0, 'contract_id' => 1, 'signed_at' => 2, 'product' => 3],
        ])->assertRedirect(route('manager.compensation-operators.show', $op))
            ->assertSessionHas('status', fn ($s) => str_contains($s, 'Importati 5') && str_contains($s, '1 non abbinati'));

        $this->assertSame(4, OperatorContract::query()->where('dealer_id', $dealer->id)->count());
        $this->assertSame(['dealer' => 'Punto vendita', 'signed_at' => 'Data firma', 'contract_id' => 'Codice', 'product' => 'Fornitura', 'quantity' => null, 'amount' => null, 'product_fixed' => null],
            $op->fresh()->mapping);

        // Lo stesso file di nuovo: tutti già presenti.
        $this->actingAs($admin)->post(route('manager.compensation-operators.upload', $op), ['file' => $this->xlsx([
            ['Punto vendita', 'Codice', 'Data firma', 'Fornitura'],
            ['Negozio Prova Srl', 'A1', '05/10/2026', 'Luce'],
        ])]);
        $this->actingAs($admin)->post(route('manager.compensation-operators.import', $op), [
            'map' => ['dealer' => 0, 'contract_id' => 1, 'signed_at' => 2, 'product' => 3],
        ])->assertSessionHasErrors('map');
        $this->assertSame(5, OperatorContract::query()->count());

        // 3 luce => scaglione da 3 (30 €) su tutti e tre, 1 gas a 15 €.
        $this->actingAs($admin)->get(route('manager.compensation-operators.show', [$op, 'mese' => '2026-10']))->assertOk()
            ->assertSee('Negozio Prova S.r.l.')->assertSee('90,00 €');
        $this->actingAs($dealerUser)->get(route('invites.dealer', [$dealer, '2026-10']))->assertOk()
            ->assertSee('Enel Prova · Luce')->assertSee('90,00 €')->assertSee('Enel Prova · Gas')->assertSee('105,00 €');
    }

    public function test_only_back_office_manages_operator_plans(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'agent']))->get(route('manager.compensation-operators'))->assertForbidden();
    }
}
