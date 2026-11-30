<?php

namespace App\Mail;

use App\Models\Appointment;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/** Avviso a Roberto o Stefania: nuova call di allineamento prenotata, oppure annullata. */
class AppointmentManagerMail extends Mailable
{
    public function __construct(public Appointment $appointment, public bool $cancelled = false) {}

    public function envelope(): Envelope
    {
        $when = $this->appointment->meeting_at->isoFormat('ddd D MMM').' alle '.$this->appointment->meeting_at->format('H:i');

        return new Envelope(subject: ($this->cancelled ? 'Call annullata' : 'Nuova call di allineamento').': '.$this->appointment->user->name.', '.$when);
    }

    public function content(): Content
    {
        return new Content(view: 'emails.appointment-manager');
    }
}
