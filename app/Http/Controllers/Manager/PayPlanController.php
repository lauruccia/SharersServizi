<?php

namespace App\Http\Controllers\Manager;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\CompensationOperator;
use App\Models\PayPlan;
use App\Models\PayPlanAssignment;
use App\Models\PayPlanItem;
use App\Services\LegacyPlanImporter;
use App\Support\Audience;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Piani compensi componibili (richiesta di Laura del 16/12/2026): l'admin crea il piano, sceglie l'operatore, aggiunge le voci
 * con i loro scaglioni e regole di conteggio, lo abilita/disabilita e lo assegna a tutti o a parte della rete.
 */
class PayPlanController extends Controller
{
    public function index(Request $request)
    {
        LegacyPlanImporter::ensure();
        $kind = PayPlan::kindFrom($request->query('tipo'));
        $plans = PayPlan::query()->where('kind', $kind)->with(['operator', 'assignments', 'items'])
            ->orderByRaw('compensation_operator_id is not null')->orderBy('compensation_operator_id')
            ->orderByDesc('active')->orderByDesc('valid_from')->orderByDesc('id')->get();

        return view('manager.pay-plans.index', [
            'kind' => $kind,
            'plans' => $plans,
            'operators' => CompensationOperator::query()->orderBy('name')->get(),
        ]);
    }

    public function create(Request $request)
    {
        $source = $request->filled('copia') ? PayPlan::query()->with(['items.tiers', 'assignments'])->find($request->integer('copia')) : null;
        $kind = $source->kind ?? PayPlan::kindFrom($request->query('tipo'));
        $plan = $source ? $source->replicate() : new PayPlan([
            'kind' => $kind, 'active' => true, 'additive' => false, 'valid_from' => now()->startOfMonth(),
            'compensation_operator_id' => $kind === 'dealer' && $request->filled('operatore') ? $request->integer('operatore') : null,
        ]);
        if ($source) {
            $plan->name = $source->name.' (copia)';
            $plan->setRelation('items', $source->items);
            $plan->setRelation('assignments', $source->assignments);
        }

        return $this->form($plan, null);
    }

    public function edit(PayPlan $plan)
    {
        return $this->form($plan->load(['items.tiers', 'assignments']), $plan);
    }

    public function store(Request $request)
    {
        $plan = new PayPlan(['kind' => PayPlan::kindFrom($request->input('kind')), 'created_by' => $request->user()->id]);
        $this->save($request, $plan);
        ActivityLog::record('pay_plan.created', $plan, ['name' => $plan->name]);

        return redirect()->route('manager.pay-plans', ['tipo' => $plan->kind])->with('status', 'Piano "'.$plan->name.'" creato.');
    }

    public function update(Request $request, PayPlan $plan)
    {
        $this->save($request, $plan);
        ActivityLog::record('pay_plan.updated', $plan, ['name' => $plan->name]);

        return redirect()->route('manager.pay-plans.edit', $plan)->with('status', 'Piano salvato.');
    }

    public function toggle(PayPlan $plan)
    {
        $plan->update(['active' => ! $plan->active]);
        ActivityLog::record($plan->active ? 'pay_plan.enabled' : 'pay_plan.disabled', $plan, ['name' => $plan->name]);

        return back()->with('status', 'Piano "'.$plan->name.'" '.($plan->active ? 'abilitato' : 'disabilitato').'.');
    }

    public function destroy(PayPlan $plan)
    {
        ActivityLog::record('pay_plan.deleted', $plan, ['name' => $plan->name]);
        $kind = $plan->kind;
        $plan->delete();

        return redirect()->route('manager.pay-plans', ['tipo' => $kind])->with('status', 'Piano eliminato.');
    }

    private function form(PayPlan $plan, ?PayPlan $editing)
    {
        return view('manager.pay-plans.form', [
            'plan' => $plan,
            'editing' => $editing,
            'operators' => CompensationOperator::query()->orderBy('name')->get(),
            'choices' => Audience::choices(),
        ]);
    }

