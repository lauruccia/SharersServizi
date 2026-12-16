<?php

namespace App\Http\Controllers\Manager;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\CompensationOperator;
use App\Services\OperatorCompensation;
use App\Services\OperatorContractImporter;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use RuntimeException;

/**
 * Compensi dealer per operatore (oltre a Optima): l'admin crea l'operatore, inserisce a mano gli scaglioni per prodotto
 * e importa i contratti dai file dell'operatore scegliendo le colonne. Il calcolo entra negli inviti a fatturare dei dealer.
 */
class CompensationOperatorController extends Controller
{
    public function index()
    {
        return view('manager.compensation-operators', [
            'operators' => CompensationOperator::query()->withCount('contracts')->with('tiers')->orderBy('name')->get(),
        ]);
    }

    public function store(Request $request)
    {
        $data = $request->validate(['name' => ['required', 'string', 'max:80', 'unique:compensation_operators,name']],
            ['name.unique' => 'Questo operatore c\'è già.']);
        $operator = CompensationOperator::query()->create(['name' => trim($data['name'])]);
        ActivityLog::record('compensation_operators.created', $operator, ['name' => $operator->name]);

        return redirect()->route('manager.compensation-operators.show', $operator)->with('status', 'Operatore creato: inserisci gli scaglioni.');
    }

    public function show(Request $request, CompensationOperator $operator, OperatorCompensation $compensation)
    {
        $month = preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', (string) $request->query('mese'))
            ? Carbon::createFromFormat('Y-m-d', $request->query('mese').'-01')->startOfDay() : now()->startOfMonth();

        return view('manager.compensation-operator', [
            'operator' => $operator->load('tiers'),
            'month' => $month,
            'lines' => $compensation->month($month, null, $operator->id),
            'imports' => $operator->imports()->with('user')->latest('id')->limit(10)->get(),
        ]);
    }

