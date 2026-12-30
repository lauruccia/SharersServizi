<?php

namespace App\Services;

use App\Models\Order;

/**
 * Prezzi di un ordine già inviato se cambia il modo di pagare (bonifico ↔ carta): cambiano solo lo sconto del plafond
 * e l'aumento a pezzo delle SIM altri operatori. Si parte dalle righe salvate e dai prezzi in vigore quando l'ordine è partito (OrderPrices::forOrder), non da quelli di oggi.
 * Un ordine già esportato per la fatturazione tiene il suo prezzo.
 */
class OrderRepricer
{
    /** @return array{items: array<int, array>, total: float} righe da cambiare (id => valori) e nuovo totale */
    public function preview(Order $order, string $method): array
    {
        if ($order->payment_method === $method || $order->isInvoiceExported()) {
            return ['items' => [], 'total' => (float) $order->total];
        }
        $pricing = new OrderPricing(OrderPrices::forOrder($order));
        $changes = [];
        $difference = 0.0;
        foreach ($order->items as $item) {
            if ($item->kind === 'plafond' && $item->face_value !== null) {
                $p = $pricing->plafondDiscount((float) $item->face_value, $method);
                $new = ['unit_price' => $p['cost'], 'amount' => $p['cost'], 'note' => OrderBuilder::plafondNote($p)];
            } elseif ($item->kind === 'other_operator') {
                $extra = $method === 'carta' ? $pricing->cardExtra() : 0.0;
                $unit = round((float) $item->unit_price - (float) $item->card_extra + $extra, 2);
                $new = ['unit_price' => $unit, 'amount' => round($unit * $item->quantity, 2), 'card_extra' => $extra ?: null];
            } else {
                continue;
            }
            $difference += $new['amount'] - (float) $item->amount;
            $changes[$item->id] = $new;
        }

        return ['items' => $changes, 'total' => round((float) $order->total + $difference, 2)];
    }

    /** Totale di più ordini con un certo modo di pagare. */
    public function total(iterable $orders, string $method): float
    {
        return round(collect($orders)->sum(fn (Order $o) => $this->preview($o, $method)['total']), 2);
    }

    public function apply(Order $order, string $method): void
    {
        $new = $this->preview($order, $method);
        foreach ($order->items as $item) {
            if (isset($new['items'][$item->id])) {
                $item->update($new['items'][$item->id]);
            }
        }
        $order->update(['payment_method' => $method, 'total' => $new['total']]);
    }
}
