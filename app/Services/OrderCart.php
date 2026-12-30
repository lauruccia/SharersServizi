<?php

namespace App\Services;

use App\Models\Dealer;
use App\Models\OtherOperator;
use Illuminate\Contracts\Session\Session;
use Illuminate\Support\Str;
use InvalidArgumentException;

/**
 * Carrello unico degli ordini (21/12/2026).
 *
 * Nel carrello stanno solo le scelte (taglio del plafond, SIM, pacchetti, pezzi delle promo, righe libere):
 * prezzi e totali li ricalcola sempre OrderBuilder, sia alla cassa sia all'invio. All'invio ogni tipo diventa
 * un ordine a sé (stesso cart_ref), così IVA, trasporto, export e conteggi restano quelli di sempre.
 */
class OrderCart
{
    public const SESSION_KEY = 'order_cart';

    /** Ordine in cui compaiono i tipi nel carrello e nei riepiloghi. */
    public const TYPES = ['optima', 'altri_operatori', 'promo', 'generico'];

    public function __construct(private OrderBuilder $builder) {}

    public function get(Session $session): ?array
    {
        $cart = $session->get(self::SESSION_KEY);

        return is_array($cart) ? $cart : null;
    }

    public function put(Session $session, array $cart): void
    {
        $cart['token'] ??= (string) Str::uuid();
        $session->put(self::SESSION_KEY, $cart);
    }

    public function forget(Session $session): void
    {
        $session->forget(self::SESSION_KEY);
    }

    /**
     * Pulisce quello che arriva dal modulo: solo numeri interi, niente righe vuote.
     * Le righe libere (ordine generico) solo per il back office.
     */
    public function normalize(array $input, int $dealerId, bool $withGeneric): array
    {
        $ints = fn ($values) => collect((array) $values)
            ->mapWithKeys(fn ($v, $k) => [(int) $k => is_scalar($v) ? (int) $v : 0])
            ->filter(fn (int $v, int $k) => $k > 0 && $v > 0)->all();

        $rows = [];
        if ($withGeneric) {
            foreach (array_slice((array) ($input['rows'] ?? []), 0, 5) as $row) {
                if (! is_array($row)) {
                    continue;
                }
                $row = [
                    'quantity' => is_scalar($row['quantity'] ?? null) ? trim((string) $row['quantity']) : '',
                    'description' => is_scalar($row['description'] ?? null) ? mb_substr(trim((string) $row['description']), 0, 255) : '',
                    'unit_price' => is_scalar($row['unit_price'] ?? null) ? trim((string) $row['unit_price']) : '',
                ];
                if ($row['quantity'] !== '' || $row['description'] !== '' || $row['unit_price'] !== '') {
                    $rows[] = $row;
                }
            }
        }

        $plafond = is_scalar($input['plafond'] ?? null) ? (int) $input['plafond'] : 0;
        $sims = is_scalar($input['sim_quantity'] ?? null) ? (int) $input['sim_quantity'] : 0;

        return [
            'dealer_id' => $dealerId,
            'plafond' => $plafond > 0 ? $plafond : null,
            'sim_quantity' => $sims > 0 ? $sims : null,
            'packages' => $ints($input['packages'] ?? []),
            'promos' => $ints($input['promos'] ?? []),
            'rows' => $rows,
            'goods_type' => $withGeneric && is_scalar($input['goods_type'] ?? null) ? mb_substr(trim((string) $input['goods_type']), 0, 120) : null,
        ];
    }

    public function isEmpty(?array $cart): bool
    {
        return ! $cart || $this->count($cart) === 0;
    }

    /** Quante voci ci sono nel carrello (per il numerino sul pulsante "Ordina"). */
    public function count(array $cart): int
    {
        return ($cart['plafond'] ? 1 : 0) + ($cart['sim_quantity'] ? 1 : 0)
            + count($cart['packages'] ?? []) + count($cart['promos'] ?? []) + count($cart['rows'] ?? []);
    }

    /**
     * Prezzi del server per ogni tipo presente nel carrello.
     *
     * @return array<string, array{items: list<array>, shipping: ?float, total: float, vat_note: string, goods_type: ?string}>
     *
     * @throws InvalidArgumentException con un messaggio da mostrare a chi ordina
     */
    public function parts(array $cart, string $method = 'bonifico'): array
    {
        $parts = [];
        if (($cart['plafond'] ?? null) || ($cart['sim_quantity'] ?? null)) {
            $parts['optima'] = $this->builder->build('optima', ['plafond' => $cart['plafond'], 'sim_quantity' => $cart['sim_quantity']], $method);
        }
        if ($cart['packages'] ?? []) {
            $parts['altri_operatori'] = $this->builder->build('altri_operatori', ['packages' => $cart['packages']], $method);
        }
        if ($cart['promos'] ?? []) {
            $parts['promo'] = $this->builder->build('promo', ['promos' => $cart['promos'], 'dealer_id' => $cart['dealer_id'] ?? null]);
        }
        if ($cart['rows'] ?? []) {
            if (! ($cart['goods_type'] ?? null)) {
                throw new InvalidArgumentException('Indica il tipo di merce dell\'ordine libero.');
            }
            $parts['generico'] = $this->builder->build('generico', ['rows' => $cart['rows'], 'goods_type' => $cart['goods_type']]);
        }
        if (! $parts) {
            throw new InvalidArgumentException('Il carrello è vuoto: scegli almeno un prodotto.');
        }

        return $this->applySingleShipping($parts);
    }

