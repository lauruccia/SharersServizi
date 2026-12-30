<?php

namespace Tests\Feature;

use App\Models\ActivityLog;
use App\Models\Agent;
use App\Models\Dealer;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** «Accedi come»: solo il back office, con traccia nel registro e ritorno al proprio account. */
class ImpersonationTest extends TestCase
{
    use RefreshDatabase;

    private User $superadmin;

    private User $admin;

    private User $agentUser;

    private User $dealerUser;

    protected function setUp(): void
    {
        parent::setUp();
        $this->superadmin = User::factory()->create(['role' => 'superadmin']);
        $this->admin = User::factory()->create(['role' => 'admin']);
        $this->agentUser = User::factory()->create(['role' => 'agent']);
        $agent = Agent::query()->create(['user_id' => $this->agentUser->id]);
        $this->dealerUser = User::factory()->create(['role' => 'dealer']);
        Dealer::query()->create(['user_id' => $this->dealerUser->id, 'agent_id' => $agent->id, 'business_name' => 'Negozio Uno', 'registry_completed_at' => now()]);
    }

    public function test_admin_enters_a_dealer_area_and_comes_back(): void
    {
        $this->actingAs($this->admin)->post(route('manager.impersonate.start', $this->dealerUser))
            ->assertRedirect(route('dealer.area'));
        $this->assertAuthenticatedAs($this->dealerUser);
        $this->assertSame($this->admin->id, session('impersonator_id'));

        $this->get(route('dealer.area'))->assertOk()->assertSee('Stai operando come')->assertSee('Torna al tuo account');
        // Dall'area dealer non si arriva al manager.
        $this->get(route('manager.network'))->assertForbidden();

        $this->post(route('impersonate.stop'))->assertRedirect(route('manager.network'));
        $this->assertAuthenticatedAs($this->admin);
        $this->assertNull(session('impersonator_id'));
        $this->get(route('manager.network'))->assertOk()->assertDontSee('Stai operando come');
    }

    public function test_start_and_stop_are_logged_to_the_admin(): void
    {
        $this->actingAs($this->admin)->post(route('manager.impersonate.start', $this->agentUser));
        $this->post(route('impersonate.stop'));

        $this->assertSame($this->admin->id, ActivityLog::query()->where('action', 'user.impersonation_started')->value('user_id'));
        $this->assertSame($this->admin->id, ActivityLog::query()->where('action', 'user.impersonation_stopped')->value('user_id'));
    }

    public function test_actions_done_while_impersonating_carry_the_admin_id(): void
    {
        $this->actingAs($this->admin)->post(route('manager.impersonate.start', $this->agentUser));
        ActivityLog::record('test.azione');

        $log = ActivityLog::query()->where('action', 'test.azione')->first();
        $this->assertSame($this->agentUser->id, $log->user_id);
        $this->assertSame($this->admin->id, $log->data['impersonator_id']);
    }

    public function test_admin_cannot_enter_superadmin_other_admin_or_himself(): void
    {
        $otherAdmin = User::factory()->create(['role' => 'admin']);
        foreach ([$this->superadmin, $otherAdmin, $this->admin] as $target) {
            $this->actingAs($this->admin)->post(route('manager.impersonate.start', $target))->assertForbidden();
        }
        $this->assertAuthenticatedAs($this->admin);
    }

    public function test_superadmin_can_enter_an_admin(): void
    {
        $this->actingAs($this->superadmin)->post(route('manager.impersonate.start', $this->admin))->assertRedirect(route('manager.dashboard'));
        $this->assertAuthenticatedAs($this->admin);
        // Nessun annidamento: da lì non si entra in altri utenti.
        $this->post(route('manager.impersonate.start', $this->agentUser))->assertForbidden();
    }

    public function test_suspended_users_cannot_be_entered(): void
    {
        $this->dealerUser->update(['active' => false]);
        $this->actingAs($this->admin)->post(route('manager.impersonate.start', $this->dealerUser))->assertForbidden();
    }

    public function test_only_back_office_can_start(): void
    {
        $this->actingAs($this->agentUser)->post(route('manager.impersonate.start', $this->dealerUser))->assertForbidden();
        $this->actingAs($this->dealerUser)->post(route('manager.impersonate.start', $this->agentUser))->assertForbidden();
        $this->post(route('manager.impersonate.start', $this->agentUser))->assertForbidden();
    }

