<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DashboardTest extends TestCase
{
    use RefreshDatabase;

    public function test_manager_sees_overview_with_links_to_detail_pages(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);

        $this->actingAs($admin)->get('/manager/panoramica')
            ->assertOk()
            ->assertSee('Panoramica')
            ->assertSee(route('manager.requests'), false)
            ->assertSee(route('manager.orders'), false)
            ->assertSee(route('production.index'), false);
    }

    public function test_overview_is_back_office_only(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'dealer']))->get('/manager/panoramica')->assertForbidden();
        $this->actingAs(User::factory()->create(['role' => 'agent']))->get('/manager/panoramica')->assertForbidden();
    }

    public function test_back_office_lands_on_overview(): void
    {
        $this->assertSame('manager.dashboard', User::factory()->create(['role' => 'superadmin'])->homeRoute());
    }
}