    private function save(Request $request, PayPlan $plan): void
    {
        $network = $plan->isNetwork(); // agenti e capoarea
        $categories = $network ? array_keys(PayPlanItem::AGENT_METRICS) : array_keys(PayPlanItem::CATEGORIES);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'compensation_operator_id' => ['nullable', 'integer', Rule::exists('compensation_operators', 'id')],
            'valid_from' => ['required', 'date_format:Y-m'],
            'valid_to' => ['nullable', 'date_format:Y-m'],
            'note' => ['nullable', 'string', 'max:190'],
            'params' => ['nullable', 'array'],
            'params.fibra_mnp' => ['nullable', 'in:tipo_attivazione,portabilita'],
            'params.fixed' => ['nullable', 'numeric', 'min:0', 'max:999999'],
            'params.fixed_tiers' => ['nullable', 'array', 'max:20'],
            'params.fixed_tiers.*.from' => ['nullable', 'numeric', 'min:0', 'max:1000', 'required_with:params.fixed_tiers.*.amount'],
            'params.fixed_tiers.*.amount' => ['nullable', 'numeric', 'min:0', 'max:999999', 'required_with:params.fixed_tiers.*.from'],
            'params.bonus' => ['nullable', 'numeric', 'min:0', 'max:999999'],
            'params.quarterly' => ['nullable', 'numeric', 'min:0', 'max:999999'],
            'params.productive_min' => ['nullable', 'integer', 'min:1', 'max:1000'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.label' => ['required', 'string', 'max:120'],
            'items.*.category' => ['required', Rule::in($categories)],
            'items.*.services' => ['nullable', 'array'],
            'items.*.services.*' => [Rule::in(array_keys(PayPlanItem::SERVICES))],
            'items.*.customer' => ['nullable', 'in:all,consumer,business'],
            'items.*.offer_mode' => ['nullable', 'in:all,only,except'],
            'items.*.offer_codes' => ['nullable', 'string', 'max:1000'],
            'items.*.portability' => ['nullable', 'in:any,only,none'],
            'items.*.unit' => ['nullable', 'in:contract,sim'],
            'items.*.tier_group' => ['nullable', 'string', 'max:40'],
            'items.*.tier_basis' => ['nullable', 'in:qty,target'],
            'items.*.tier_mode' => ['nullable', 'in:retroactive,progressive'],
            'items.*.extras' => ['nullable', 'array'],
            'items.*.extras.*.field' => ['nullable', Rule::in(array_keys(PayPlanItem::EXTRA_FIELDS))],
            'items.*.extras.*.value' => ['nullable', 'string', 'max:80'],
            'items.*.extras.*.amount' => ['nullable', 'numeric', 'min:-99999', 'max:99999'],
            'items.*.tiers' => ['required', 'array', 'min:1'],
            'items.*.tiers.*.min_qty' => ['nullable', 'numeric', 'min:0', 'max:1000000'],
            'items.*.tiers.*.max_qty' => ['nullable', 'numeric', 'min:0', 'max:1000000'],
            'items.*.tiers.*.amount' => ['nullable', 'numeric', 'min:0', 'max:999999'],
            'items.*.tiers.*.mnp_amount' => ['nullable', 'numeric', 'min:0', 'max:999999'],
            'items.*.tiers.*.bonus' => ['nullable', 'numeric', 'min:0', 'max:999999'],
            'assign' => ['nullable', 'array'],
            'assign.all' => ['nullable', 'boolean'],
            'assign.*' => ['nullable'],
        ], [
            'items.required' => 'Aggiungi almeno una voce al piano.',
            'params.fixed_tiers.*.from.required_with' => 'Fisso a fasce: manca la percentuale di una fascia.',
            'params.fixed_tiers.*.amount.required_with' => 'Fisso a fasce: manca l\'importo di una fascia.',
            'items.*.label.required' => 'Ogni voce deve avere un nome.',
            'items.*.tiers.required' => 'Ogni voce deve avere almeno uno scaglione.',
        ]);

        $from = Carbon::createFromFormat('!Y-m', $data['valid_from']);
        $to = ! empty($data['valid_to']) ? Carbon::createFromFormat('!Y-m', $data['valid_to']) : null;
        if ($to && $to->lt($from)) {
            throw ValidationException::withMessages(['valid_to' => 'Il mese di fine viene prima del mese di inizio.']);
        }

        $items = [];
        foreach (array_values($data['items']) as $n => $it) {
            $tiers = collect($it['tiers'] ?? [])->filter(fn ($t) => ($t['min_qty'] ?? null) !== null && ($t['min_qty'] ?? '') !== '')
                ->map(fn ($t) => [
                    'min_qty' => (float) $t['min_qty'], 'max_qty' => isset($t['max_qty']) && $t['max_qty'] !== '' ? (float) $t['max_qty'] : null,
                    'amount' => (float) ($t['amount'] ?? 0), 'mnp_amount' => (float) ($t['mnp_amount'] ?? 0), 'bonus' => (float) ($t['bonus'] ?? 0),
                ])->sortBy('min_qty')->values();
            $label = $it['label'];
            if ($tiers->isEmpty()) {
                throw ValidationException::withMessages(['items' => 'La voce "'.$label.'" non ha scaglioni: indica almeno il "da".']);
            }
            foreach ($tiers as $i => $t) {
                if ($t['max_qty'] !== null && $t['max_qty'] < $t['min_qty']) {
                    throw ValidationException::withMessages(['items' => 'Voce "'.$label.'": in uno scaglione "a" è minore di "da".']);
                }
                $next = $tiers[$i + 1] ?? null;
                if ($next && ($next['min_qty'] == $t['min_qty'] || ($t['max_qty'] !== null && $t['max_qty'] >= $next['min_qty']))) {
                    throw ValidationException::withMessages(['items' => 'Voce "'.$label.'": scaglioni sovrapposti.']);
                }
            }
            $extras = collect($it['extras'] ?? [])->filter(fn ($x) => ! empty($x['field']) && ($x['value'] ?? '') !== '' && ($x['amount'] ?? '') !== '')
                ->map(fn ($x) => ['field' => $x['field'], 'value' => trim($x['value']), 'amount' => (float) $x['amount']])->values()->all();
            $items[] = [
                'position' => $n, 'label' => $label, 'category' => $it['category'],
                'services' => $network ? null : array_values($it['services'] ?? []),
                'customer' => $it['customer'] ?? 'all', 'offer_mode' => $it['offer_mode'] ?? 'all',
                'offer_codes' => array_values(array_filter(array_map('trim', preg_split('/[\s,;]+/', (string) ($it['offer_codes'] ?? ''))))),
                'portability' => $it['portability'] ?? 'any', 'unit' => $it['unit'] ?? 'contract',
                'tier_group' => ($g = trim((string) ($it['tier_group'] ?? ''))) !== '' ? $g : null,
                'tier_basis' => $network ? ($it['tier_basis'] ?? 'target') : 'qty',
                'tier_mode' => $it['tier_mode'] ?? 'retroactive',
                'extras' => $network ? [] : $extras,
                'tiers' => $tiers->all(),
            ];
        }
        if ($network && collect($items)->pluck('category')->duplicates()->isNotEmpty()) {
            throw ValidationException::withMessages(['items' => 'Nei piani di agenti e capoarea ogni voce misurata (SIM, fibra, ...) può comparire una volta sola.']);
        }

