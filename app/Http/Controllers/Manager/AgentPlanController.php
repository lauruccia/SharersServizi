<?php

namespace App\Http\Controllers\Manager;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\Agent;
use App\Services\AgentEarnings;
use App\Services\AgentPlan;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

/** Compensi agenti: piano modificabile, resoconto del mese per tutti gli agenti e andamento mese per mese del singolo agente. */
class AgentPlanController extends Controller
{
    public function index(Request $request, AgentEarnings $earnings)
    {
        $month = $this->month($request->query('mese'));
        $plan = AgentPlan::get();
        $agents = Agent::query()->with('user')->get()->sortBy(fn ($a) => mb_strtolower($a->user->name))->values();

        return view('manager.agent-plan', [
            'month' => $month,
            'plan' => $plan,
            'rows' => $agents->map(fn (Agent $a) => ['agent' => $a, 'res' => $earnings->month($a, $month, $plan)]),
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

    public function update(Request $request)
    {
        $data = $request->validate([
            'fixed' => ['required', 'numeric', 'min:0', 'max:100000'],
            'bonus' => ['required', 'numeric', 'min:0', 'max:100000'],
            'quarterly' => ['required', 'numeric', 'min:0', 'max:100000'],
            'productive_min' => ['required', 'integer', 'min:1', 'max:1000'],
            'bands' => ['required', 'array', 'min:1', 'max:10'],
            'bands.*.from' => ['required', 'numeric', 'min:0', 'max:1000'],
            'bands.*.sim' => ['required', 'numeric', 'min:0', 'max:10000'],
            'bands.*.luce_gas' => ['required', 'numeric', 'min:0', 'max:10000'],
            'bands.*.fibra' => ['required', 'numeric', 'min:0', 'max:10000'],
        ]);
        $bands = array_values(array_map(fn ($b) => array_map('floatval', $b), $data['bands']));
        if (! collect($bands)->contains(fn ($b) => $b['from'] == 0)) {
            return back()->withErrors(['bands' => 'Serve una fascia che parte da 0%.'])->withInput();
        }
        AgentPlan::save([
            'fixed' => (float) $data['fixed'], 'bonus' => (float) $data['bonus'], 'quarterly' => (float) $data['quarterly'],
            'productive_min' => (int) $data['productive_min'], 'bands' => $bands,
        ]);
        ActivityLog::record('agent_plan.updated', null, AgentPlan::get());

        return back()->with('status', 'Piano compensi agenti salvato.');
    }

    private function month(?string $value): Carbon
    {
        return $value && preg_match('/^\d{4}-\d{2}$/', $value)
            ? Carbon::createFromFormat('Y-m-d', $value.'-01')->startOfDay()
            : now()->startOfMonth()->startOfDay();
    }
}
