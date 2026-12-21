<?php

namespace App\Http\Controllers;

use App\Services\StripeCheckout;
use Illuminate\Http\Request;

/**
 * Webhook di Stripe (evento checkout.session.completed): segna pagati gli ordini anche se chi ha pagato
 * chiude il browser prima di tornare sul portale. Escluso dal CSRF in bootstrap/app.php, verificato con la firma.
 */
class StripeWebhookController extends Controller
{
    public function __invoke(Request $request, StripeCheckout $stripe)
    {
        $payload = $request->getContent();
        if (! $stripe->enabled() || ! $stripe->validSignature($payload, $request->header('Stripe-Signature'))) {
            return response('firma non valida', 400);
        }
        $event = json_decode($payload, true);
        if (in_array($event['type'] ?? null, ['checkout.session.completed', 'checkout.session.async_payment_succeeded'], true)) {
            $stripe->settle((array) ($event['data']['object'] ?? []));
        }

        return response('ok');
    }
}
