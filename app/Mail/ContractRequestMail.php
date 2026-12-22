<?php

namespace App\Mail;

use App\Models\ContractRequest;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/**
 * Avviso su una pratica: al back office quando arriva o viene integrata, al dealer quando cambia stato.
 * Niente documenti, IBAN o contatti del cliente nell'email: si aprono solo dal portale.
 */
class ContractRequestMail extends Mailable
{
    public function __construct(public ContractRequest $contract, public bool $toStaff, public string $headline) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: $this->headline.' · pratica #'.$this->contract->id.($this->toStaff ? ' · '.$this->contract->dealer->business_name : ''));
    }

    public function content(): Content
    {
        return new Content(view: 'emails.contract-request');
    }
}
