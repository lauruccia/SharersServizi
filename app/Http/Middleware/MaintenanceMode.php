<?php

namespace App\Http\Middleware;

use App\Support\Maintenance;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Con la manutenzione attiva il sito risponde 503 a tutti, tranne:
 * - admin e superadmin già entrati (così possono lavorare e spegnere la manutenzione);
 * - le pagine di accesso e recupero, così un admin può entrare anche a sito chiuso.
 */
class MaintenanceMode
{
    private const OPEN_PATHS = ['up', 'accedi', 'esci', 'password/*', 'recupero-accesso', 'recupero-accesso/*'];

    public function handle(Request $request, Closure $next): Response
    {
        if (! Maintenance::active() || $request->is(...self::OPEN_PATHS)) {
            return $next($request);
        }

        $user = $request->user();
        if ($user && $user->active && $user->isBackOffice()) {
            return $next($request);
        }

        $info = Maintenance::data();
        if ($request->expectsJson()) {
            return response()->json(['message' => $info['message'] ?? 'Sito in manutenzione.'], 503, ['Retry-After' => 3600]);
        }

        return response()->view('maintenance', ['message' => $info['message']], 503, ['Retry-After' => 3600]);
    }
}
