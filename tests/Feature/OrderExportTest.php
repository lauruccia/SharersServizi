<?php

namespace Tests\Feature;

use App\Models\Agent;
use App\Models\Dealer;
use App\Models\Order;
use App\Models\User;
use App\Services\OrderInvoiceExport;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Tests\TestCase;

class OrderExportTest extends TestCase
{
    use RefreshDatabase;

    private User $manager;

    private Dealer $dealer;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        $this->manager = User::factory()->create(['role' => 'admin']);
        $agent = Agent::query()->create(['user_id' => User::factory()->create(['role' => 'agent', 'name' => 'Anna Bianchi'])->id]);
        $this->dealer = Dealer::query()->create([
            'agent_id' => $agent->id, 'business_name' => 'Telefonia Rossi Srl', 'email' => 'rossi@example.com',
            'vat_number' => '01234567890', 'sdi_code' => 'M5UXCR1', 'legal_address' => 'Via Roma 1, 89100 Reggio Calabria',
            'registry_completed_at' => now(),
        ]);
    }

    private function order(string $type, array $items, ?float $shipping, array $extra = []): Order
    {
        $total = array_sum(array_column($items, 'amount')) + (float) $shipping;
        $order = Order::query()->create(array_merge([
            'number' => 'EF-'.fake()->unique()->numberBetween(1000, 9999), 'type' => $type, 'dealer_id' => $this->dealer->id,
            'agent_id' => $this->dealer->agent_id, 'business_name' => 'Telefonia Rossi Srl', 'delivery_address' => 'Via Roma 1',
            'customer_email' => 'rossi@example.com', 'order_date' => now()->toDateString(), 'shipping_cost' => $shipping,
            'total' => $total, 'payment_method' => 'bonifico',
        ], $extra));
        foreach ($items as $item) {
            $order->items()->create($item);
        }

        return $order->fresh();
    }

    public function test_art74_orders_have_no_vat_and_other_orders_are_split_from_vat_included_prices(): void
    {
        $export = app(OrderInvoiceExport::class);
        $optima = $this->order('optima', [['description' => 'SIM Optima', 'quantity' => 40, 'unit_price' => 3.5, 'amount' => 140]], 6.0);
        $promo = $this->order('promo', [['description' => 'Smartphone X', 'quantity' => 1, 'unit_price' => 122, 'amount' => 122]], null);

        $this->assertSame(['taxable' => 146.0, 'vat' => 0.0, 'total' => 146.0], $export->totals($optima));
        $this->assertSame('N2.2', $export->lines($optima)[0]['nature']);
        $this->assertSame('Spese di trasporto', $export->lines($optima)[1]['description']);
        $this->assertSame(['taxable' => 100.0, 'vat' => 22.0, 'total' => 122.0], $export->totals($promo));
        $this->assertContains('trasporto da quantificare', $export->warnings($promo));
        $this->assertSame([], $export->warnings($optima));
    }

    public function test_manager_downloads_the_excel_and_orders_become_exported(): void
    {
        $order = $this->order('optima', [['description' => 'SIM Optima', 'quantity' => 40, 'unit_price' => 3.5, 'amount' => 140]], 6.0);
        $old = $this->order('generico', [['description' => 'Cover', 'quantity' => 2, 'unit_price' => 12.2, 'amount' => 24.4]], null,
            ['order_date' => now()->subMonths(2)->toDateString()]);

        $this->actingAs($this->manager)->get('/manager/ordini/fatturazione')->assertOk()
            ->assertSee($order->number)->assertDontSee($old->number)->assertSee('01234567890');

        $response = $this->actingAs($this->manager)->post('/manager/ordini/fatturazione', [
            'dal' => now()->startOfMonth()->toDateString(), 'al' => now()->toDateString(), 'mark' => 1, 'formato' => 'xlsx',
        ]);
        $response->assertOk();
        $file = tempnam(sys_get_temp_dir(), 'xlsx');
        file_put_contents($file, $response->streamedContent());
        $book = IOFactory::load($file);
        $this->assertSame(['Ordini', 'Righe'], $book->getSheetNames());
        $this->assertSame($order->number, $book->getSheetByName('Ordini')->getCell('A2')->getValue());
        $this->assertSame('01234567890', $book->getSheetByName('Righe')->getCell('E2')->getValue());
        $this->assertSame('Spese di trasporto', $book->getSheetByName('Righe')->getCell('J3')->getValue());

        $this->assertNotNull($order->fresh()->invoice_exported_at);
        $this->assertSame($this->manager->id, $order->fresh()->invoice_exported_by);
        $this->assertNull($old->fresh()->invoice_exported_at);

        // La volta dopo non ricompare tra quelli da esportare, ma si può rivedere e rimettere in lista.
        $this->actingAs($this->manager)->get('/manager/ordini/fatturazione')->assertDontSee($order->number);
        $this->actingAs($this->manager)->get('/manager/ordini/fatturazione?stato=tutti')->assertSee($order->number)->assertSee('esportato il');
        $this->actingAs($this->manager)->post("/manager/ordini/{$order->id}/da-esportare")->assertRedirect();
        $this->assertNull($order->fresh()->invoice_exported_at);
    }

    public function test_csv_has_one_row_per_line_and_download_without_mark_leaves_orders_untouched(): void
    {
        $order = $this->order('promo', [['description' => 'Smartphone X', 'quantity' => 1, 'unit_price' => 122, 'amount' => 122]], null);

        $response = $this->actingAs($this->manager)->post('/manager/ordini/fatturazione', ['formato' => 'csv']);
        $response->assertOk();
        $csv = $response->streamedContent();
        $this->assertStringContainsString('"Numero ordine";"Data ordine"', $csv);
        $this->assertStringContainsString('"Smartphone X";1;122,00;122,00;22,00;;100,00;22,00;122,00', $csv);
        $this->assertNull($order->fresh()->invoice_exported_at);
    }

    public function test_only_back_office_can_export(): void
    {
        $dealerUser = User::factory()->create(['role' => 'dealer']);
        $this->actingAs($dealerUser)->get('/manager/ordini/fatturazione')->assertForbidden();
        $this->actingAs($dealerUser)->post('/manager/ordini/fatturazione', ['formato' => 'csv'])->assertForbidden();
    }
}
