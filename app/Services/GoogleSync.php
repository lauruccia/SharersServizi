<?php

namespace App\Services;

use App\Models\ActivityLog;
use App\Models\Appointment;
use App\Models\GoogleAccount;
use App\Models\RegistrationRequest;
use App\Models\User;
use Illuminate\Support\Facades\Log;

/**
 * Tiene allineato il portale con il Google Calendar di Roberto e Stefania.
 *
 * Il portale scrive su Google (evento con Meet) quando qualcuno prenota; qui si controlla la strada inversa:
 *  - evento cancellato dal manager su Google  -> la call è annullata nel portale e l'orario torna libero;
 *  - evento spostato dal manager su Google    -> il portale prende il nuovo orario;
 *  - call prenotata quando Google non era collegato o non rispondeva -> l'evento con il link Meet si crea adesso.
 *
 * Gira ogni pochi minuti dallo scheduler (cron di cPanel) e subito dopo il collegamento di un manager.
 * Non lancia mai eccezioni: un problema di Google non deve rompere né il cron né la pagina.
 */
class GoogleSync
{
    /** Quante call future per manager si controllano a ogni passaggio. */
    private const LIMIT = 100;

    public function __construct(private GoogleCalendar $calendar) {}

    /**
     * @return array{checked: int, cancelled: int, moved: int, created: int}
     */
    public function syncAll(): array
    {
        $total = ['checked' => 0, 'cancelled' => 0, 'moved' => 0, 'created' => 0];
        GoogleAccount::query()->whereNull('revoked_at')->with('user')->get()->each(function (GoogleAccount $account) use (&$total) {
            if (! $account->user) {
                return;
            }
            foreach ($this->syncManager($account->user) as $key => $n) {
                $total[$key] += $n;
            }
        });

        return $total;
    }

    /**
     * @param  int  $minAgeMinutes  le prenotazioni più recenti si lasciano stare: stanno ancora creando l'evento
     * @return array{checked: int, cancelled: int, moved: int, created: int}
     */
    public function syncManager(User $manager, int $minAgeMinutes = 2): array
    {
        $result = ['checked' => 0, 'cancelled' => 0, 'moved' => 0, 'created' => 0];
        $account = $manager->googleAccount;
        if (! $account || ! $account->isUsable()) {
            return $result;
        }

        try {
            $appointments = Appointment::query()->upcoming()->where('manager_id', $manager->id)
                ->with(['user', 'manager'])->orderBy('meeting_at')->limit(self::LIMIT)->get();
            $registrations = RegistrationRequest::query()->where('meeting_manager_id', $manager->id)
                ->where('status', '!=', RegistrationRequest::REJECTED)->whereNull('meeting_cancelled_at')
                ->where('meeting_at', '>', now())->with('manager')->orderBy('meeting_at')->limit(self::LIMIT)->get();

            foreach ($appointments->concat($registrations) as $call) {
                $this->syncCall($manager, $call, $minAgeMinutes, $result);
            }
            $account->refresh();
            if ($account->isUsable()) {
                $account->update(['last_synced_at' => now()]);
            }
        } catch (\Throwable $e) {
            Log::warning('Sincronizzazione Google non riuscita per '.$manager->username.': '.$e->getMessage());
        }

        return $result;
    }

    /** @param  array{checked: int, cancelled: int, moved: int, created: int}  $result */
    private function syncCall(User $manager, Appointment|RegistrationRequest $call, int $minAgeMinutes, array &$result): void
    {
        $isAppointment = $call instanceof Appointment;

        if (! $call->google_event_id) {
            // Prenotata senza Google: ora che c'è, si crea l'evento (con Meet e invito all'utente).
            if ($call->created_at && $call->created_at->greaterThan(now()->subMinutes($minAgeMinutes))) {
                return;
            }
            $meeting = $isAppointment ? $this->calendar->createAppointment($call) : $this->calendar->createMeeting($call);
            if ($meeting['event_id']) {
                $call->update(['google_event_id' => $meeting['event_id'], 'meet_url' => $meeting['meet_url']]);
                $result['created']++;
            }

            return;
        }

        $result['checked']++;
        $event = $this->calendar->fetchEvent($manager, $call->google_event_id);
        if ($event['state'] === 'error') {
            return; // Google non risponde: si riprova al prossimo passaggio
        }

        if ($event['state'] === 'deleted') {
            if ($isAppointment) {
                $call->update(['status' => Appointment::CANCELLED]);
            } else {
                $call->update(['meeting_cancelled_at' => now()]);
            }
            ActivityLog::record($isAppointment ? 'appointment.cancelled_on_google' : 'registration.meeting_cancelled_on_google', $call);
            $result['cancelled']++;

            return;
        }

        $changes = [];
        if ($event['start'] && $event['start']->format('Y-m-d H:i') !== $call->meeting_at->format('Y-m-d H:i')) {
            $changes['meeting_at'] = $event['start']->setTimezone(config('app.timezone'))->format('Y-m-d H:i:00');
            $result['moved']++;
        }
        if ($event['meet_url'] && $event['meet_url'] !== $call->meet_url) {
            $changes['meet_url'] = $event['meet_url'];
        }
        if ($changes) {
            $call->update($changes);
            if (isset($changes['meeting_at'])) {
                ActivityLog::record($isAppointment ? 'appointment.moved_on_google' : 'registration.meeting_moved_on_google', $call, ['to' => $changes['meeting_at']]);
            }
        }
    }
}
