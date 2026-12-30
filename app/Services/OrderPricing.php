<?php

namespace App\Services;

use App\Models\OtherOperator;
use InvalidArgumentException;

/**
 * Regole di prezzo degli ordini (docs/04-ordini-e-prezzi.md).
 * Unico punto in cui si calcolano i totali: il browser mostra solo un'anteprima.
 */
class OrderPricing
{
    /** @param array|null $prices prezzi da usare (null = quelli di oggi, modificabili dal back office) */
    public function __construct(private readonly ?array $prices = null) {}

    private function prices(string $key): mixed
    {
        return data_get($this->prices ?? OrderPrices::current(), $key);
    }

    /** Plafond ricariche Optima: uno sconto fino alla soglia e uno oltre, più bassi con carta (OrderPrices). */
    public function plafond(float $amount, string $method = 'bonifico'): array
    {
        $cfg = $this->prices('plafond');
        if ($amount < $cfg['min'] || $amount > $cfg['max'] || ! in_array((int) $amount, $cfg['amounts'], true) || (float) (int) $amount !== $amount) {
            throw new InvalidArgumentException("Il plafond deve essere uno dei tagli previsti, tra {$cfg['min']} e {$cfg['max']} euro.");
        }

        return $this->plafondDiscount($amount, $method);
    }

    /** Sconto e costo di un taglio di plafond secondo il modo di pagare (senza controllare che il taglio sia ancora in vendita). */
    public function plafondDiscount(float $amount, string $method = 'bonifico'): array
    {
        $cfg = $this->prices('plafond');
        $key = $amount <= $cfg['threshold'] ? 'discount_low' : 'discount_high';
        $percent = $method === 'carta' ? $this->prices('card.plafond_'.$key) : $cfg[$key];
        $discount = round($amount * $percent / 100, 2);

        return ['amount' => $amount, 'discount_percent' => $percent, 'discount' => $discount, 'cost' => round($amount - $discount, 2)];
    }

    /** Aumento a pezzo delle SIM altri operatori per chi paga con carta. */
    public function cardExtra(): float
    {
        return (float) $this->prices('card.sim_altri_extra');
    }

    /** SIM Optima: multipli di 20; un prezzo fino alla soglia, oltre la soglia quello più basso su tutte. */
    public function simOptima(int $quantity): array
    {
        $cfg = $this->prices('sim_optima');
        if ($quantity <= 0 || $quantity > $cfg['max_quantity'] || $quantity % $cfg['multiple'] !== 0) {
            throw new InvalidArgumentException("Le SIM Optima si ordinano a multipli di {$cfg['multiple']}.");
        }
        $unit = $quantity <= $cfg['threshold'] ? $cfg['price_low_qty'] : $cfg['price_high_qty'];

        return ['quantity' => $quantity, 'unit_price' => $unit, 'cost' => round($quantity * $unit, 2)];
    }

    /**
     * Ordine Optima completo: plafond e/o SIM. Trasporto solo se ci sono SIM.
     */
    public function optimaOrder(?float $plafond, ?int $sims, string $method = 'bonifico'): array
    {
        $p = $plafond ? $this->plafond($plafond, $method) : null;
        $s = $sims ? $this->simOptima($sims) : null;
        if (! $p && ! $s) {
            throw new InvalidArgumentException('Scegli un plafond o una quantità di SIM.');
        }
        $shipping = $s ? (float) $this->prices('sim_optima.shipping') : 0.0;

        return [
            'plafond' => $p,
            'sims' => $s,
            'shipping' => $shipping,
            'total' => round(($p['cost'] ?? 0) + ($s['cost'] ?? 0) + $shipping, 2),
        ];
    }

    /**
     * SIM altri operatori: listino gestito dal back office (pagina "Altri operatori").
     * Per ogni operatore si sceglie uno dei pacchetti previsti; lo scaglione si conta sui pezzi
     * di quell'operatore e il suo prezzo vale per tutte le SIM della riga. Trasporto fisso per ordine (articolo NS74).
     *
     * @param  array<int|string, int>  $packages  id operatore => pezzi
     */
    public function otherOperatorsOrder(array $packages, string $method = 'bonifico'): array
    {
        $extra = $method === 'carta' ? $this->cardExtra() : 0.0;
        $operators = OtherOperator::query()->active()->ordered()->with('tiers')->get()->keyBy('id');
        $lines = [];
        foreach ($packages as $id => $pieces) {
            $pieces = (int) $pieces;
            if (! $pieces) {
                continue;
            }
            $operator = $operators->get((int) $id);
            if (! $operator) {
                throw new InvalidArgumentException('Operatore non più disponibile: ricarica la pagina e riprova.');
            }
            if (! in_array($pieces, $operator->quantityList(), true)) {
                throw new InvalidArgumentException("Pacchetto non valido per {$operator->name}: scegli tra ".implode(', ', $operator->quantityList()).' SIM.');
            }
            $tier = $operator->tierFor($pieces);
            if (! $tier) {
                throw new InvalidArgumentException("Per {$operator->name} manca il listino: avvisa il back office.");
            }
            $unit = round((float) $tier->price + $extra, 2);
            $lines[] = [
                'operator_id' => $operator->id, 'operator' => $operator->name, 'quantity' => $pieces,
                'unit_price' => $unit, 'cost' => round($pieces * $unit, 2), 'card_extra' => $extra ?: null,
                'effepi_cost' => round($pieces * $tier->cost, 2), 'agent_margin' => round($pieces * $tier->agent_margin, 2),
            ];
        }
        if (! $lines) {
            throw new InvalidArgumentException('Scegli almeno un pacchetto.');
        }
        $shipping = (float) $this->prices('sim_altri.shipping');

        return ['lines' => $lines, 'shipping' => $shipping, 'total' => round(array_sum(array_column($lines, 'cost')) + $shipping, 2)];
    }

    /**
     * Costo d'acquisto Effepi e margine dell'agente per una riga (solo back office), col listino attuale.
     * Serve per gli ordini fatti prima che le righe salvassero questi valori.
     *
     * @return array{cost: float, agent_margin: float}
     */
    public function otherOperatorMargins(OtherOperator $operator, int $pieces): array
    {
        $tier = $operator->tierFor($pieces);

        return [
            'cost' => round($pieces * ($tier->cost ?? 0), 2),
            'agent_margin' => round($pieces * ($tier->agent_margin ?? 0), 2),
        ];
    }
}