    /** Un solo trasporto (il più alto) se Effepi spedisce tutto in un pacco: config effepi.cart.single_shipping. */
    private function applySingleShipping(array $parts): array
    {
        $paid = array_filter($parts, fn (array $p) => (float) $p['shipping'] > 0);
        if (! config('effepi.cart.single_shipping') || count($paid) < 2) {
            return $parts;
        }
        $keep = array_key_first(collect($paid)->sortByDesc('shipping')->all());
        foreach (array_keys($paid) as $type) {
            if ($type !== $keep) {
                $parts[$type]['total'] = round($parts[$type]['total'] - $parts[$type]['shipping'], 2);
                $parts[$type]['shipping'] = 0.0;
            }
        }

        return $parts;
    }

    /** @return array{total: float, shipping: float, unknown_shipping: bool, lines: int} */
    public function summary(array $parts): array
    {
        return [
            'total' => round(array_sum(array_column($parts, 'total')), 2),
            'shipping' => round(array_sum(array_map(fn ($p) => (float) $p['shipping'], $parts)), 2),
            'unknown_shipping' => collect($parts)->contains(fn ($p) => $p['shipping'] === null),
            'lines' => array_sum(array_map(fn ($p) => count($p['items']), $parts)),
        ];
    }

    /**
     * Carrello ricostruito dalle righe di un ordine già fatto ("Riordina").
     * Le promo scadute e gli operatori non più attivi restano fuori: li elenca $skipped.
     *
     * @param  iterable<\App\Models\Order>  $orders
     * @return array{cart: array, skipped: list<string>}
     */
    public function fromOrders(iterable $orders, int $dealerId, bool $withGeneric): array
    {
        $input = ['plafond' => null, 'sim_quantity' => null, 'packages' => [], 'promos' => [], 'rows' => [], 'goods_type' => null];
        $skipped = [];
        $activePromos = PromoBoard::for(auth()->user())->orderable(Dealer::query()->find($dealerId))->modelKeys();
        $activeOperators = OtherOperator::query()->active()->pluck('id')->all();

        foreach ($orders as $order) {
            foreach ($order->items as $item) {
                $kind = $item->kind ?: $this->guessKind($item);
                switch ($kind) {
                    case 'plafond':
                        $value = $item->face_value !== null ? (int) $item->face_value : $this->faceValueFrom($item->description);
                        $value ? $input['plafond'] = $value : $skipped[] = $item->description;
                        break;
                    case 'sim_optima':
                        $input['sim_quantity'] = (int) $item->quantity;
                        break;
                    case 'other_operator':
                        in_array((int) $item->other_operator_id, $activeOperators, true)
                            ? $input['packages'][(int) $item->other_operator_id] = (int) $item->quantity
                            : $skipped[] = $item->description;
                        break;
                    case 'promo':
                        in_array((int) $item->promo_id, $activePromos, true)
                            ? $input['promos'][(int) $item->promo_id] = (int) $item->quantity
                            : $skipped[] = $item->description.' (offerta non più disponibile)';
                        break;
                    default:
                        if ($withGeneric && count($input['rows']) < 5) {
                            $input['rows'][] = ['quantity' => (string) $item->quantity, 'description' => $item->description, 'unit_price' => (string) $item->unit_price];
                            $input['goods_type'] ??= $order->goods_type;
                        } else {
                            $skipped[] = $item->description;
                        }
                }
            }
        }

        return ['cart' => $this->normalize($input, $dealerId, $withGeneric), 'skipped' => $skipped];
    }

    /** Righe salvate prima del 21/12, senza "kind". */
    private function guessKind($item): string
    {
        return match (true) {
            $item->other_operator_id !== null => 'other_operator',
            $item->promo_id !== null => 'promo',
            str_starts_with((string) $item->description, 'SIM Optima') => 'sim_optima',
            str_starts_with((string) $item->description, 'Plafond ricariche') => 'plafond',
            default => 'generic',
        };
    }

    private function faceValueFrom(string $description): ?int
    {
        return preg_match('/([\d.]+),\d{2}\s*€/u', $description, $m) ? (int) str_replace('.', '', $m[1]) : null;
    }
}
