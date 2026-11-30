<?php

namespace App\Services;

use App\Models\GoogleAccount;
use App\Models\User;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Accesso a Google per conto di Roberto e Stefania (OAuth 2.0).
 * Le chiamate sono HTTP semplici: sul server non serve Composer né alcuna libreria Google.
 */
class GoogleOAuth
{
    private const AUTH_URL = 'https://accounts.google.com/o/oauth2/v2/auth';

    private const TOKEN_URL = 'https://oauth2.googleapis.com/token';

    private const PRIMARY_CALENDAR_URL = 'https://www.googleapis.com/calendar/v3/calendars/primary';

    /** Le chiavi del progetto Google Cloud sono nel file .env? */
    public function configured(): bool
    {
        return filled(config('services.google.client_id')) && filled(config('services.google.client_secret'));
    }

    public function redirectUri(): string
    {
        return config('services.google.redirect') ?: url('/manager/google/callback');
    }

    public function authUrl(string $state): string
    {
        return self::AUTH_URL.'?'.http_build_query([
            'client_id' => config('services.google.client_id'),
            'redirect_uri' => $this->redirectUri(),
            'response_type' => 'code',
            'scope' => config('services.google.scope'),
            'access_type' => 'offline', // serve il token di aggiornamento
            'prompt' => 'consent',      // lo rimanda anche se l'account era già stato collegato
            'include_granted_scopes' => 'true',
            'state' => $state,
        ]);
    }

    /** Scambia il codice restituito da Google con i token e li salva per il manager. */
    public function connect(User $manager, string $code): GoogleAccount
    {
        $res = Http::asForm()->timeout(15)->post(self::TOKEN_URL, [
            'code' => $code,
            'client_id' => config('services.google.client_id'),
            'client_secret' => config('services.google.client_secret'),
            'redirect_uri' => $this->redirectUri(),
            'grant_type' => 'authorization_code',
        ]);
        if ($res->failed() || ! $res->json('access_token')) {
            Log::warning('Google OAuth: codice non accettato ('.($res->json('error') ?? $res->status()).')');
            throw new GoogleAuthException('Il collegamento non è andato a buon fine. Riprova a premere «Collega il mio Google»; se succede ancora avvisa Laura.');
        }

        // Google lascia togliere la spunta al permesso del calendario: senza, le call non finirebbero sul calendario.
        if (! str_contains((string) $res->json('scope'), 'auth/calendar')) {
            throw new GoogleAuthException('Nella pagina di Google devi lasciare attiva la casella del calendario. Riprova e non togliere nessuna spunta.');
        }

        $existing = $manager->googleAccount;
        $refresh = $res->json('refresh_token') ?: $existing?->refresh_token;
        if (! $refresh) {
            throw new GoogleAuthException('Google non ha completato il collegamento. Riprova a premere «Collega il mio Google».');
        }

        // L'identificativo del calendario principale è l'indirizzo Gmail dell'account.
        $email = Http::withToken($res->json('access_token'))->acceptJson()->timeout(15)->get(self::PRIMARY_CALENDAR_URL)->json('id');

        return GoogleAccount::query()->updateOrCreate(['user_id' => $manager->id], [
            'google_email' => $email ?: $manager->email,
            'refresh_token' => $refresh,
            'access_token' => $res->json('access_token'),
            'access_token_expires_at' => now()->addSeconds((int) $res->json('expires_in', 3600)),
            'revoked_at' => null,
        ]);
    }

    /** Un token valido: quello salvato, oppure uno nuovo ottenuto con il token di aggiornamento. */
    public function accessToken(GoogleAccount $account): string
    {
        if ($account->access_token && $account->access_token_expires_at?->greaterThan(now()->addMinute())) {
            return $account->access_token;
        }

        $res = Http::asForm()->timeout(15)->post(self::TOKEN_URL, [
            'client_id' => config('services.google.client_id'),
            'client_secret' => config('services.google.client_secret'),
            'refresh_token' => $account->refresh_token,
            'grant_type' => 'refresh_token',
        ]);
        if ($res->failed() || ! $res->json('access_token')) {
            if ($res->json('error') === 'invalid_grant') {
                // Accesso revocato o scaduto: il manager deve ricollegare Google dall'area manager.
                $account->update(['revoked_at' => now()]);
            }
            Log::warning('Google OAuth: rinnovo accesso non riuscito ('.($res->json('error') ?? $res->status()).')');
            throw new GoogleAuthException('Impossibile rinnovare l\'accesso a Google.');
        }

        $account->update([
            'access_token' => $res->json('access_token'),
            'access_token_expires_at' => now()->addSeconds((int) $res->json('expires_in', 3600)),
        ]);

        return $account->access_token;
    }

    /** Toglie il collegamento (e, se possibile, revoca anche il permesso lato Google). */
    public function disconnect(GoogleAccount $account): void
    {
        try {
            Http::asForm()->timeout(10)->post('https://oauth2.googleapis.com/revoke', ['token' => $account->refresh_token]);
        } catch (\Throwable) {
            // Se Google non risponde il collegamento si toglie lo stesso dal portale.
        }
        $account->delete();
    }
}
