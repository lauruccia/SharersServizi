<?php

namespace App\Http\Controllers\Manager;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\Agent;
use App\Models\AreaHead;
use App\Models\Target;
use App\Services\AreaHeadEarnings;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

/** Target del mese: totale del Master, di ogni capoarea e di ogni agente (base per fatturato perso e compensi). */
class TargetController extends Controller
{
    public function index(Request $request)
    {
        $month = $this->month($request->query('mese'));
        $agents = Agent::query()->with('user')->get()->sortBy(fn ($a) => mb_strtolower($a->user->name))->values();
        $areaHeads = AreaHead::query()->with('user')->get()->sortBy(fn ($h) => mb_strtolower($h->user->name))->values();
        $targets = Target::query()->where('month', $month->toDateString())->get();

        return view('manager.targets', [
            'month' => $month,
            'master' => $targets->first(fn ($t) => $t->agent_id === null && $t->area_head_id === null),
            'areaHeads' => $areaHeads,
            'areaHeadTargets' => $targets->whereNotNull('area_head_id')->keyBy('area_head_id'),
            'areaHeadSums' => $areaHeads->mapWithKeys(fn (AreaHead $h) => [$h->id => AreaHeadEarnings::targetOf($h, $month)['sum']]),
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
            $rules["area_heads.*.$m"] = ['nullable', 'integer', 'min:0', 'max:1000000'];
        }
        $data = $request->validate($rules);
        $month = $this->month($data['month']);
        $agentIds = Agent::query()->pluck('id')->all();
        $areaHeadIds = AreaHead::query()->pluck('id')->all();

        $this->save([], $month, $data['master'] ?? [], Target::MASTER_METRICS, $request->user()->id);
        foreach ($data['agents'] ?? [] as $agentId => $values) {
            if (in_array((int) $agentId, $agentIds, true)) {
                $this->save(['agent_id' => (int) $agentId], $month, $values, Target::AGENT_METRICS, $request->user()->id);
            }
        }
        foreach ($data['area_heads'] ?? [] as $areaHeadId => $values) {
            if (in_array((int) $areaHeadId, $areaHeadIds, true)) {
                $this->save(['area_head_id' => (int) $areaHeadId], $month, $values, Target::AGENT_METRICS, $request->user()->id);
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
            $exists = Target::query()->where('month', $month->toDateString())->where('agent_id', $t->agent_id)->where('area_head_id', $t->area_head_id)->exists();
            if (! $exists) {
                Target::query()->create(['month' => $month->toDateString(), 'updated_by' => $request->user()->id]
                    + $t->only(['agent_id', 'area_head_id', ...array_keys(Target::METRICS)]));
                $copied++;
            }
        }

        return redirect()->route('manager.targets', ['mese' => $month->format('Y-m')])->with('status', "Copiati $copied target dal mese precedente.");
    }

    /** @param  array{agent_id?: int, area_head_id?: int}  $owner  vuoto = Master */
    private function save(array $owner, Carbon $month, array $values, array $metrics, int $userId): void
    {
        $values = array_intersect_key($values, array_flip($metrics));
        $filled = array_filter($values, fn ($v) => $v !== null && $v !== '');
        $owner += ['agent_id' => null, 'area_head_id' => null];
        $target = Target::query()->where('month', $month->toDateString())->where($owner)->first();
        if (! $filled) {
            $target?->delete();

            return;
        }
        $attrs = ['updated_by' => $userId];
        foreach ($metrics as $m) {
            $attrs[$m] = isset($values[$m]) && $values[$m] !== '' ? (int) $values[$m] : null;
        }
        $target ? $target->update($attrs) : Target::query()->create($attrs + $owner + ['month' => $month->toDateString()]);
    }

    private function month(?string $value): Carbon
    {
        if ($value && preg_match('/^\d{4}-\d{2}$/', $value)) {
            return Carbon::createFromFormat('Y-m-d', $value.'-01')->startOfDay();
        }

        return now()->startOfMonth()->startOfDay();
    }
}
