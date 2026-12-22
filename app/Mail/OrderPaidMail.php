<?php

namespace App\Mail;

use App\Models\Order;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Support\Collection;

/** "Ordine pagato": avvisa la gestione ordini che la merce si può preparare e spedire. */
class OrderPaidMail extends Mailable
{
    public Order $order;

    /** @param  Collection<int, Order>  $orders  le parti del carrello appena pagate */
    public function __construct(public Collection $orders)
    {
        $this->orders = $orders->values();
        $this->order = $this->orders->first();
    }

    public function envelope(): Envelope
    {
        return new Envelope(subject: 'Ordine pagato, da spedire: '.$this->order->groupRef().' · '.$this->order->business_name);
    }

    public function content(): Content
    {
        return new Content(view: 'emails.order-paid', with: [
            'grandTotal' => round($this->orders->sum(fn (Order $o) => (float) $o->total), 2),
        ]);
    }
}