        $assign = [];
        if (! empty($data['assign']['all'])) {
            $assign[] = ['scope' => 'all', 'scope_id' => null, 'scope_value' => null];
        }
        $scopes = ['agent' => ['region', 'area_head', 'agent'], 'area_head' => ['region', 'area_head']][$plan->kind] ?? array_keys(PayPlanAssignment::SCOPES);
        foreach ($scopes as $scope) {
            if ($scope === 'all') {
                continue;
            }
            foreach ((array) ($data['assign'][$scope] ?? []) as $v) {
                if ($v === null || $v === '') {
                    continue;
                }
                $assign[] = $scope === 'region' ? ['scope' => 'region', 'scope_id' => null, 'scope_value' => mb_substr((string) $v, 0, 60)]
                    : ['scope' => $scope, 'scope_id' => (int) $v, 'scope_value' => null];
            }
        }
        if ($assign === []) {
            throw ValidationException::withMessages(['assign' => 'Scegli a chi si applica il piano: tutti, oppure regioni, aree, capoarea, agenti o dealer.']);
        }

        $params = $network
            ? ['fixed' => (float) ($data['params']['fixed'] ?? 0), 'bonus' => (float) ($data['params']['bonus'] ?? 0),
                'quarterly' => (float) ($data['params']['quarterly'] ?? 0), 'productive_min' => (int) ($data['params']['productive_min'] ?? 1)]
            : ['fibra_mnp' => $data['params']['fibra_mnp'] ?? 'tipo_attivazione', 'count_pending' => $request->boolean('params.count_pending')];

        if ($plan->kind === 'agent') {
            $params['fixed_tiers'] = $this->fixedTiers((array) ($data['params']['fixed_tiers'] ?? []));
        }

        DB::transaction(function () use ($plan, $data, $request, $network, $from, $to, $params, $items, $assign) {
            $plan->fill([
                'name' => trim($data['name']),
                'compensation_operator_id' => $network ? null : ($data['compensation_operator_id'] ?? null),
                'active' => $request->boolean('active'),
                'additive' => $request->boolean('additive'),
                'valid_from' => $from->toDateString(),
                'valid_to' => $to?->toDateString(),
                'params' => $params,
                'note' => $data['note'] ?? null,
            ])->save();
            $plan->items()->delete();
            foreach ($items as $it) {
                $tiers = $it['tiers'];
                unset($it['tiers']);
                $item = $plan->items()->create($it);
                foreach ($tiers as $t) {
                    $item->tiers()->create($t);
                }
            }
            $plan->assignments()->delete();
            foreach ($assign as $a) {
                $plan->assignments()->create($a);
            }
        });
    }

    /** Fasce del fisso degli agenti, in ordine; la prima deve partire da 0 perché ogni risultato abbia la sua fascia. */
    private function fixedTiers(array $rows): array
    {
        $tiers = collect($rows)->filter(fn ($t) => ($t['from'] ?? '') !== '')
            ->map(fn ($t) => ['from' => (float) $t['from'], 'amount' => (float) $t['amount']])->sortBy('from')->values();
        if ($tiers->isNotEmpty() && $tiers[0]['from'] > 0) {
            throw ValidationException::withMessages(['params.fixed_tiers' => 'Fisso a fasce: la prima fascia deve partire da 0%.']);
        }
        if ($tiers->pluck('from')->duplicates()->isNotEmpty()) {
            throw ValidationException::withMessages(['params.fixed_tiers' => 'Fisso a fasce: due fasce partono dalla stessa percentuale.']);
        }

        return $tiers->all();
    }
}
