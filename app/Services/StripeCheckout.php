<?php

namespace App\Services;

use App\Models\ActivityLog;
use App\Models\Order;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * Pagamento con carta tramite Stripe Checkout (pagina di Stripe: nessun dato di carta passa dal portale).
 * Senza STRIPE_SECRET nel .env è spento e si paga solo con bonifico. Nessuna libreria: API REST con Http.
 *
 * L'ordine diventa "pagato" solo dopo una verifica lato server: al ritorno da Stripe (si rilegge la sessione
 * con la chiave segreta) o dal webhook firmato checkout.session.completed.
 */
class StripeCheckout
{
    public function __construct(private readonly OrderPaidNotifier $notifier = new OrderPaidNotifier) {}

    private const API = 'https://api.stripe.com/v1/';

    public function enabled(): bool
    {
        return (bool) config('effepi.stripe.secret');
    }

    /**
     * Crea la sessione di pagamento per tutti gli ordini del carrello e restituisce l'indirizzo di Stripe.
     *
     * @param  Collection<int, Order>  $orders
     */
    public function createSession(Collection $orders, string $ref): string
    {
        $params = [
            'mode' => 'payment',
            'locale' => 'it',
            'client_reference_id' => $ref,
            'customer_email' => $orders->first()->customer_email,
            'success_url' => route('orders.group', $ref).'?pagamento=ok&session_id={CHECKOUT_SESSION_ID}',
            'cancel_url' => route('orders.group', $ref).'?pagamento=annullato',
            'metadata' => ['cart_ref' => $ref],
            'payment_intent_data' => ['description' => 'Ordine '.$ref.' · '.$orders->first()->business_name, 'metadata' => ['cart_ref' => $ref]],
            'line_items' => $orders->values()->map(fn (Order $o) => [
                'quantity' => 1,
                'price_data' => [
                    'currency' => 'eur',
                    'unit_amount' => $this->cents($o->total),
                    'product_data' => ['name' => $o->typeLabel().' '.$o->number],
                ],
            ])->all(),
        ];

        $session = $this->call('post', 'checkout/sessions', $params);
        Order::query()->whereKey($orders->modelKeys())->update(['stripe_session_id' => $session['id']]);

        return $session['url'];
    }

    public function retrieve(string $sessionId): array
    {
        return $this->call('get', 'checkout/sessions/'.rawurlencode($sessionId));
    }

    /**
     * Segna pagati gli ordini della sessione se Stripe dice "paid" e l'importo torna col totale.
     * Restituisce il numero di ordini segnati.
     */
    public function settle(array $session): int
    {
        $ref = (string) ($session['metadata']['cart_ref'] ?? $session['client_reference_id'] ?? '');
        if ($ref === '' || ($session['payment_status'] ?? null) !== 'paid') {
            return 0;
        }
        $orders = Order::query()->inGroup($ref)->where('stripe_session_id', $session['id'] ?? '')->get();
        if ($orders->isEmpty() || $orders->sum(fn (Order $o) => $this->cents($o->total)) !== (int) ($session['amount_total'] ?? -1)) {
            return 0;
        }
        $marked = collect();
        foreach ($orders as $order) {
            // Il ritorno dalla pagina di Stripe e il webhook possono arrivare insieme: chi segna per primo avvisa, l'altro no.
            $first = Order::query()->whereKey($order->id)->where('payment_status', '!=', 'pagato')
                ->update(['payment_status' => 'pagato', 'paid_at' => now(), 'payment_method' => 'carta']);
            if ($first) {
                ActivityLog::record('order.paid_card', $order, ['stripe_session' => $session['id']]);
                $marked->push($order->refresh());
            }
        }
        $this->notifier->send($marked);

        return $marked->count();
    }

    /** Firma del webhook (intestazione Stripe-Signature: t=...,v1=...), tolleranza 5 minuti. */
    public function validSignature(string $payload, ?string $header): bool
    {
        $secret = (string) config('effepi.stripe.webhook_secret');
        if ($secret === '' || ! $header) {
            return false;
        }
        $parts = [];
        foreach (explode(',', $header) as $piece) {
            [$k, $v] = array_pad(explode('=', trim($piece), 2), 2, '');
            $parts[$k][] = $v;
        }
        $time = (int) ($parts['t'][0] ?? 0);
        if (! $time || abs(time() - $time) > 300) {
            return false;
        }
        $expected = hash_hmac('sha256', $time.'.'.$payload, $secret);
        foreach ($parts['v1'] ?? [] as $signature) {
            if (hash_equals($expected, $signature)) {
                return true;
            }
        }

        return false;
    }

    private function cents($amount): int
    {
        return (int) round(((float) $amount) * 100);
    }

    private function call(string $method, string $path, array $params = []): array
    {
        $request = Http::withToken((string) config('effepi.stripe.secret'))->asForm()->timeout(20);
        $response = $method === 'get' ? $request->get(self::API.$path, $params) : $request->post(self::API.$path, $params);
        if ($response->failed()) {
            throw new RuntimeException('Stripe: '.($response->json('error.message') ?? 'errore '.$response->status()));
        }

        return $response->json();
    }
}
