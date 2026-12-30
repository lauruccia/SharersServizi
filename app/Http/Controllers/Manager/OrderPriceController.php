<?php

namespace App\Http\Controllers\Manager;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Services\OrderPrices;
use App\Services\StripeCheckout;
use Illuminate\Http\Request;

/** Prezzi degli ordini: sconti del plafond, SIM Optima, trasporti e differenze di chi paga con carta. */
class OrderPriceController extends Controller
{
    public function index(StripeCheckout $stripe)
    {
        return view('manager.order-prices', ['prices' => OrderPrices::current(), 'updatedAt' => OrderPrices::updatedAt(), 'cardEnabled' => $stripe->enabled()]);
    }

    public function update(Request $request)
    {
        // I nomi dei campi hanno "_" al posto del punto: nelle regole di Laravel il punto indica un livello.
        $rules = $names = $input = [];
        foreach (OrderPrices::FIELDS as $key => [$label, $fieldRules]) {
            $field = str_replace('.', '__', $key);
            $rules[$field] = ['required', ...$fieldRules];
            $names[$field] = $label;
            $value = $request->input($field);
            // Accetta la virgola italiana: "3,50".
            $input[$field] = is_string($value) && str_contains($value, ',') ? str_replace(['.', ','], ['', '.'], trim($value)) : $value;
        }
        $data = validator($input, $rules, [], $names);
        if ($data->fails()) {
            return back()->withInput()->withErrors($data);
        }
        $values = [];
        foreach (OrderPrices::FIELDS as $key => [, $fieldRules]) {
            $value = $data->validated()[str_replace('.', '__', $key)];
            $values[$key] = $fieldRules[0] === 'integer' ? (int) $value : round((float) $value, 2);
        }
        $changed = OrderPrices::save($values);
        if (! $changed) {
            return back()->with('status', 'Nessun prezzo cambiato.');
        }
        ActivityLog::record('orders.prices_updated', null, ['changed' => $changed]);

        return back()->with('status', 'Prezzi salvati: valgono per gli ordini nuovi. Quelli già inviati non cambiano.');
    }
}
