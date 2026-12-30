<?php

namespace App\Services;

use App\Models\Dealer;
use InvalidArgumentException;

/**
 * Trasforma i dati dei quattro moduli d'ordine in righe, trasporto e totale.
 * I prezzi non arrivano mai dal browser (tranne nell'ordine generico, dove li scrive chi ordina).
 */
class OrderBuilder
{
    public function __construct(private OrderPricing $pricing) {}

    /**
     * @return array{items: list<array>, shipping: ?float, total: float, vat_note: string, goods_type: ?string}
     */
    public function build(string $type, array $input, string $method = 'bonifico'): array
    {
        return match ($type) {
            'optima' => $this->optima($input, $method),
            'altri_operatori' => $this->otherOperators($input, $method),
            'promo' => $this->promo($input),
            'generico' => $this->generic($input),
        };
    }

    private function optima(array $input, string $method): array
    {
        $plafond = ! empty($input['plafond']) ? (float) $input['plafond'] : null;
        $sims = ! empty($input['sim_quantity']) ? (int) $input['sim_quantity'] : null;
        $calc = $this->pricing->optimaOrder($plafond, $sims, $method);

        $items = [];
        if ($p = $calc['plafond']) {
            $items[] = [
                'kind' => 'plafond', 'face_value' => $p['amount'],
                'description' => 'Plafond ricariche Optima '.$this->money($p['amount']),
                'quantity' => 1,
                'unit_price' => $p['cost'],
                'amount' => $p['cost'],
                'note' => self::plafondNote($p),
            ];
        }
        if ($s = $calc['sims']) {
            $items[] = ['kind' => 'sim_optima', 'description' => 'SIM Optima', 'quantity' => $s['quantity'], 'unit_price' => $s['unit_price'], 'amount' => $s['cost']];
        }

        return ['items' => $items, 'shipping' => $calc['shipping'], 'total' => $calc['total'], 'vat_note' => config('effepi.vat_note_art74'), 'goods_type' => null];
    }

    private function otherOperators(array $input, string $method): array
    {
        $packages = array_map('intval', (array) ($input['packages'] ?? []));
        $calc = $this->pricing->otherOperatorsOrder($packages, $method);
        // Costo Effepi e margine agente restano sulla riga: i conteggi non cambiano se poi cambia il listino.
        $items = array_map(fn (array $l) => [
            'kind' => 'other_operator',
            'description' => 'SIM '.$l['operator'].' (pacchetto da '.$l['quantity'].' pezzi)',
            'quantity' => $l['quantity'], 'unit_price' => $l['unit_price'], 'amount' => $l['cost'], 'card_extra' => $l['card_extra'],
            'other_operator_id' => $l['operator_id'], 'cost' => $l['effepi_cost'], 'agent_margin' => $l['agent_margin'],
        ], $calc['lines']);

        return ['items' => $items, 'shipping' => $calc['shipping'], 'total' => $calc['total'], 'vat_note' => config('effepi.vat_note_art74'), 'goods_type' => null];
    }

    /** Prodotto e prezzo arrivano dalla promo: dal modulo si leggono solo i pezzi. */
    private function promo(array $input): array
    {
        $wanted = array_filter(array_map('intval', (array) ($input['promos'] ?? [])), fn (int $q) => $q > 0);
        if (! $wanted) {
            throw new InvalidArgumentException('Indica i pezzi di almeno un\'offerta.');
        }
        $max = (int) config('effepi.cart.max_promo_pieces', 999);
        if (max($wanted) > $max) {
            throw new InvalidArgumentException("Per ogni offerta si possono ordinare al massimo {$max} pezzi.");
        }
        // Solo offerte ancora in corso e riservate a chi ordina e a quel dealer (o a tutti): vale anche con un modulo manomesso.
        $user = auth()->user();
        $promos = $user ? PromoBoard::for($user)->orderable(Dealer::query()->find((int) ($input['dealer_id'] ?? 0)))->whereIn('id', array_keys($wanted))->keyBy('id') : collect();
        if ($promos->count() !== count($wanted)) {
            throw new InvalidArgumentException('Una delle offerte scelte è scaduta o non vale per questo dealer: ricarica la pagina e riprova.');
        }
        $items = [];
        foreach ($wanted as $id => $quantity) {
            $promo = $promos[$id];
            $items[] = [
                'kind' => 'promo',
                'description' => $promo->name.' ('.$promo->label().')',
                'quantity' => $quantity, 'unit_price' => (float) $promo->price,
                'amount' => round($quantity * (float) $promo->price, 2), 'promo_id' => $promo->id,
            ];
        }

        return ['items' => $items, 'shipping' => null, 'total' => round(array_sum(array_column($items, 'amount')), 2), 'vat_note' => 'Prezzi IVA compresa.', 'goods_type' => 'Promo Dedicate'];
    }

    private function generic(array $input): array
    {
        $items = [];
        foreach (array_slice((array) ($input['rows'] ?? []), 0, 5) as $row) {
            if (! is_array($row)) {
                continue;
            }
            $quantity = (int) ($row['quantity'] ?? 0);
            $description = trim((string) ($row['description'] ?? ''));
            $price = (float) str_replace(',', '.', (string) ($row['unit_price'] ?? 0));
            if ($quantity <= 0 && $description === '') {
                continue; // riga vuota
            }
            if ($quantity <= 0 || $description === '' || $price <= 0) {
                throw new InvalidArgumentException('Ogni riga compilata deve avere quantità, descrizione e importo.');
            }
            if ($quantity > (int) config('effepi.cart.max_generic_quantity', 9999) || $price > 100000) {
                throw new InvalidArgumentException('Quantità o importo fuori misura in una riga dell\'ordine.');
            }
            $items[] = ['kind' => 'generic', 'description' => mb_substr($description, 0, 255), 'quantity' => $quantity, 'unit_price' => $price, 'amount' => round($quantity * $price, 2)];
        }
        if (! $items) {
            throw new InvalidArgumentException('Compila almeno una riga dell\'ordine.');
        }

        return ['items' => $items, 'shipping' => null, 'total' => round(array_sum(array_column($items, 'amount')), 2), 'vat_note' => 'Prezzi IVA compresa.', 'goods_type' => $input['goods_type'] ?? null];
    }

    /** Nota sulla riga del plafond: "Sconto 4% (12,00 €)". */
    public static function plafondNote(array $p): string
    {
        return 'Sconto '.OrderPrices::plain($p['discount_percent']).'% ('.number_format($p['discount'], 2, ',', '.').' €)';
    }

    private function money(float $value): string
    {
        return number_format($value, 2, ',', '.').' €';
    }
}
