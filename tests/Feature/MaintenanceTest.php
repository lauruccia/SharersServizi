<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\Maintenance;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MaintenanceTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        Maintenance::disable();
        parent::tearDown();
    }

    public function test_site_is_open_by_default(): void
    {
        $this->get('/')->assertOk();
    }

    public function test_public_pages_return_503_during_maintenance(): void
    {
        Maintenance::enable('Torniamo alle 18.', 'Laura');

        $this->get('/')->assertStatus(503)->assertSee('Torniamo alle 18.')->assertHeader('Retry-After');
        $this->get('/prenota-call')->assertStatus(503);
        $this->get('/accedi')->assertOk();
    }

    public function test_empty_flag_file_created_by_hand_also_works(): void
    {
        file_put_contents(Maintenance::path(), '');

        $this->get('/')->assertStatus(503);
    }

    public function test_back_office_keeps_working_but_dealers_are_blocked(): void
    {
        Maintenance::enable(null, null);

        $this->actingAs(User::factory()->create(['role' => 'admin']))->get('/manager')->assertOk();
        $this->actingAs(User::factory()->create(['role' => 'dealer']))->get('/dealer')->assertStatus(503);
    }

    public function test_only_superadmin_can_toggle(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'admin']))->post('/manager/manutenzione', ['action' => 'on'])->assertForbidden();
        $this->assertFalse(Maintenance::active());

        $this->actingAs(User::factory()->create(['role' => 'superadmin']))
            ->post('/manager/manutenzione', ['action' => 'on', 'message' => 'Ci vediamo dopo.'])->assertRedirect();
        $this->assertTrue(Maintenance::active());
        $this->assertSame('Ci vediamo dopo.', Maintenance::data()['message']);

        $this->post('/manager/manutenzione', ['action' => 'off'])->assertRedirect();
        $this->assertFalse(Maintenance::active());
    }
}
