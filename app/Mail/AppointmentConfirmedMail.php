<?php

namespace App\Mail;

use App\Models\Appointment;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/** Conferma all'utente che ha prenotato la call di allineamento. */
class AppointmentConfirmedMail extends Mailable
{
    public function __construct(public Appointment $appointment) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: 'Call confermata: '.$this->appointment->meeting_at->isoFormat('ddd D MMM').' alle '.$this->appointment->meeting_at->format('H:i'));
    }

    public function content(): Content
    {
        return new Content(view: 'emails.appointment-confirmed');
    }
}
