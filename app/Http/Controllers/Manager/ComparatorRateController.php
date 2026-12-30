<?php

namespace App\Http\Controllers\Manager;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Services\ComparatorRates;
use Illuminate\Http\Request;

/** Prezzi del comparatore bollette: PUN e PSV ogni mese, tariffe delle offerte quando cambiano. */
class ComparatorRateController extends Controller
{
    /** Mesi modificabili, dal corrente all'indietro. */
    private const ROWS = 13;

    public function index()
    {
        return view('manager.comparator-rates', ['rates' => ComparatorRates::current(), 'months' => $this->months(), 'outdated' => ComparatorRates::outdated()]);
    }

    public function indexes(Request $request)
    {
        $months = $this->months();
        $input = $this->numbers($request, ['pun', 'psv']);
        $rules = $messages = [];
        foreach (ComparatorRates::INDEXES as $key => [$name, $unit, $min, $max]) {
            foreach ($months as $m) {
                $rules["$key.$m"] = ['nullable', 'numeric', "between:$min,$max"];
                $messages["$key.$m.numeric"] = "$name di ".ComparatorRates::monthLabel($m).': scrivi un numero.';
                $messages["$key.$m.between"] = "$name di ".ComparatorRates::monthLabel($m)." fuori misura: va scritto in $unit, per esempio ".($key === 'pun' ? '0,24885 (cioè 248,85 €/MWh diviso 1000)' : '0,964699').'.';
            }
        }
        $data = $request->merge($input)->validate($rules, $messages);

        $rates = ComparatorRates::current();
        $changes = $log = [];
        foreach (array_keys(ComparatorRates::INDEXES) as $key) {
            $list = $rates[$key];
            foreach ($months as $m) {
                $new = isset($data[$key][$m]) ? (float) $data[$key][$m] : null;
                if ($new !== ($list[$m] ?? null)) {
                    $log[$key][$m] = ['before' => $list[$m] ?? null, 'after' => $new];
                }
                if ($new === null) {
                    unset($list[$m]);
                } else {
                    $list[$m] = $new;
                }
            }
            if (! $list) {
                return back()->withInput()->withErrors([$key => 'Lascia almeno un mese di '.strtoupper($key).'.']);
            }
            $changes[$key] = $list;
        }
        ComparatorRates::save($changes);
        ActivityLog::record('comparator.indexes_updated', null, $log);

        return back()->with('status', 'PUN e PSV salvati: il comparatore li usa da subito.');
    }

    public function values(Request $request)
    {
        $fields = collect(ComparatorRates::FIELDS)->collapse();
        $rules = ['valid_from' => ['required', 'date_format:Y-m-d']];
        foreach ($fields as $key => $f) {
            $rules["values.$key"] = ['required', ...(in_array($key, ComparatorRates::INTEGERS, true) ? ['integer', 'between:0,120'] : ['numeric', 'between:0,10000'])];
        }
        $data = $request->merge($this->numbers($request, ['values']))->validate($rules, [], $fields->mapWithKeys(fn ($f, $k) => ["values.$k" => '«'.$f[0].'»'])->all() + ['valid_from' => 'data di validità']);

        $before = ComparatorRates::current();
        $values = $fields->keys()->mapWithKeys(fn ($k) => [$k => in_array($k, ComparatorRates::INTEGERS, true) ? (int) $data['values'][$k] : (float) $data['values'][$k]])->all();
        ComparatorRates::save(['valid_from' => $data['valid_from'], 'values' => $values]);
        ActivityLog::record('comparator.values_updated', null, [
            'valid_from' => $data['valid_from'],
            'changed' => collect($values)->filter(fn ($v, $k) => (float) $v !== (float) $before['values'][$k])->map(fn ($v, $k) => ['before' => $before['values'][$k], 'after' => $v])->all(),
        ]);

        return back()->with('status', 'Tariffe salvate: il comparatore le usa da subito. I confronti già salvati restano con i prezzi di allora.');
    }

    /** @return list<string> */
    private function months(): array
    {
        return collect(range(0, self::ROWS - 1))->map(fn ($i) => now()->startOfMonth()->subMonths($i)->format('Y-m'))->all();
    }

    /** Accetta la virgola italiana: "0,24885" e "1.234,50". */
    private function numbers(Request $request, array $groups): array
    {
        return collect($groups)->mapWithKeys(fn ($g) => [$g => collect((array) $request->input($g))->map(function ($v) {
            $v = is_string($v) ? trim($v) : $v;

            return is_string($v) && str_contains($v, ',') ? str_replace(['.', ','], ['', '.'], $v) : ($v === '' ? null : $v);
        })->all()])->all();
    }
}
