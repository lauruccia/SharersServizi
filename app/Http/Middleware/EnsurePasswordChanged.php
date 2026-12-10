<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Con la password provvisoria si può solo andare a cambiarla. */
class EnsurePasswordChanged
{
    public function handle(Request $request, Closure $next): Response
    {
        // Chi sta operando come un altro utente (accesso da admin) non deve cambiargli la password.
        if ($request->user()?->must_change_password && ! $request->session()->has('impersonator_id')) {
            return redirect()->route('password.change');
        }

        return $next($request);
    }
}