    public function test_stop_without_impersonation_is_refused(): void
    {
        $this->actingAs($this->admin)->post(route('impersonate.stop'))->assertForbidden();
    }

    public function test_user_with_provisional_password_is_not_forced_to_change_it_while_impersonated(): void
    {
        $this->dealerUser->update(['must_change_password' => true]);
        $this->actingAs($this->admin)->post(route('manager.impersonate.start', $this->dealerUser));
        $this->get(route('dealer.area'))->assertOk();
        $this->post(route('impersonate.stop'));

        // Fuori dall'accesso da admin il dealer deve ancora cambiarla.
        $this->post(route('logout'));
        $this->actingAs($this->dealerUser)->get(route('dealer.area'))->assertRedirect(route('password.change'));
    }

    public function test_access_button_is_shown_only_where_allowed(): void
    {
        $this->actingAs($this->admin)->get(route('manager.network', 'dealer'))->assertOk()->assertSee('Accedi come '.$this->dealerUser->name);
        $this->actingAs($this->admin)->get(route('manager.network', 'accessi'))->assertOk()->assertDontSee('Accedi come '.$this->superadmin->name);
        $this->actingAs($this->superadmin)->get(route('manager.network', 'accessi'))->assertOk()->assertSee('Accedi come '.$this->admin->name);
    }

    public function test_network_tabs_open_and_dealer_list_is_paginated(): void
    {
        foreach (range(1, 55) as $i) {
            Dealer::query()->create(['business_name' => 'Extra '.str_pad((string) $i, 2, '0', STR_PAD_LEFT)]);
        }
        $html = $this->actingAs($this->admin)->get(route('manager.network', 'dealer'))->assertOk()->getContent();
        $this->assertStringContainsString('Pagina 1 di 2', $html);
        $this->assertStringNotContainsString('<svg', substr($html, strpos($html, '</header>')));
        $this->actingAs($this->admin)->get(route('manager.network', ['tab' => 'dealer', 'page' => 2]))->assertOk()->assertSee('Pagina 2 di 2');
        $this->actingAs($this->admin)->get(route('manager.network', ['tab' => 'dealer', 'q' => 'Extra 07']))->assertOk()->assertSee('Extra 07')->assertDontSee('Extra 08');
        $this->actingAs($this->admin)->get('/manager/rete/inesistente')->assertNotFound();
    }

    public function test_dealer_row_shows_names_and_keeps_the_controls_in_the_dialogs(): void
    {
        $dealer = Dealer::query()->firstWhere('business_name', 'Negozio Uno');
        $agentName = $this->agentUser->name;

        // Stesso agente per tutto: nessuna riga in più. I comandi restano nelle finestre.
        $this->actingAs($this->admin)->get(route('manager.network', 'dealer'))->assertOk()
            ->assertSee($agentName.'</button>', false)->assertSee('class="cr-sub">Optima, Sharers e altri operatori', false)
            ->assertSee('Gestisci</button>', false)
            ->assertSee(route('manager.network.assign', $dealer), false)
            ->assertSee(route('manager.network.password', $this->dealerUser), false)
            ->assertSee(route('manager.network.toggle', $this->dealerUser), false);

        $this->post(route('manager.network.assign', $dealer), ['agent_id' => '', 'products_agent' => 'none']);
        $this->get(route('manager.network', 'dealer'))->assertOk()
            ->assertSee('Assegna agente</button>', false)->assertSee('class="cr-sub">Sharers e altri operatori: nessuno (Effepi)', false);
    }

    public function test_booking_page_opens_when_operating_as_a_user_who_never_logged_in(): void
    {
        $areaHead = User::factory()->create(['role' => 'capoarea']);
        foreach ([$this->dealerUser, $this->agentUser, $areaHead] as $user) {
            $user->forceFill(['must_change_password' => true])->save();

            // L'utente vero deve prima cambiare la password provvisoria.
            $this->flushSession();
            $this->actingAs($user)->get(route('appointments.index'))->assertRedirect(route($user->homeRoute()));

            $this->actingAs($this->admin)->post(route('manager.impersonate.start', $user));
            $this->get(route('appointments.index'))->assertOk()->assertSee('Scegli data e ora');
            $this->post(route('impersonate.stop'));
        }
    }
}
