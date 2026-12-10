<?php

namespace Tests\Feature;

use App\Mail\AppointmentConfirmedMail;
use App\Mail\AppointmentManagerMail;
use App\Models\Agent;
use App\Models\Appointment;
use App\Models\Dealer;
use App\Models\GoogleAccount;
use App\Models\RegistrationRequest;
use App\Models\User;
use App\Services\VideocallSlots;
use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class AppointmentTest extends TestCase
{
    use RefreshDatabase;

    private User $roberto;

    private User $stefania;

    protected function setUp(): void
    {
        parent::setUp();
        // Martedì 10 novembre 2026, ore 9: mercoledì 11 è la prima data prenotabile.
        CarbonImmutable::setTestNow('2026-11-10 09:00:00');
        Carbon::setTestNow('2026-11-10 09:00:00');
        $this->seed(DatabaseSeeder::class);
        Mail::fake();
        $this->roberto = User::query()->where('username', 'roberto')->firstOrFail();
        $this->stefania = User::query()->where('username', 'stefania')->firstOrFail();
        $this->roberto->update(['must_change_password' => false]);
    }

    private function dealerUser(string $region = 'Calabria', string $name = 'Telefonia Rossi'): User
    {
        $u = User::factory()->create(['role' => 'dealer', 'name' => $name]);
        Dealer::query()->create(['user_id' => $u->id, 'business_name' => $name, 'region' => $region, 'phone' => '3331112233']);

        return $u;
    }

    private function book(User $user, string $time = '14:30', array $extra = [])
    {
        return $this->actingAs($user)->post('/prenota-call', array_merge(['meeting_date' => '2026-11-11', 'meeting_time' => $time], $extra));
    }

    public function test_la_pagina_mostra_i_dati_gia_compilati_e_il_manager_della_regione(): void
    {
        $dealer = $this->dealerUser('Calabria');

        $this->actingAs($dealer)->get('/prenota-call')->assertOk()
            ->assertSee($dealer->email)->assertSee('3331112233')->assertSee('Calabria')->assertSee('Roberto')
            ->assertDontSee('Tipo di appuntamento');
    }

    public function test_il_lazio_va_a_stefania(): void
    {
        $dealer = $this->dealerUser('Lazio');

        $this->book($dealer)->assertRedirect(route('appointments.index'));

        $this->assertSame($this->stefania->id, Appointment::query()->firstOrFail()->manager_id);
    }

    public function test_la_prenotazione_e_sempre_una_call_di_allineamento(): void
    {
        $dealer = $this->dealerUser();

        $this->book($dealer, '14:30', ['type' => 'conoscenza', 'note' => 'Dubbi sul piano compensi'])->assertRedirect(route('appointments.index'));

        $a = Appointment::query()->firstOrFail();
        $this->assertSame('allineamento', $a->type);
        $this->assertSame($this->roberto->id, $a->manager_id);
        $this->assertSame('Calabria', $a->region);
        $this->assertSame('2026-11-11 14:30:00', $a->meeting_at->format('Y-m-d H:i:s'));
        $this->assertSame('Dubbi sul piano compensi', $a->note);
        Mail::assertSent(AppointmentConfirmedMail::class, fn ($m) => $m->hasTo($dealer->email));
        Mail::assertSent(AppointmentManagerMail::class, fn ($m) => $m->hasTo($this->roberto->email) && ! $m->cancelled);
    }

    public function test_lo_slot_prenotato_non_e_piu_libero_per_nessuno(): void
    {
        $this->book($this->dealerUser());

        $this->assertNotContains('14:30', app(VideocallSlots::class)->available(CarbonImmutable::parse('2026-11-11'), 'Calabria'));
        $this->getJson('/videocall/orari?data=2026-11-11&regione=Calabria')->assertJsonMissing(['14:30']);

        // Con Stefania (altra regione) lo stesso orario resta libero.
        $this->assertContains('14:30', app(VideocallSlots::class)->available(CarbonImmutable::parse('2026-11-11'), 'Lazio'));
    }

    public function test_due_persone_non_possono_prendere_lo_stesso_orario(): void
    {
        $this->book($this->dealerUser('Calabria', 'Primo'));

        $this->book($this->dealerUser('Puglia', 'Secondo')) // anche la Puglia è di Roberto
            ->assertSessionHasErrors('meeting_time');

        $this->assertSame(1, Appointment::query()->count());
    }

    public function test_un_orario_gia_preso_da_un_candidato_non_si_prenota(): void
    {
        RegistrationRequest::query()->create([
            'profile' => 'agent', 'name' => 'Anna', 'phone' => '333', 'email' => 'anna@example.com', 'region' => 'Calabria',
            'meeting_at' => CarbonImmutable::parse('2026-11-11 14:30'), 'meeting_manager_id' => $this->roberto->id,
            'privacy_accepted_at' => now(),
        ]);

        $this->book($this->dealerUser())->assertSessionHasErrors('meeting_time');
    }

    public function test_si_prenota_una_call_alla_volta(): void
    {
        $dealer = $this->dealerUser();
        $this->book($dealer, '14:30');

        $this->book($dealer, '15:00')->assertSessionHasErrors('meeting_time');

        $this->assertSame(1, Appointment::query()->count());
    }

    public function test_annullando_l_orario_torna_libero_e_il_manager_viene_avvisato(): void
    {
        $dealer = $this->dealerUser();
        $this->book($dealer);
        $appointment = Appointment::query()->firstOrFail();

        $this->actingAs($dealer)->post("/prenota-call/{$appointment->id}/annulla")->assertRedirect(route('appointments.index'));

        $this->assertSame('annullato', $appointment->fresh()->status);
        $this->assertContains('14:30', app(VideocallSlots::class)->available(CarbonImmutable::parse('2026-11-11'), 'Calabria'));
        Mail::assertSent(AppointmentManagerMail::class, fn ($m) => $m->cancelled && $m->hasTo($this->roberto->email));
        // Annullata la prima, se ne può prenotare un'altra.
        $this->book($dealer, '15:00')->assertRedirect(route('appointments.index'));
    }

    public function test_non_si_annulla_la_call_di_un_altro(): void
    {
        $this->book($this->dealerUser('Calabria', 'Primo'));
        $appointment = Appointment::query()->firstOrFail();

        $this->actingAs($this->dealerUser('Calabria', 'Secondo'))->post("/prenota-call/{$appointment->id}/annulla")->assertForbidden();

        $this->assertSame('confermato', $appointment->fresh()->status);
    }

    public function test_la_data_non_prenotabile_e_rifiutata(): void
    {
        $dealer = $this->dealerUser();

        $this->actingAs($dealer)->post('/prenota-call', ['meeting_date' => '2026-11-12', 'meeting_time' => '14:30']) // giovedì
            ->assertSessionHasErrors('meeting_time');
        $this->actingAs($dealer)->post('/prenota-call', ['meeting_date' => '2026-11-11', 'meeting_time' => '19:00']) // fuori fascia
            ->assertSessionHasErrors('meeting_time');
    }

    public function test_se_la_scheda_non_ha_la_regione_si_chiede(): void
    {
        $u = User::factory()->create(['role' => 'agent', 'name' => 'Anna Bianchi']);
        Agent::query()->create(['user_id' => $u->id]);

        $this->actingAs($u)->get('/prenota-call')->assertOk()->assertSee('name="region"', false)->assertSee('Seleziona');
        $this->book($u)->assertSessionHasErrors('region');
        $this->book($u, '14:30', ['region' => 'Lazio'])->assertRedirect(route('appointments.index'));

        $this->assertSame($this->stefania->id, Appointment::query()->firstOrFail()->manager_id);
    }

    public function test_la_regione_della_scheda_non_si_puo_cambiare_dal_modulo(): void
    {
        $this->book($this->dealerUser('Calabria'), '14:30', ['region' => 'Lazio']);

        $this->assertSame('Calabria', Appointment::query()->firstOrFail()->region);
    }

    public function test_il_personale_interno_non_prenota_e_va_alla_sua_area(): void
    {
        $this->actingAs($this->roberto)->get('/prenota-call')->assertRedirect(route('manager.dashboard'));
        $this->actingAs($this->roberto)->post('/prenota-call', ['meeting_date' => '2026-11-11', 'meeting_time' => '14:30'])->assertForbidden();
    }

    public function test_pagina_pubblica_ai_candidati_ma_prenotare_e_annullare_richiede_l_accesso(): void
    {
        $this->get('/prenota-call')->assertOk()->assertSee('Prenota la tua call');
        $this->post('/prenota-call', ['meeting_date' => '2026-11-11', 'meeting_time' => '14:30'])->assertRedirect(route('login'));
    }

    public function test_con_google_collegato_la_call_ha_evento_e_link_meet(): void
    {
        config(['services.google.client_id' => 'cid', 'services.google.client_secret' => 'sec']);
        GoogleAccount::query()->create([
            'user_id' => $this->roberto->id, 'google_email' => 'roberto@gmail.com', 'refresh_token' => 'rt',
            'access_token' => 'at', 'access_token_expires_at' => now()->addHour(),
        ]);
        Http::fake([
            'www.googleapis.com/calendar/v3/freeBusy' => Http::response(['calendars' => ['primary' => ['busy' => []]]]),
            'www.googleapis.com/calendar/v3/calendars/primary/events*' => Http::response(['id' => 'evt-77', 'hangoutLink' => 'https://meet.google.com/aaa-bbbb-ccc']),
        ]);
        $dealer = $this->dealerUser();

        $this->book($dealer)->assertRedirect(route('appointments.index'));

        $a = Appointment::query()->firstOrFail();
        $this->assertSame('evt-77', $a->google_event_id);
        $this->assertSame('https://meet.google.com/aaa-bbbb-ccc', $a->meet_url);
        Http::assertSent(fn (Request $r) => $r->method() === 'POST' && str_contains($r->url(), '/events')
            && $r['summary'] === 'Call di allineamento: Telefonia Rossi'
            && $r['attendees'][0]['email'] === $dealer->email);
        $this->actingAs($dealer)->get('/prenota-call')->assertSee('https://meet.google.com/aaa-bbbb-ccc');

        // L'annullamento toglie l'evento anche da Google.
        Http::fake(['www.googleapis.com/calendar/v3/calendars/primary/events/*' => Http::response('', 204)]);
        $this->actingAs($dealer)->post("/prenota-call/{$a->id}/annulla");
        Http::assertSent(fn (Request $r) => $r->method() === 'DELETE' && str_contains($r->url(), '/events/evt-77'));
    }
}
