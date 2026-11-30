<?php

namespace App\Http\Controllers\Manager;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Services\GoogleAuthException;
use App\Services\GoogleOAuth;
use App\Services\GoogleSync;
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
            // Le istruzioni di configurazione sono solo per Laura: Roberto e Stefania vedono solo il pulsante.
            'canConfigure' => auth()->user()->role === \App\Models\User::ROLE_SUPERADMIN,
        ]);
    }

    public function connect(GoogleOAuth $google)
    {
        if (! $google->configured()) {
            return redirect()->route('manager.google')->withErrors(['google' => 'Il collegamento non è ancora pronto: avvisa Laura.']);
        }
        $state = Str::random(40);
        session(['google_oauth_state' => $state]);

        return redirect()->away($google->authUrl($state));
    }

    public function callback(Request $request, GoogleOAuth $google, GoogleSync $sync)
    {
        $expected = $request->session()->pull('google_oauth_state');
        if (! $expected || ! hash_equals($expected, (string) $request->query('state'))) {
            return redirect()->route('manager.google')->withErrors(['google' => 'Collegamento scaduto o non valido: riprova.']);
        }
        if ($request->query('error') || ! $request->query('code')) {
            return redirect()->route('manager.google')->withErrors(['google' => 'Non hai dato il consenso su Google, quindi il calendario non è stato collegato. Riprova e premi «Consenti».']);
        }

        try {
            $account = $google->connect(auth()->user(), (string) $request->query('code'));
        } catch (GoogleAuthException $e) {
            return redirect()->route('manager.google')->withErrors(['google' => $e->getMessage()]);
        }
        ActivityLog::record('google.connected', auth()->user());
        // Le call già prenotate prima del collegamento finiscono subito sul calendario, con il link Meet.
        $synced = $sync->syncManager(auth()->user()->fresh(), 0);

        $status = 'Fatto! Google Calendar è collegato ('.$account->google_email.'): le call compariranno sul tuo calendario con il link Meet.';
        if ($synced['created'] > 0) {
            $status .= ' Ho messo sul calendario anche '.$synced['created'].($synced['created'] === 1 ? ' call già prenotata.' : ' call già prenotate.');
        }

        return redirect()->route('manager.google')->with('status', $status);
    }

    /** «Aggiorna ora»: allinea subito le call con il proprio calendario, senza aspettare il controllo automatico. */
    public function sync(GoogleSync $sync)
    {
        $r = $sync->syncManager(auth()->user(), 0);
        $changes = $r['cancelled'] + $r['moved'] + $r['created'];

        return redirect()->route('manager.google')->with('status', $changes
            ? 'Calendario aggiornato: '.$changes.($changes === 1 ? ' modifica trovata.' : ' modifiche trovate.')
            : 'Il calendario è già allineato: nessuna modifica.');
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
