<?php

namespace App\Http\Controllers\Manager;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Services\GoogleAuthException;
use App\Services\GoogleOAuth;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/** Ognuno collega il proprio Google (Roberto il suo, Stefania il suo): da quel momento le call finiscono sul loro calendario con il link Meet. */
class GoogleController extends Controller
{
    public function index(GoogleOAuth $google)
    {
        return view('manager.google', [
            'configured' => $google->configured(),
            'account' => auth()->user()->googleAccount,
            'redirectUri' => $google->redirectUri(),
        ]);
    }

    public function connect(GoogleOAuth $google)
    {
        if (! $google->configured()) {
            return redirect()->route('manager.google')->withErrors(['google' => 'Le chiavi Google non sono ancora nel file .env: vedi le istruzioni in questa pagina.']);
        }
        $state = Str::random(40);
        session(['google_oauth_state' => $state]);

        return redirect()->away($google->authUrl($state));
    }

    public function callback(Request $request, GoogleOAuth $google)
    {
        $expected = $request->session()->pull('google_oauth_state');
        if (! $expected || ! hash_equals($expected, (string) $request->query('state'))) {
            return redirect()->route('manager.google')->withErrors(['google' => 'Collegamento scaduto o non valido: riprova.']);
        }
        if ($request->query('error') || ! $request->query('code')) {
            return redirect()->route('manager.google')->withErrors(['google' => 'Google non ha concesso l\'accesso al calendario. Per attivare le call con Meet devi accettare.']);
        }

        try {
            $account = $google->connect(auth()->user(), (string) $request->query('code'));
        } catch (GoogleAuthException $e) {
            return redirect()->route('manager.google')->withErrors(['google' => $e->getMessage()]);
        }
        ActivityLog::record('google.connected', auth()->user());

        return redirect()->route('manager.google')->with('status', 'Google Calendar collegato ('.$account->google_email.'): le nuove call compariranno sul tuo calendario con il link Meet.');
    }

    public function disconnect(GoogleOAuth $google)
    {
        if ($account = auth()->user()->googleAccount) {
            $google->disconnect($account);
            ActivityLog::record('google.disconnected', auth()->user());
        }

        return redirect()->route('manager.google')->with('status', 'Google Calendar scollegato.');
    }
}
