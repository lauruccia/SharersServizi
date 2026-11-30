<?php

namespace Tests\Feature;

use App\Models\GoogleAccount;
use App\Models\RegistrationRequest;
use App\Models\User;
use App\Services\CalendarGateway;
use App\Services\GoogleCalendar;
use App\Services\LocalCalendar;
use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class GoogleCalendarTest extends TestCase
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
    }

    private function connect(User $manager, array $override = []): GoogleAccount
    {
        return GoogleAccount::query()->create(array_merge([
            'user_id' => $manager->id,
            'google_email' => $manager->username.'@gmail.com',
            'refresh_token' => 'refresh-token',
            'access_token' => 'access-token',
            'access_token_expires_at' => now()->addHour(),
        ], $override));
    }

    private function registration(): RegistrationRequest
    {
        return RegistrationRequest::query()->create([
            'profile' => 'dealer', 'name' => 'Mario Rossi', 'business_name' => 'Telefonia Rossi',
            'phone' => '3331234567', 'email' => 'mario@example.com', 'activity_type' => 'CAF',
            'region' => 'Calabria', 'municipality' => 'Reggio Calabria',
            'meeting_at' => CarbonImmutable::parse('2026-11-11 14:30'), 'meeting_manager_id' => $this->roberto->id,
            'privacy_accepted_at' => now(),
        ]);
    }

    public function test_senza_chiavi_google_resta_attivo_il_calendario_locale(): void
    {
        config(['services.google.client_id' => null]);

        $this->assertInstanceOf(LocalCalendar::class, app(CalendarGateway::class));
    }

    public function test_con_le_chiavi_google_si_usa_google_calendar(): void
    {
        $this->assertInstanceOf(GoogleCalendar::class, app(CalendarGateway::class));
    }

    public function test_gli_slot_occupati_su_google_non_sono_prenotabili(): void
    {
        $this->connect($this->roberto);
        Http::fake(['www.googleapis.com/calendar/v3/freeBusy' => Http::response(['calendars' => ['primary' => ['busy' => [
            ['start' => '2026-11-11T14:45:00+01:00', 'end' => '2026-11-11T15:30:00+01:00'],
        ]]]])]);

        $busy = app(GoogleCalendar::class)->busySlots($this->roberto, CarbonImmutable::parse('2026-11-11'));

        // 14:30-15:00 e 15:00-15:30 si sovrappongono all'impegno; 15:30 no (la fine è esclusa); 14:00 no.
        $this->assertSame(['14:30', '15:00'], $busy);
        Http::assertSent(fn (Request $r) => $r->url() === 'https://www.googleapis.com/calendar/v3/freeBusy'
            && $r->hasHeader('Authorization', 'Bearer access-token')
            && $r['items'][0]['id'] === 'primary'
            && str_starts_with($r['timeMin'], '2026-11-11T14:00:00')
            && str_starts_with($r['timeMax'], '2026-11-11T19:00:00'));
    }

    public function test_gli_orari_liberi_della_home_escludono_quelli_occupati_su_google(): void
    {
        $this->connect($this->roberto);
        Http::fake(['www.googleapis.com/calendar/v3/freeBusy' => Http::response(['calendars' => ['primary' => ['busy' => [
            ['start' => '2026-11-11T16:00:00+01:00', 'end' => '2026-11-11T17:00:00+01:00'],
        ]]]])]);

        $json = $this->getJson('/videocall/orari?data=2026-11-11&regione=Calabria')->assertOk()->json();

        $this->assertNotContains('16:00', $json['slots']);
        $this->assertNotContains('16:30', $json['slots']);
        $this->assertContains('15:30', $json['slots']);
        $this->assertContains('17:00', $json['slots']);
    }

    public function test_la_registrazione_crea_l_evento_con_il_link_meet(): void
    {
        $this->connect($this->roberto);
        Http::fake(['www.googleapis.com/calendar/v3/calendars/primary/events*' => Http::response([
            'id' => 'evt-1', 'hangoutLink' => 'https://meet.google.com/abc-defg-hij',
        ])]);
        $registration = $this->registration();

        $result = app(GoogleCalendar::class)->createMeeting($registration);

        $this->assertSame(['event_id' => 'evt-1', 'meet_url' => 'https://meet.google.com/abc-defg-hij'], $result);
        Http::assertSent(function (Request $r) {
            parse_str(parse_url($r->url(), PHP_URL_QUERY) ?? '', $q);

            return $r->method() === 'POST'
                && ($q['conferenceDataVersion'] ?? null) === '1'
                && $r['summary'] === 'Call di conoscenza: Telefonia Rossi'
                && $r['attendees'][0]['email'] === 'mario@example.com'
                && $r['conferenceData']['createRequest']['conferenceSolutionKey']['type'] === 'hangoutsMeet'
                && $r['start']['timeZone'] === 'Europe/Rome'
                && str_starts_with($r['start']['dateTime'], '2026-11-11T14:30:00')
                && str_starts_with($r['end']['dateTime'], '2026-11-11T15:00:00');
        });
    }

    public function test_il_modulo_di_registrazione_salva_evento_e_link_meet(): void
    {
        $this->connect($this->roberto);
        Http::fake([
            'www.googleapis.com/calendar/v3/freeBusy' => Http::response(['calendars' => ['primary' => ['busy' => []]]]),
            'www.googleapis.com/calendar/v3/calendars/primary/events*' => Http::response(['id' => 'evt-9', 'hangoutLink' => 'https://meet.google.com/zzz-yyyy-xxx']),
        ]);

        $this->post('/registrazione/dealer', [
            'business_name' => 'Telefonia Rossi', 'name' => 'Mario Rossi', 'phone' => '3331234567',
            'email' => 'mario@example.com', 'activity_type' => 'CAF', 'region' => 'Calabria',
            'municipality' => 'Reggio Calabria', 'meeting_date' => '2026-11-11', 'meeting_time' => '14:30', 'privacy' => '1',
        ])->assertRedirect(route('registration.sent'));

        $registration = RegistrationRequest::query()->firstOrFail();
        $this->assertSame('evt-9', $registration->google_event_id);
        $this->assertSame('https://meet.google.com/zzz-yyyy-xxx', $registration->meet_url);
    }

    public function test_il_link_meet_si_legge_anche_dai_punti_di_accesso(): void
    {
        $this->connect($this->roberto);
        Http::fake(['www.googleapis.com/calendar/v3/calendars/primary/events*' => Http::response([
            'id' => 'evt-2',
            'conferenceData' => ['entryPoints' => [
                ['entryPointType' => 'phone', 'uri' => 'tel:+39000'],
                ['entryPointType' => 'video', 'uri' => 'https://meet.google.com/qqq-wwww-eee'],
            ]],
        ])]);

        $result = app(GoogleCalendar::class)->createMeeting($this->registration());

        $this->assertSame('https://meet.google.com/qqq-wwww-eee', $result['meet_url']);
    }

    public function test_se_google_non_risponde_la_prenotazione_non_fallisce(): void
    {
        $this->connect($this->roberto);
        Http::fake(['*' => Http::response(['error' => 'boom'], 500)]);

        $gateway = app(GoogleCalendar::class);

        $this->assertSame(['event_id' => null, 'meet_url' => null], $gateway->createMeeting($this->registration()));
        $this->assertSame([], $gateway->busySlots($this->roberto, CarbonImmutable::parse('2026-11-11')));
    }

    public function test_senza_account_collegato_non_si_chiama_google(): void
    {
        Http::fake();

        $gateway = app(GoogleCalendar::class);

        $this->assertSame(['event_id' => null, 'meet_url' => null], $gateway->createMeeting($this->registration()));
        $this->assertSame([], $gateway->busySlots($this->roberto, CarbonImmutable::parse('2026-11-11')));
        Http::assertNothingSent();
    }

    public function test_il_token_scaduto_si_rinnova_con_il_token_di_aggiornamento(): void
    {
        $account = $this->connect($this->roberto, ['access_token' => 'vecchio', 'access_token_expires_at' => now()->subMinute()]);
        Http::fake([
            'oauth2.googleapis.com/token' => Http::response(['access_token' => 'nuovo', 'expires_in' => 3600]),
            'www.googleapis.com/calendar/v3/freeBusy' => Http::response(['calendars' => ['primary' => ['busy' => []]]]),
        ]);

        app(GoogleCalendar::class)->busySlots($this->roberto, CarbonImmutable::parse('2026-11-11'));

        Http::assertSent(fn (Request $r) => str_contains($r->url(), 'oauth2.googleapis.com/token')
            && $r['grant_type'] === 'refresh_token' && $r['refresh_token'] === 'refresh-token');
        Http::assertSent(fn (Request $r) => str_contains($r->url(), 'freeBusy') && $r->hasHeader('Authorization', 'Bearer nuovo'));
        $this->assertSame('nuovo', $account->fresh()->access_token);
    }

    public function test_se_google_revoca_l_accesso_il_manager_va_ricollegato(): void
    {
        $account = $this->connect($this->roberto, ['access_token' => null, 'access_token_expires_at' => null]);
        Http::fake(['oauth2.googleapis.com/token' => Http::response(['error' => 'invalid_grant'], 400)]);

        $result = app(GoogleCalendar::class)->createMeeting($this->registration());

        $this->assertNull($result['event_id']);
        $this->assertNotNull($account->fresh()->revoked_at);

        // Da qui in poi non si prova nemmeno più a chiamare Google.
        Http::fake();
        app(GoogleCalendar::class)->busySlots($this->roberto->fresh(), CarbonImmutable::parse('2026-11-11'));
        Http::assertNothingSent();
    }

    public function test_i_token_sono_cifrati_nel_database(): void
    {
        $this->connect($this->roberto);

        $raw = \DB::table('google_accounts')->first();

        $this->assertNotSame('refresh-token', $raw->refresh_token);
        $this->assertNotSame('access-token', $raw->access_token);
        $this->assertSame('refresh-token', GoogleAccount::query()->first()->refresh_token);
    }

    public function test_l_annullamento_elimina_l_evento_e_tollera_quello_gia_tolto(): void
    {
        $this->connect($this->roberto);
        Http::fake(['www.googleapis.com/calendar/v3/calendars/primary/events/*' => Http::response('', 404)]);

        app(GoogleCalendar::class)->cancelEvent($this->roberto, 'evt-1');

        Http::assertSent(fn (Request $r) => $r->method() === 'DELETE'
            && str_starts_with($r->url(), 'https://www.googleapis.com/calendar/v3/calendars/primary/events/evt-1'));
        $this->assertTrue(true); // nessuna eccezione
    }
}
