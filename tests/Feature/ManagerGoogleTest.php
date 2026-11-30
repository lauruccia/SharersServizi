<?php

namespace Tests\Feature;

use App\Models\Dealer;
use App\Models\GoogleAccount;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class ManagerGoogleTest extends TestCase
{
    use RefreshDatabase;

    private const SCOPE = 'https://www.googleapis.com/auth/calendar';

    private User $roberto;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->roberto = User::query()->where('username', 'roberto')->firstOrFail();
        $this->roberto->update(['must_change_password' => false]);
    }

    private function configure(): void
    {
        config(['services.google.client_id' => 'client-id', 'services.google.client_secret' => 'client-secret']);
    }

    public function test_senza_chiavi_i_manager_non_vedono_istruzioni_tecniche(): void
    {
        $this->actingAs($this->roberto)->get('/manager/google')->assertOk()
            ->assertSee('Non attivo')->assertSee('Laura deve ancora completare')
            ->assertDontSee('Google Calendar API')->assertDontSee('GOOGLE_CLIENT_ID');
    }

    public function test_senza_chiavi_laura_vede_la_configurazione(): void
    {
        $laura = User::factory()->create(['role' => User::ROLE_SUPERADMIN, 'must_change_password' => false]);

        $this->actingAs($laura)->get('/manager/google')->assertOk()
            ->assertSee('Non attivo')->assertSee('Google Calendar API')->assertSee(url('/manager/google/callback'));
    }

    public function test_con_le_chiavi_si_puo_collegare(): void
    {
        $this->configure();

        $this->actingAs($this->roberto)->get('/manager/google')->assertOk()->assertSee('Collega il mio Google');
    }

    public function test_il_collegamento_porta_a_google_con_lo_state(): void
    {
        $this->configure();

        $res = $this->actingAs($this->roberto)->get('/manager/google/collega');

        $location = $res->headers->get('Location');
        $this->assertStringStartsWith('https://accounts.google.com/o/oauth2/v2/auth?', $location);
        parse_str(parse_url($location, PHP_URL_QUERY), $q);
        $this->assertSame('client-id', $q['client_id']);
        $this->assertSame(url('/manager/google/callback'), $q['redirect_uri']);
        $this->assertSame('offline', $q['access_type']);
        $this->assertSame('https://www.googleapis.com/auth/calendar', $q['scope']);
        $this->assertSame(session('google_oauth_state'), $q['state']);
    }

    public function test_il_ritorno_da_google_salva_l_account(): void
    {
        $this->configure();
        Http::fake([
            'oauth2.googleapis.com/token' => Http::response(['access_token' => 'at', 'refresh_token' => 'rt', 'expires_in' => 3600, 'scope' => self::SCOPE]),
            'www.googleapis.com/calendar/v3/calendars/primary' => Http::response(['id' => 'roberto.rossi@gmail.com']),
        ]);

        $this->actingAs($this->roberto)->withSession(['google_oauth_state' => 'stato-ok'])
            ->get('/manager/google/callback?code=codice&state=stato-ok')
            ->assertRedirect(route('manager.google'))->assertSessionHas('status');

        $account = GoogleAccount::query()->where('user_id', $this->roberto->id)->firstOrFail();
        $this->assertSame('roberto.rossi@gmail.com', $account->google_email);
        $this->assertSame('rt', $account->refresh_token);
        $this->assertTrue($account->isUsable());
        Http::assertSent(fn ($r) => str_contains($r->url(), 'oauth2.googleapis.com/token') && $r['code'] === 'codice' && $r['grant_type'] === 'authorization_code');
    }

    public function test_state_sbagliato_o_assente_e_rifiutato(): void
    {
        $this->configure();
        Http::fake();

        $this->actingAs($this->roberto)->withSession(['google_oauth_state' => 'giusto'])
            ->get('/manager/google/callback?code=codice&state=sbagliato')->assertSessionHasErrors('google');
        $this->get('/manager/google/callback?code=codice')->assertSessionHasErrors('google');

        $this->assertSame(0, GoogleAccount::query()->count());
        Http::assertNothingSent();
    }

    public function test_se_google_nega_l_accesso_non_si_salva_nulla(): void
    {
        $this->configure();
        Http::fake();

        $this->actingAs($this->roberto)->withSession(['google_oauth_state' => 's'])
            ->get('/manager/google/callback?error=access_denied&state=s')->assertSessionHasErrors('google');

        $this->assertSame(0, GoogleAccount::query()->count());
    }

    public function test_senza_token_di_aggiornamento_il_collegamento_fallisce(): void
    {
        $this->configure();
        Http::fake(['oauth2.googleapis.com/token' => Http::response(['access_token' => 'at', 'expires_in' => 3600, 'scope' => self::SCOPE])]);

        $this->actingAs($this->roberto)->withSession(['google_oauth_state' => 's'])
            ->get('/manager/google/callback?code=c&state=s')->assertSessionHasErrors('google');

        $this->assertSame(0, GoogleAccount::query()->count());
    }

    public function test_se_si_toglie_la_spunta_del_calendario_non_si_salva_nulla(): void
    {
        $this->configure();
        Http::fake(['oauth2.googleapis.com/token' => Http::response(['access_token' => 'at', 'refresh_token' => 'rt', 'expires_in' => 3600, 'scope' => 'openid'])]);

        $this->actingAs($this->roberto)->withSession(['google_oauth_state' => 's'])
            ->get('/manager/google/callback?code=c&state=s')
            ->assertSessionHasErrors(['google' => 'Nella pagina di Google devi lasciare attiva la casella del calendario. Riprova e non togliere nessuna spunta.']);

        $this->assertSame(0, GoogleAccount::query()->count());
    }

    public function test_dopo_il_collegamento_le_call_gia_prenotate_vanno_sul_calendario(): void
    {
        $this->configure();
        \Carbon\CarbonImmutable::setTestNow('2026-11-10 09:00:00');
        \Carbon\Carbon::setTestNow('2026-11-10 09:00:00');
        \App\Models\RegistrationRequest::query()->create([
            'profile' => 'dealer', 'name' => 'Mario Rossi', 'business_name' => 'Telefonia Rossi', 'phone' => '333', 'email' => 'm@example.com',
            'region' => 'Calabria', 'meeting_at' => '2026-11-11 14:30:00', 'meeting_manager_id' => $this->roberto->id,
            'privacy_accepted_at' => now(), 'created_at' => now()->subDay(),
        ]);
        Http::fake([
            'oauth2.googleapis.com/token' => Http::response(['access_token' => 'at', 'refresh_token' => 'rt', 'expires_in' => 3600, 'scope' => self::SCOPE]),
            'www.googleapis.com/calendar/v3/calendars/primary/events*' => Http::response(['id' => 'evt-9', 'hangoutLink' => 'https://meet.google.com/aaa-bbbb-ccc']),
            'www.googleapis.com/calendar/v3/calendars/primary' => Http::response(['id' => 'roberto.rossi@gmail.com']),
        ]);

        $this->actingAs($this->roberto)->withSession(['google_oauth_state' => 's'])
            ->get('/manager/google/callback?code=c&state=s')->assertSessionHas('status', fn ($m) => str_contains($m, '1 call già prenotata'));

        $reg = \App\Models\RegistrationRequest::query()->firstOrFail();
        $this->assertSame('evt-9', $reg->google_event_id);
        $this->assertSame('https://meet.google.com/aaa-bbbb-ccc', $reg->meet_url);
    }

    public function test_il_pulsante_aggiorna_ora_controlla_il_calendario(): void
    {
        $this->configure();
        GoogleAccount::query()->create(['user_id' => $this->roberto->id, 'google_email' => 'r@gmail.com', 'refresh_token' => 'rt', 'access_token' => 'at', 'access_token_expires_at' => now()->addHour()]);
        Http::fake();

        $this->actingAs($this->roberto)->post('/manager/google/aggiorna')
            ->assertRedirect(route('manager.google'))->assertSessionHas('status', 'Il calendario è già allineato: nessuna modifica.');

        $this->assertNotNull(GoogleAccount::query()->first()->last_synced_at);
    }

    public function test_l_avviso_porta_dritto_a_google(): void
    {
        $this->configure();

        $this->actingAs($this->roberto)->get('/manager')->assertSee(route('manager.google.connect'), false);
    }

    public function test_si_scollega_e_si_revoca_su_google(): void
    {
        $this->configure();
        GoogleAccount::query()->create(['user_id' => $this->roberto->id, 'google_email' => 'r@gmail.com', 'refresh_token' => 'rt']);
        Http::fake(['oauth2.googleapis.com/revoke' => Http::response('')]);

        $this->actingAs($this->roberto)->post('/manager/google/scollega')->assertRedirect(route('manager.google'));

        $this->assertSame(0, GoogleAccount::query()->count());
        Http::assertSent(fn ($r) => str_contains($r->url(), '/revoke') && $r['token'] === 'rt');
    }

    public function test_un_account_revocato_chiede_di_ricollegare(): void
    {
        $this->configure();
        GoogleAccount::query()->create(['user_id' => $this->roberto->id, 'google_email' => 'r@gmail.com', 'refresh_token' => 'rt', 'revoked_at' => now()]);

        $this->actingAs($this->roberto)->get('/manager/google')->assertSee('Da ricollegare');
        $this->get('/manager')->assertSee('Google Calendar non è collegato');
    }

    public function test_l_avviso_non_compare_a_chi_e_collegato(): void
    {
        $this->configure();
        GoogleAccount::query()->create(['user_id' => $this->roberto->id, 'google_email' => 'r@gmail.com', 'refresh_token' => 'rt']);

        $this->actingAs($this->roberto)->get('/manager')->assertDontSee('Google Calendar non è collegato');
    }

    public function test_solo_i_manager_entrano(): void
    {
        $u = User::factory()->create(['role' => 'dealer']);
        Dealer::query()->create(['user_id' => $u->id, 'business_name' => 'Negozio']);

        $this->actingAs($u)->get('/manager/google')->assertForbidden();
        $this->post('/manager/google/scollega')->assertForbidden();
    }
}
