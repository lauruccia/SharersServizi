<?php

namespace App\Services;

use App\Models\Appointment;
use App\Models\RegistrationRequest;
use App\Models\User;
use Carbon\CarbonInterface;

/**
 * Collegamento al calendario dei manager.
 * Con le chiavi Google nel .env è attiva GoogleCalendar; senza, LocalCalendar
 * (solo prenotazioni salvate nel portale, nessun link Meet). Vedi docs/06-integrazioni.md.
 *
 * Nessun metodo deve far fallire la prenotazione: se Google non risponde, la
 * prenotazione resta valida e il link Meet va mandato a mano.
 */
interface CalendarGateway
{
    /**
     * Orari già occupati sul calendario esterno del manager in quel giorno.
     *
     * @return list<string> orari "H:i"
     */
    public function busySlots(User $manager, CarbonInterface $day): array;

    /**
     * Crea l'evento della call di conoscenza (candidato).
     *
     * @return array{event_id: ?string, meet_url: ?string}
     */
    public function createMeeting(RegistrationRequest $request): array;

    /**
     * Crea l'evento della call di allineamento (utente già registrato).
     *
     * @return array{event_id: ?string, meet_url: ?string}
     */
    public function createAppointment(Appointment $appointment): array;

    /** Elimina l'evento (e avvisa l'invitato). Non fa nulla se l'evento non esiste più. */
    public function cancelEvent(?User $manager, ?string $eventId): void;
}
