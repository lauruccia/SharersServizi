<?php

namespace App\Http\Controllers;

use App\Models\ActivityLog;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/**
 * Recupero accesso del back office quando non si ricordano più i dati (senza terminale).
 * Funziona solo se nel .env c'è RECOVERY_KEY (almeno 20 caratteri): si scrive dal File Manager di cPanel
 * e va TOLTA dal .env a lavoro finito. Con la chiave giusta si vedono gli accessi admin/superadmin
 * e si può dare a uno di loro una nuova password provvisoria (da cambiare al primo accesso).
 */
class RecoveryController extends Controller
{
    private const SESSION_KEY = 'recovery_until';

    public function show(Request $request)
    {
        $this->ensureEnabled();

        if (! $this->unlocked($request)) {
            return view('auth.recovery-key');
        }

        return view('auth.recovery', [
            'accounts' => User::query()->whereIn('role', [User::ROLE_SUPERADMIN, User::ROLE_ADMIN])->orderBy('role', 'desc')->orderBy('username')->get(),
            'hasSuperadmin' => User::query()->where('role', User::ROLE_SUPERADMIN)->where('active', true)->exists(),
        ]);
    }

    public function unlock(Request $request)
    {
        $this->ensureEnabled();
        $data = $request->validate(['key' => ['required', 'string']]);

        if (! hash_equals((string) config('effepi.recovery_key'), $data['key'])) {
            return back()->withErrors(['key' => 'Chiave non corretta.']);
        }
        $request->session()->put(self::SESSION_KEY, now()->addMinutes(15)->getTimestamp());

        return redirect()->route('recovery');
    }

    public function reset(Request $request, User $user)
    {
        $this->ensureEnabled();
        abort_unless($this->unlocked($request), 403);
        abort_unless($user->isBackOffice(), 404);

        $password = $this->temporaryPassword();
        $user->forceFill(['password' => $password, 'must_change_password' => true, 'active' => true, 'remember_token' => Str::random(60)])->save();
        ActivityLog::record('recovery.reset', $user, ['by' => 'recupero accesso']);

        return redirect()->route('recovery')->with('recovered', ['username' => $user->username, 'email' => $user->email, 'password' => $password]);
    }

    /** Se non esiste nessun superadmin attivo, permette di crearne o ripristinarne uno. */
    public function createSuperadmin(Request $request)
    {
        $this->ensureEnabled();
        abort_unless($this->unlocked($request), 403);
        abort_if(User::query()->where('role', User::ROLE_SUPERADMIN)->where('active', true)->exists(), 403);

        $data = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'username' => ['required', 'string', 'max:50', 'alpha_dash'],
            'email' => ['required', 'email', 'max:150'],
        ]);

        $password = $this->temporaryPassword();
        $user = User::query()->where('username', $data['username'])->first() ?? new User;
        abort_if($user->exists && ! $user->isBackOffice(), 422, 'Questo nome utente è già usato da un altro tipo di account.');
        $user->forceFill([
            'name' => $data['name'], 'username' => $data['username'], 'email' => $data['email'],
            'password' => $password, 'role' => User::ROLE_SUPERADMIN, 'must_change_password' => true, 'active' => true,
        ])->save();
        ActivityLog::record('recovery.superadmin', $user);

        return redirect()->route('recovery')->with('recovered', ['username' => $user->username, 'email' => $user->email, 'password' => $password]);
    }

    private function ensureEnabled(): void
    {
        $key = (string) config('effepi.recovery_key');
        abort_if(strlen($key) < 20, 404);
    }

    private function unlocked(Request $request): bool
    {
        return (int) $request->session()->get(self::SESSION_KEY, 0) > now()->getTimestamp();
    }

    private function temporaryPassword(): string
    {
        return Str::password(12, symbols: false).random_int(10, 99);
    }
}
