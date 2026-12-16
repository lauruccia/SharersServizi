<?php

namespace App\Http\Controllers;

use App\Models\Agent;
use App\Services\AgentEarnings;
use App\Services\TierProgress;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

/**
 * Avanzamento scaglioni: dealer, agenti, capoarea e back office vedono a che scaglione sono e quanto manca al successivo,
 * per sé e per chi sta sotto di loro (scope visibleTo).
 */
class TierProgressController extends Controller
{
    public function index(Request $request, TierProgress $progress, AgentEarnings $earnings)
    {
        $user = $request->user();
        $month = preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', (string) $request->query('mese'))
            ? Carbon::createFromFormat('!Y-m', $request->query('mese')) : now()->startOfMonth();
        $lines = $progress->dealers($user, $month);
        if ($request->query('vicini')) {
            $lines = $lines->filter(fn ($l) => ! $l['max'] && $l['done'] > 0)->values();
        }

        // Agenti: l'agente vede sé stesso, il capoarea i suoi agenti, il back office tutti.
        $agents = $user->role === 'dealer' ? collect() : Agent::query()->visibleTo($user)->with('user')->get()->sortBy('user.name')->values();

        return view('production.progress', [
            'month' => $month,
            'lines' => $lines->sortBy([['missing', 'asc'], ['extra', 'desc']])->values(),
            'agentRows' => $agents->map(fn (Agent $a) => ['agent' => $a, 'res' => $earnings->month($a, $month)]),
            'onlyClose' => (bool) $request->query('vicini'),
        ]);
    }
}
