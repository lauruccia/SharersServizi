<?php

namespace App\Services;

use App\Mail\OrderPaidMail;
use App\Models\Order;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Mail;
use Throwable;

/** Email alla gestione ordini quando un ordine risulta pagato (bonifico segnato dal back office o carta con Stripe). */
class OrderPaidNotifier
{
    /** @param  Collection<int, Order>  $orders  le parti appena pagate dello stesso carrello */
    public function send(Collection $orders): bool
    {
        if ($orders->isEmpty()) {
            return true;
        }
        try {
            Mail::to(config('effepi.mail.orders'))->send(new OrderPaidMail($orders->each->loadMissing('items')));

            return true;
        } catch (Throwable $e) {
            // Il pagamento resta registrato: l'ordine è comunque in "Da preparare e spedire" nella Panoramica.
            report($e);

            return false;
        }
    }
}
