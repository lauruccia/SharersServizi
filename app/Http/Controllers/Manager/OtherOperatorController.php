<?php

namespace App\Http\Controllers\Manager;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\OrderItem;
use App\Models\OtherOperator;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * Listino SIM altri operatori: il back office aggiunge quanti operatori vuole, con i pacchetti ordinabili
 * e quanti scaglioni vuole (prezzo al dealer, costo Effepi, margine agente). I prezzi valgono per gli ordini nuovi:
 * gli ordini già fatti tengono i valori del momento.
 */
class OtherOperatorController extends Controller
{
    public function index(Request $request)
    {
        $operators = OtherOperator::query()->ordered()->with('tiers')->get();
        $editing = $request->query('modifica') === 'nuovo' ? new OtherOperator(['active' => true, 'quantities' => '50,75,100,150,200'])
            : $operators->firstWhere('id', (int) $request->query('modifica'));

        return view('manager.other-operators', ['operators' => $operators, 'editing' => $editing]);
    }

    public function store(Request $request)
    {
        return $this->save($request, new OtherOperator);
    }

    public function update(Request $request, OtherOperator $operator)
    {
        return $this->save($request, $operator);
    }

    public function destroy(OtherOperator $operator)
    {
        // Se ha già ordini si disattiva soltanto, così i conteggi passati restano con il suo nome.
        if (OrderItem::query()->where('other_operator_id', $operator->id)->exists()) {
            $operator->update(['active' => false]);
            ActivityLog::record('other_operators.disabled', $operator, ['name' => $operator->name]);

            return redirect()->route('manager.other-operators')->with('status', "{$operator->name} ha già degli ordini: l'ho disattivato, non si può più ordinare ma resta nei conteggi.");
        }
        ActivityLog::record('other_operators.deleted', $operator, ['name' => $operator->name]);
        $operator->delete();

        return redirect()->route('manager.other-operators')->with('status', "{$operator->name} eliminato dal listino.");
    }

    private function save(Request $request, OtherOperator $operator)
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:80', Rule::unique('other_operators', 'name')->ignore($operator->id)],
            'quantities' => ['required', 'string', 'max:255', 'regex:/^[\d\s,;]+$/'],
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:999'],
            'tiers' => ['required', 'array'],
            'tiers.*.min_qty' => ['nullable', 'integer', 'min:1', 'max:100000'],
            'tiers.*.price' => ['nullable', 'numeric', 'min:0', 'max:99999'],
            'tiers.*.cost' => ['nullable', 'numeric', 'min:0', 'max:99999'],
            'tiers.*.agent_margin' => ['nullable', 'numeric', 'min:0', 'max:99999'],
        ], [
            'name.unique' => 'Questo operatore è già nel listino.',
            'quantities.regex' => 'Pacchetti: scrivi solo numeri separati da virgole, per esempio 50, 75, 100.',
        ]);

        // Le righe vuote del modulo si ignorano; una riga iniziata deve avere almeno "da" e prezzo.
        $tiers = collect($data['tiers'])->filter(fn ($t) => collect($t)->filter(fn ($v) => $v !== null && $v !== '')->isNotEmpty())->values();
        foreach ($tiers as $t) {
            if (! isset($t['min_qty'], $t['price'])) {
                return back()->withInput()->withErrors(['tiers' => 'Ogni scaglione deve avere almeno "da pezzi" e il prezzo al dealer.']);
            }
        }
        $tiers = $tiers->sortBy('min_qty')->values();
        if ($tiers->isEmpty()) {
            return back()->withInput()->withErrors(['tiers' => 'Inserisci almeno uno scaglione.']);
        }
        if ((int) $tiers->first()['min_qty'] !== 1) {
            return back()->withInput()->withErrors(['tiers' => 'Il primo scaglione deve partire da 1 pezzo.']);
        }
        if ($tiers->pluck('min_qty')->map(fn ($v) => (int) $v)->duplicates()->isNotEmpty()) {
            return back()->withInput()->withErrors(['tiers' => 'Due scaglioni partono dallo stesso numero di pezzi.']);
        }
        $quantities = array_values(array_unique(array_filter(array_map('intval', preg_split('/[\s,;]+/', $data['quantities'])), fn ($q) => $q > 0)));
        sort($quantities);
        if (! $quantities) {
            return back()->withInput()->withErrors(['quantities' => 'Indica almeno un pacchetto ordinabile.']);
        }

        $isNew = ! $operator->exists;
        DB::transaction(function () use ($operator, $data, $request, $tiers, $quantities) {
            $operator->fill([
                'name' => trim($data['name']), 'quantities' => implode(',', $quantities),
                'sort_order' => (int) ($data['sort_order'] ?? 0), 'active' => $request->boolean('active'),
            ])->save();
            $operator->tiers()->delete();
            foreach ($tiers as $t) {
                $operator->tiers()->create([
                    'min_qty' => (int) $t['min_qty'], 'price' => $t['price'],
                    'cost' => $t['cost'] ?? 0, 'agent_margin' => $t['agent_margin'] ?? 0,
                ]);
            }
        });
        ActivityLog::record($isNew ? 'other_operators.created' : 'other_operators.updated', $operator, [
            'name' => $operator->name, 'quantities' => $operator->quantities, 'tiers' => $tiers->all(),
        ]);

        return redirect()->route('manager.other-operators')->with('status', "Listino di {$operator->name} salvato: vale per gli ordini nuovi.");
    }
}
