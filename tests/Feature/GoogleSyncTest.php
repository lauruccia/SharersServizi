<?php

namespace Tests\Feature;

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

/** Cancellazioni, spostamenti ed eventi mancanti: Google Calendar -> portale. */
class GoogleSyncTest extends TestCase
{
    use RefreshDatabase;

    private User $roberto;

    protected function setUp(): void
    {
        parent::setUp();
        CarbonImmutable::setTestNow('2026-11-10 09:00:00');
        Carbon::setTestNow('2026-11-10 09:00:00');
        $this->seed(DatabaseSeeder::class);
        Mail::fake();
        config(['services.google.client_id' => 'client-id', 'services.google.client_secret' => 'client-secret']);
        $this->roberto = User::query()->where('username', 'roberto')->firstOrFail();
        GoogleAccount::query()->create([
            'user_id' => $this->roberto->id, 'google_email' => 'roberto@gmail.com', 'refresh_token' => 'rt',
            'access_token' => 'at', 'access_token_expires_at' => now()->addHour(),
        ]);
    }

    private function appointment(array $extra = []): Appointment
    {
        $u = User::factory()->create(['role' => 'dealer']);
        Dealer::query()->create(['user_id' => $u->id, 'business_name' => 'Negozio', 'region' => 'Calabria']);

        return Appointment::query()->create(array_merge([
            'user_id' => $u->id, 'manager_id' => $this->roberto->id, 'type' => Appointment::TYPE_ALIGNMENT,
            'meeting_at' => '2026-11-11 14:30:00', 'region' => 'Calabria', 'google_event_id' => 'evt-1',
            'meet_url' => 'https://meet.google.com/old', 'created_at' => now()->subDay(),
        ], $extra));
    }

    private function registration(array $extra = []): RegistrationRequest
    {
        return RegistrationRequest::query()->create(array_merge([
            'profile' => 'dealer', 'name' => 'Mario Rossi', 'business_name' => 'Telefonia Rossi', 'phone' => '333',
            'email' => 'mario@example.com', 'region' => 'Calabria', 'meeting_at' => '2026-11-11 15:00:00',
            'meeting_manager_id' => $this->roberto->id, 'google_event_id' => 'evt-2', 'privacy_accepted_at' => now(),
            'created_at' => now()->subDay(),
        ], $extra));
    }

    private function sync(): array
    {
        return app(\App\Services\GoogleSync::class)->syncManager($this->roberto->fresh());
    }

    public function test_evento_cancellato_su_google_annulla_la_call_e_libera_l_orario(): void
    {
        $a = $this->appointment();
        Http::fake(['www.googleapis.com/calendar/v3/calendars/primary/events/evt-1' => Http::response('', 404)]);

        $r = $this->sync();

        $this->assertSame(1, $r['cancelled']);
        $this->assertSame(Appointment::CANCELLED, $a->fresh()->status);
        Http::fake(['*' => Http::response(['calendars' => ['primary' => ['busy' => []]]])]);
        $this->assertContains('14:30', app(VideocallSlots::class)->available(CarbonImmutable::parse('2026-11-11'), 'Calabria'));
    }

    public function test_evento_con_stato_cancelled_conta_come_cancellato(): void
    {
        $a = $this->appointment();
        Http::fake(['www.googleapis.com/calendar/v3/calendars/primary/events/evt-1' => Http::response(['id' => 'evt-1', 'status' => 'cancelled'])]);

        $this->sync();

        $this->assertSame(Appointment::CANCELLED, $a->fresh()->status);
    }

    public function test_call_di_un_candidato_tolta_da_google_libera_l_orario(): void
    {
        $r = $this->registration();
        Http::fake([
            'www.googleapis.com/calendar/v3/calendars/primary/events/evt-2' => Http::response('', 410),
            'www.googleapis.com/calendar/v3/freeBusy' => Http::response(['calendars' => ['primary' => ['busy' => []]]]),
        ]);

        $this->assertNotContains('15:00', app(VideocallSlots::class)->available(CarbonImmutable::parse('2026-11-11'), 'Calabria'));
        $this->sync();

        $this->assertNotNull($r->fresh()->meeting_cancelled_at);
        $this->assertContains('15:00', app(VideocallSlots::class)->available(CarbonImmutable::parse('2026-11-11'), 'Calabria'));
        // Non viene toccata nemmeno la richiesta: il manager la vede ancora, con l'avviso.
        $this->assertSame(RegistrationRequest::PENDING, $r->fresh()->status);
    }

