<?php

namespace App\Http\Controllers\Manager;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Services\MasterEarnings;
use App\Services\MasterPlan;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

/**
 * Guadagni del Master (richiesta di Laura del 21/12/2026): superadmin e admin vedono quanto guadagna Effepi dal piano
 * compensi del Master, mese per mese, con previsto, perso, costi della rete e margine. Il piano si modifica qui.
 */
class MasterEarningsController extends Controller
{
    public function index(Request $request, MasterEarnings $earnings)
    {
        $month = $this->month($request->query('mese'));
        $res = $earnings->month($month);

        return view('manager.master-earnings', [
            'month' => $month,
            'res' => $res,
            'costs' => $earnings->costs($request->user(), $month, $res['total']),
            'ytd' => $earnings->yearToDate($month->year < now()->year ? $month->copy()->endOfYear()->startOfMonth() : now()),
        ]);
    }

    public function plan(Request $request)
    {
        $versions = MasterPlan::versions();
        $from = $request->query('dal');
        $current = collect($versions)->firstWhere('valid_from', $from) ?? MasterPlan::forMonth(now());

        return view('manager.master-plan', ['versions' => $versions, 'plan' => $current]);
    }

    public function update(Request $request)
    {
        $rules = [
            'valid_from' => ['required', 'date_format:Y-m'],
            'thresholds.base' => ['required', 'numeric', 'min:0', 'max:1000'],
            'thresholds.top' => ['required', 'numeric', 'gt:thresholds.base', 'max:1000'],
            'import_rate' => ['required', 'numeric', 'min:0', 'max:100'],
            'sim_na_share' => ['required', 'numeric', 'min:0', 'max:100'],
            'sim_695_share' => ['required', 'numeric', 'min:0', 'max:100'],
            'churn_min' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'sim_695_codes' => ['nullable', 'string', 'max:500'],
            'note' => ['nullable', 'string', 'max:500'],
        ];
        foreach (array_keys(MasterPlan::ITEMS) as $k) {
            $rules["rates.$k"] = ['required', 'array', 'size:3'];
            $rules["rates.$k.*"] = ['required', 'numeric', 'min:0', 'max:100000'];
        }
        $data = $request->validate($rules, [], ['thresholds.top' => 'soglia della fascia alta']);
        $data['sim_695_codes'] = preg_split('/[\s,;]+/', (string) ($data['sim_695_codes'] ?? ''), -1, PREG_SPLIT_NO_EMPTY);
        $data['churn_min'] ??= 0;

        MasterPlan::save($data, $request->user()->id);
        ActivityLog::record('master_plan.updated', null, ['valid_from' => $data['valid_from']]);

        return redirect()->route('manager.master-plan', ['dal' => $data['valid_from']])
            ->with('status', 'Piano compensi del Master salvato: vale da '.Carbon::createFromFormat('Y-m-d', $data['valid_from'].'-01')->translatedFormat('F Y').'.');
    }

    public function destroy(Request $request)
    {
        $from = (string) $request->input('valid_from');
        abort_unless(preg_match('/^\d{4}-\d{2}$/', $from), 404);
        MasterPlan::delete($from);
        ActivityLog::record('master_plan.deleted', null, ['valid_from' => $from]);

        return redirect()->route('manager.master-plan')->with('status', 'Versione del piano eliminata.');
    }

    private function month(?string $value): Carbon
    {
        return $value && preg_match('/^\d{4}-\d{2}$/', $value)
            ? Carbon::createFromFormat('Y-m-d', $value.'-01')->startOfDay()
            : now()->startOfMonth()->startOfDay();
    }
}