    public function update(Request $request, CompensationOperator $operator)
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:80', Rule::unique('compensation_operators', 'name')->ignore($operator->id)],
            'tiers' => ['nullable', 'array'],
            'tiers.*.product' => ['nullable', 'in:'.implode(',', array_keys(CompensationOperator::PRODUCTS))],
            'tiers.*.min_qty' => ['nullable', 'integer', 'min:1', 'max:100000'],
            'tiers.*.amount' => ['nullable', 'numeric', 'min:0', 'max:99999'],
        ]);
        $tiers = collect($data['tiers'] ?? [])->filter(fn ($t) => ($t['min_qty'] ?? null) !== null || ($t['amount'] ?? null) !== null)->values();
        foreach ($tiers as $t) {
            if (empty($t['product']) || ! isset($t['min_qty'], $t['amount'])) {
                return back()->withInput()->withErrors(['tiers' => 'Ogni scaglione deve avere prodotto, "da contratti" e compenso.']);
            }
        }
        foreach ($tiers->groupBy('product') as $product => $list) {
            if ((int) $list->min('min_qty') !== 1) {
                return back()->withInput()->withErrors(['tiers' => 'Il primo scaglione di '.CompensationOperator::PRODUCTS[$product].' deve partire da 1.']);
            }
            if ($list->pluck('min_qty')->map(fn ($v) => (int) $v)->duplicates()->isNotEmpty()) {
                return back()->withInput()->withErrors(['tiers' => 'Due scaglioni di '.CompensationOperator::PRODUCTS[$product].' partono dallo stesso numero.']);
            }
        }
        DB::transaction(function () use ($operator, $data, $request, $tiers) {
            $operator->update(['name' => trim($data['name']), 'active' => $request->boolean('active')]);
            $operator->tiers()->delete();
            foreach ($tiers as $t) {
                $operator->tiers()->create(['product' => $t['product'], 'min_qty' => (int) $t['min_qty'], 'amount' => $t['amount']]);
            }
        });
        ActivityLog::record('compensation_operators.updated', $operator, ['name' => $operator->name, 'tiers' => $tiers->all()]);

        return back()->with('status', 'Piano compensi di '.$operator->name.' salvato.');
    }

    /** Primo passo dell'import: si carica il file e si scelgono le colonne. */
    public function upload(Request $request, CompensationOperator $operator, OperatorContractImporter $importer)
    {
        $request->validate(['file' => ['required', 'file', 'max:15360', 'extensions:xls,xlsx,csv']],
            ['file.extensions' => 'Il file deve essere Excel o CSV.']);
        $file = $request->file('file');
        $token = Str::random(24).'.'.Str::lower($file->getClientOriginalExtension());
        $file->storeAs('operator-imports', $token, 'local');
        try {
            $headers = $importer->headers(Storage::disk('local')->path('operator-imports/'.$token));
        } catch (RuntimeException $e) {
            Storage::disk('local')->delete('operator-imports/'.$token);

            return back()->withErrors(['file' => $e->getMessage()]);
        }
        $request->session()->put('operator_import', ['token' => $token, 'name' => $file->getClientOriginalName(), 'operator' => $operator->id, 'headers' => $headers]);

        return redirect()->route('manager.compensation-operators.mapping', $operator);
    }

    public function mapping(Request $request, CompensationOperator $operator)
    {
        $pending = $request->session()->get('operator_import');
        abort_unless($pending && $pending['operator'] === $operator->id, 404);
        // Colonne dell'import precedente, ritrovate per nome.
        $saved = collect($operator->mapping ?? [])->map(fn ($name, $k) => $k === 'product_fixed' ? $name : (($i = array_search($name, $pending['headers'], true)) === false ? null : $i));

        return view('manager.compensation-mapping', ['operator' => $operator, 'pending' => $pending, 'saved' => $saved, 'fields' => OperatorContractImporter::FIELDS]);
    }

    public function import(Request $request, CompensationOperator $operator, OperatorContractImporter $importer)
    {
        $pending = $request->session()->get('operator_import');
        abort_unless($pending && $pending['operator'] === $operator->id, 404);
        $cols = array_keys($pending['headers']);
        $data = $request->validate([
            'map.dealer' => ['required', 'integer', Rule::in($cols)],
            'map.signed_at' => ['required', 'integer', Rule::in($cols)],
            'map.contract_id' => ['nullable', 'integer', Rule::in($cols)],
            'map.product' => ['nullable', 'integer', Rule::in($cols)],
            'map.quantity' => ['nullable', 'integer', Rule::in($cols)],
            'map.amount' => ['nullable', 'integer', Rule::in($cols)],
            'product_fixed' => ['nullable', 'in:'.implode(',', array_keys(CompensationOperator::PRODUCTS))],
        ], ['map.dealer.required' => 'Scegli la colonna del dealer.', 'map.signed_at.required' => 'Scegli la colonna della data di stipula.']);
        $map = array_map(fn ($v) => $v === null ? null : (int) $v, $data['map'] + ['contract_id' => null, 'product' => null, 'quantity' => null, 'amount' => null]);
        $map['product_fixed'] = $data['product_fixed'] ?? null;
        if ($map['product'] === null && $map['product_fixed'] === null) {
            return back()->withInput()->withErrors(['map' => 'Scegli la colonna del tipo di prodotto, oppure indica che tutto il file è di un solo prodotto.']);
        }

        $path = Storage::disk('local')->path('operator-imports/'.$pending['token']);
        try {
            $import = $importer->import($operator, $path, $pending['name'], $map, $request->user());
        } catch (RuntimeException $e) {
            return back()->withInput()->withErrors(['map' => $e->getMessage()]);
        }
        Storage::disk('local')->delete('operator-imports/'.$pending['token']);
        $request->session()->forget('operator_import');
        ActivityLog::record('compensation_operators.imported', $import, ['operator' => $operator->name, 'file' => $import->filename, 'rows' => $import->rows_count]);

        return redirect()->route('manager.compensation-operators.show', $operator)->with('status', sprintf('Importati %d contratti di %s.%s%s',
            $import->rows_count, $operator->name,
            $import->skipped ? " {$import->skipped} erano già presenti e sono stati saltati." : '',
            $import->unmatched_count ? " {$import->unmatched_count} non abbinati a un dealer del portale: controlla i nomi." : ''));
    }

    public function destroyImport(CompensationOperator $operator, int $import)
    {
        $row = $operator->imports()->findOrFail($import);
        ActivityLog::record('compensation_operators.import_deleted', $row, ['operator' => $operator->name, 'file' => $row->filename]);
        $row->delete();

        return back()->with('status', 'Import eliminato con i suoi contratti.');
    }
}