    public function test_evento_spostato_su_google_aggiorna_l_orario_del_portale(): void
    {
        $a = $this->appointment();
        Http::fake(['www.googleapis.com/calendar/v3/calendars/primary/events/evt-1' => Http::response([
            'id' => 'evt-1', 'status' => 'confirmed', 'hangoutLink' => 'https://meet.google.com/old',
            'start' => ['dateTime' => '2026-11-13T16:00:00+01:00'],
        ])]);

        $r = $this->sync();

        $this->assertSame(1, $r['moved']);
        $this->assertSame('2026-11-13 16:00', $a->fresh()->meeting_at->format('Y-m-d H:i'));
        $this->assertSame(Appointment::CONFIRMED, $a->fresh()->status);
    }

    public function test_evento_invariato_non_cambia_nulla(): void
    {
        $a = $this->appointment();
        Http::fake(['www.googleapis.com/calendar/v3/calendars/primary/events/evt-1' => Http::response([
            'id' => 'evt-1', 'status' => 'confirmed', 'hangoutLink' => 'https://meet.google.com/old',
            'start' => ['dateTime' => '2026-11-11T14:30:00+01:00'],
        ])]);

        $r = $this->sync();

        $this->assertSame(['checked' => 1, 'cancelled' => 0, 'moved' => 0, 'created' => 0], $r);
        $this->assertSame('2026-11-11 14:30', $a->fresh()->meeting_at->format('Y-m-d H:i'));
        $this->assertNotNull(GoogleAccount::query()->first()->last_synced_at);
    }

    public function test_se_google_non_risponde_non_si_cambia_niente(): void
    {
        $a = $this->appointment();
        Http::fake(['*' => Http::response(['error' => 'boom'], 500)]);

        $r = $this->sync();

        $this->assertSame(0, $r['cancelled']);
        $this->assertSame(Appointment::CONFIRMED, $a->fresh()->status);
    }

    public function test_la_call_prenotata_senza_google_riceve_l_evento_con_il_link_meet(): void
    {
        $a = $this->appointment(['google_event_id' => null, 'meet_url' => null]);
        Http::fake(['www.googleapis.com/calendar/v3/calendars/primary/events*' => Http::response(['id' => 'evt-new', 'hangoutLink' => 'https://meet.google.com/new-link'])]);

        $r = $this->sync();

        $this->assertSame(1, $r['created']);
        $this->assertSame('evt-new', $a->fresh()->google_event_id);
        $this->assertSame('https://meet.google.com/new-link', $a->fresh()->meet_url);
        Http::assertSent(fn (Request $q) => $q->method() === 'POST' && $q['attendees'][0]['email'] === $a->user->email);
    }

    public function test_una_prenotazione_appena_fatta_non_si_duplica(): void
    {
        $this->appointment(['google_event_id' => null, 'meet_url' => null, 'created_at' => now()->subSeconds(30)]);
        Http::fake();

        $r = $this->sync();

        $this->assertSame(0, $r['created']);
        Http::assertNothingSent();
    }

    public function test_le_call_passate_o_gia_annullate_non_si_controllano(): void
    {
        $this->appointment(['meeting_at' => '2026-11-09 14:30:00']);
        $this->appointment(['status' => Appointment::CANCELLED]);
        Http::fake();

        $r = $this->sync();

        $this->assertSame(0, $r['checked']);
        Http::assertNothingSent();
    }

    public function test_un_account_da_ricollegare_viene_saltato(): void
    {
        $this->appointment();
        GoogleAccount::query()->update(['revoked_at' => now()]);
        Http::fake();

        $this->assertSame(0, $this->sync()['checked']);
        Http::assertNothingSent();
    }

    public function test_il_comando_si_puo_lanciare_dal_cron(): void
    {
        $a = $this->appointment();
        Http::fake(['www.googleapis.com/calendar/v3/calendars/primary/events/evt-1' => Http::response('', 404)]);

        $this->artisan('google:sync')->expectsOutputToContain('1 annullate')->assertSuccessful();

        $this->assertSame(Appointment::CANCELLED, $a->fresh()->status);
    }

    public function test_senza_chiavi_google_il_comando_non_fa_nulla(): void
    {
        config(['services.google.client_id' => null]);
        Http::fake();

        $this->artisan('google:sync')->assertSuccessful();

        Http::assertNothingSent();
    }

    public function test_il_comando_e_nello_scheduler(): void
    {
        $this->artisan('schedule:list')->expectsOutputToContain('google:sync')->assertSuccessful();
    }
}
