<?php

namespace App\Mail;

use App\Models\BillingInviteSend;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/** Invito a fatturare del mese al dealer, all'agente o al capoarea: riepilogo, layout della fattura da emettere e link all'area riservata. */
class BillingInviteMail extends Mailable
{
    public function __construct(public BillingInviteSend $send) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: 'Invito a fatturare '.$this->send->month->translatedFormat('F Y').' · '.$this->send->partyName());
    }

    public function content(): Content
    {
        return new Content(view: 'emails.billing-invite', with: ['doc' => $this->send->document()]);
    }
}
