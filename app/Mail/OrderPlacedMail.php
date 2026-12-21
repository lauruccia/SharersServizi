<?php

namespace App\Mail;

use App\Models\Order;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Support\Collection;

/** Conferma di un ordine: tutte le parti del carrello (un ordine per tipo) in un'email sola. */
class OrderPlacedMail extends Mailable
{
    /** @var Collection<int, Order> */
    public Collection $orders;

    public Order $order;

    public function __construct(Order|Collection $orders)
    {
        $this->orders = $orders instanceof Order ? collect([$orders]) : $orders->values();
        $this->order = $this->orders->first();
    }

    public function envelope(): Envelope
    {
        $parts = $this->orders->count();
        $label = $parts > 1 ? 'Ordine '.$this->order->groupRef().' ('.$parts.' parti)' : $this->order->typeLabel().' '.$this->order->number;

        return new Envelope(subject: $label.' · '.$this->order->business_name);
    }

    public function content(): Content
    {
        return new Content(view: 'emails.order-placed', with: [
            'grandTotal' => round($this->orders->sum(fn (Order $o) => (float) $o->total), 2),
            'unknownShipping' => $this->orders->contains(fn (Order $o) => $o->shipping_cost === null),
        ]);
    }
}
