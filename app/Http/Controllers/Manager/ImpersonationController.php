<?php

namespace App\Http\Controllers\Manager;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/**
 * «Accedi come»: l'admin entra nell'area di un altro utente per vedere ciò che vede lui.
 * Niente password: la sessione passa all'utente e ricorda chi l'ha avviata (impersonator_id).
 * Ogni avvio e ogni fine sono nel registro delle attività, e le azioni fatte nel frattempo portano l'id dell'admin.
 */
class ImpersonationController extends Controller
{
    public const SESSION_KEY = 'impersonator_id';

    public function start(Request $request, User $user)
    {
        $admin = $request->user();
        abort_if($request->session()->has(self::SESSION_KEY), 403, 'Torna prima al tuo account.');
        abort_unless($admin->canImpersonate($user), 403);

        ActivityLog::record('user.impersonation_started', $user);

        Auth::login($user);
        $request->session()->regenerate();
        $request->session()->put(self::SESSION_KEY, $admin->id);

        return redirect()->route($user->homeRoute())->with('status', 'Stai operando come '.$user->name.'.');
    }

    public function stop(Request $request)
    {
        $adminId = $request->session()->get(self::SESSION_KEY);
        abort_unless($adminId, 403);

        $impersonated = $request->user();
        $admin = User::query()->find($adminId);

        if (! $admin || ! $admin->active || ! $admin->isBackOffice()) {
            Auth::logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return redirect()->route('login');
        }

        Auth::login($admin);
        $request->session()->forget(self::SESSION_KEY);
        $request->session()->regenerate();
        ActivityLog::record('user.impersonation_stopped', $impersonated);

        return redirect()->route('manager.network')->with('status', 'Sei tornato al tuo account.');
    }
}
