<?php

namespace App\Services;

use App\Models\Order;
use App\Models\Setting;
use Illuminate\Support\Arr;
use Illuminate\Support\Carbon;

/**
 * Prezzi degli ordini modificabili dal back office (*Piani compensi e listini → Prezzi degli ordini*, 30/12/2026).
 * I valori di partenza stanno in config('effepi.pricing'); ogni salvataggio aggiunge una versione con la sua data, così un ordine
 * già inviato che cambia modo di pagare si ricalcola con i prezzi del giorno in cui è partito, non con quelli di oggi.
 */
class OrderPrices
{
    private const KEY = 'order_prices';

    /** Chiave in effepi.pricing => [etichetta per gli errori, regole]. */
    public const FIELDS = [
        'plafond.threshold' => ['soglia del plafond', ['integer', 'between:1,1500']],
        'plafond.discount_low' => ['sconto del plafond con bonifico, fino alla soglia', ['numeric', 'between:0,30']],
        'plafond.discount_high' => ['sconto del plafond con bonifico, oltre la soglia', ['numeric', 'between:0,30']],
        'card.plafond_discount_low' => ['sconto del plafond con carta, fino alla soglia', ['numeric', 'between:0,30']],
        'card.plafond_discount_high' => ['sconto del plafond con carta, oltre la soglia', ['numeric', 'between:0,30']],
        'sim_optima.threshold' => ['soglia delle SIM Optima', ['integer', 'between:1,400']],
        'sim_optima.price_low_qty' => ['prezzo delle SIM Optima fino alla soglia', ['numeric', 'between:0.01,100']],
        'sim_optima.price_high_qty' => ['prezzo delle SIM Optima oltre la soglia', ['numeric', 'between:0.01,100']],
        'sim_optima.shipping' => ['trasporto delle SIM Optima', ['numeric', 'between:0,200']],
        'card.sim_altri_extra' => ['aumento con carta delle SIM altri operatori', ['numeric', 'between:0,20']],
        'sim_altri.shipping' => ['trasporto delle SIM altri operatori', ['numeric', 'between:0,200']],
    ];

    /** Prezzi di oggi, nella stessa forma di config('effepi.pricing'). */
    public static function current(): array
    {
        return self::merge(Arr::last(self::versions())['values'] ?? []);
    }

    /** Prezzi in vigore quando l'ordine è stato inviato. */
    public static function forOrder(Order $order): array
    {
        $version = collect(self::versions())->last(fn ($v) => $order->created_at && Carbon::parse($v['from'])->lte($order->created_at));

        return self::merge($version['values'] ?? []);
    }

    /** Quando sono stati cambiati l'ultima volta (null = mai). */
    public static function updatedAt(): ?Carbon
    {
        $last = Arr::last(self::versions());

        return $last ? Carbon::parse($last['from'])->timezone(config('app.timezone')) : null;
    }

    /**
     * @param  array<string, float|int>  $values  una voce per ogni chiave di FIELDS
     * @return array<string, array{before: float|int, after: float|int}> cosa è cambiato (vuoto = niente da salvare)
     */
    public static function save(array $values): array
    {
        $before = self::current();
        $changed = [];
        foreach (array_keys(self::FIELDS) as $key) {
            if ((float) $values[$key] !== (float) Arr::get($before, $key)) {
                $changed[$key] = ['before' => Arr::get($before, $key), 'after' => $values[$key]];
            }
        }
        if ($changed) {
            $version = ['from' => now()->toIso8601String(), 'values' => Arr::only($values, array_keys(self::FIELDS))];
            Setting::put(self::KEY, json_encode([...self::versions(), $version]));
        }

        return $changed;
    }

    /** Numero all'italiana senza zeri inutili: 4 · 2,5. */
    public static function plain(float|int|string $v): string
    {
        return ComparatorRates::plain((float) $v);
    }

    /** @return list<array{from: string, values: array<string, float|int>}> dalla più vecchia alla più recente */
    private static function versions(): array
    {
        return json_decode((string) Setting::get(self::KEY, ''), true) ?: [];
    }

    private static function merge(array $values): array
    {
        $prices = config('effepi.pricing');
        foreach (Arr::only($values, array_keys(self::FIELDS)) as $key => $value) {
            Arr::set($prices, $key, $value);
        }

        return $prices;
    }
}
