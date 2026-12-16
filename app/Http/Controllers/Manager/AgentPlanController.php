<?php

namespace App\Http\Controllers\Manager;

use App\Http\Controllers\Controller;
use App\Models\Agent;
use App\Services\AgentEarnings;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

/** Compensi agenti: piano modificabile, resoconto del mese per tutti gli agenti e andamento mese per mese del singolo agente. */
class AgentPlanController extends Controller
{
    public function index(Request $request, AgentEarnings $earnings)
    {
        $month = $this->month($request->query('mese'));
        $agents = Agent::query()->with('user')->get()->sortBy(fn ($a) => mb_strtolower($a->user->name))->values();

        return view('manager.agent-plan', [
            'month' => $month,
            'rows' => $agents->map(fn (Agent $a) => ['agent' => $a, 'res' => $earnings->month($a, $month)]),
        ]);
    }

    public function show(Request $request, Agent $agent, AgentEarnings $earnings)
    {
        $until = $this->month($request->query('mese'));

        return view('manager.agent-detail', [
            'agent' => $agent->load('user'),
            'until' => $until,
            'ytd' => $earnings->yearToDate($agent, $until),
        ]);
    }

    private function month(?string $value): Carbon
    {
        return $value && preg_match('/^\d{4}-\d{2}$/', $value)
            ? Carbon::createFromFormat('Y-m-d', $value.'-01')->startOfDay()
            : now()->startOfMonth()->startOfDay();
    }
}
