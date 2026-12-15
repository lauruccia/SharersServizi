<?php

namespace App\Http\Controllers\Manager;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\Agent;
use App\Models\Target;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

/** Target del mese: totale del Master e target di ogni agente (base per fatturato perso e compensi agenti). */
class TargetController extends Controller
{
    public function index(Request $request)
    {
        $month = $this->month($request->query('mese'));
        $agents = Agent::query()->with('user')->get()->sortBy(fn ($a) => mb_strtolower($a->user->name))->values();
        $targets = Target::query()->where('month', $month->toDateString())->get();

        return view('manager.targets', [
            'month' => $month,
            'master' => $targets->firstWhere('agent_id', null),
            'agentTargets' => $targets->whereNotNull('agent_id')->keyBy('agent_id'),
            'agents' => $agents,
            'previousMonthHasTargets' => Target::query()->where('month', $month->copy()->subMonth()->toDateString())->exists(),
        ]);
    }

    public function update(Request $request)
    {
        $rules = ['month' => ['required', 'date_format:Y-m']];
        foreach (Target::MASTER_METRICS as $m) {
            $rules["master.$m"] = ['nullable', 'integer', 'min:0', 'max:1000000'];
        }
        foreach (Target::AGENT_METRICS as $m) {
            $rules["agents.*.$m"] = ['nullable', 'integer', 'min:0', 'max:1000000'];
        }
        $data = $request->validate($rules);
        $month = $this->month($data['month']);
        $agentIds = Agent::query()->pluck('id')->all();

        $this->save(null, $month, $data['master'] ?? [], Target::MASTER_METRICS, $request->user()->id);
        foreach ($data['agents'] ?? [] as $agentId => $values) {
            if (in_array((int) $agentId, $agentIds, true)) {
                $this->save((int) $agentId, $month, $values, Target::AGENT_METRICS, $request->user()->id);
            }
        }
        ActivityLog::record('targets.updated', null, ['month' => $month->format('Y-m')]);

        return redirect()->route('manager.targets', ['mese' => $month->format('Y-m')])->with('status', 'Target di '.$month->translatedFormat('F Y').' salvati.');
    }

    /** Copia nel mese i target del mese precedente (solo dove non ce ne sono ancora). */
    public function copyPrevious(Request $request)
    {
        $month = $this->month($request->input('month'));
        $copied = 0;
        foreach (Target::query()->where('month', $month->copy()->subMonth()->toDateString())->get() as $t) {
            $exists = Target::query()->where('month', $month->toDateString())->where('agent_id', $t->agent_id)->exists();
            if (! $exists) {
                Target::query()->create(['month' => $month->toDateString(), 'updated_by' => $request->user()->id]
                    + $t->only(['agent_id', ...array_keys(Target::METRICS)]));
                $copied++;
            }
        }

        return redirect()->route('manager.targets', ['mese' => $month->format('Y-m')])->with('status', "Copiati $copied target dal mese precedente.");
    }

    private function save(?int $agentId, Carbon $month, array $values, array $metrics, int $userId): void
    {
        $values = array_intersect_key($values, array_flip($metrics));
        $filled = array_filter($values, fn ($v) => $v !== null && $v !== '');
        $target = Target::query()->where('month', $month->toDateString())->where('agent_id', $agentId)->first();
        if (! $filled) {
            $target?->delete();

            return;
        }
        $attrs = ['updated_by' => $userId];
        foreach ($metrics as $m) {
            $attrs[$m] = isset($values[$m]) && $values[$m] !== '' ? (int) $values[$m] : null;
        }
        $target ? $target->update($attrs) : Target::query()->create($attrs + ['month' => $month->toDateString(), 'agent_id' => $agentId]);
    }

    private function month(?string $value): Carbon
    {
        if ($value && preg_match('/^\d{4}-\d{2}$/', $value)) {
            return Carbon::createFromFormat('Y-m-d', $value.'-01')->startOfDay();
        }

        return now()->startOfMonth()->startOfDay();
    }
}
