<?php

namespace App\Services;

use App\Models\Appointment;
use App\Models\GoogleAccount;
use App\Models\RegistrationRequest;
use App\Models\User;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * Google Calendar e Meet sul calendario principale del manager (Roberto o Stefania).
 * Se il manager non ha collegato Google, o Google non risponde, si comporta come
 * LocalCalendar: la prenotazione non fallisce mai per colpa del calendario.
 */
class GoogleCalendar implements CalendarGateway
{
    private const API = 'https://www.googleapis.com/calendar/v3';

    public function __construct(private GoogleOAuth $oauth) {}

    public function busySlots(User $manager, CarbonInterface $day): array
    {
        $account = $this->usableAccount($manager);
        if (! $account) {
            return [];
        }

        $tz = config('app.timezone');
        $cfg = config('effepi.videocall');
        $date = $day->toDateString();
        $from = CarbonImmutable::parse($date, $tz)->setTimeFromTimeString($cfg['start']);
        $to = CarbonImmutable::parse($date, $tz)->setTimeFromTimeString($cfg['end']);

        try {
            $busy = $this->http($account)->post(self::API.'/freeBusy', [
                'timeMin' => $from->toRfc3339String(),
                'timeMax' => $to->toRfc3339String(),
                'timeZone' => $tz,
                'items' => [['id' => 'primary']],
            ])->throw()->json('calendars.primary.busy', []);
        } catch (\Throwable $e) {
            Log::warning('Google Calendar: lettura disponibilità non riuscita: '.$e->getMessage());

            return [];
        }

        $intervals = array_map(fn (array $b) => [CarbonImmutable::parse($b['start']), CarbonImmutable::parse($b['end'])], $busy);
        $taken = [];
        $cursor = $from;
        while ($cursor->addMinutes($cfg['slot_minutes'])->lessThanOrEqualTo($to)) {
            $slotEnd = $cursor->addMinutes($cfg['slot_minutes']);
            foreach ($intervals as [$start, $end]) {
                // Lo slot è occupato se si sovrappone a un impegno (la fine dell'impegno è esclusa).
                if ($cursor->lessThan($end) && $slotEnd->greaterThan($start)) {
                    $taken[] = $cursor->format('H:i');
                    break;
                }
            }
            $cursor = $slotEnd;
        }

        return $taken;
    }

    public function createMeeting(RegistrationRequest $request): array
    {
        $description = collect([
            'Videocall di presentazione con un nuovo '.($request->isDealer() ? 'dealer' : 'agente').' (registrazione dal sito).',
            '',
            'Nome: '.$request->name,
            $request->business_name ? 'Attività: '.$request->business_name.($request->activity_type ? ' ('.$request->activity_type.')' : '') : null,
            'Regione: '.$request->region.($request->isDealer() ? ($request->municipality ? ', '.$request->municipality : '') : ($request->zones ? ', '.$request->zones : '')),
            'Telefono: '.$request->phone,
            'Email: '.$request->email,
        ])->filter(fn ($line) => $line !== null)->implode("\n");

        return $this->insertEvent(
            $request->manager,
            config('effepi.meeting_types.conoscenza').': '.$request->displayName(),
            $description,
            $request->meeting_at,
            $request->email,
            $request->name,
        );
    }

    public function createAppointment(Appointment $appointment): array
    {
        $user = $appointment->user;
        $description = collect([
            'Call di allineamento con un utente già registrato al portale.',
            '',
            'Nome: '.$user->name.' ('.$user->roleLabel().')',
            $appointment->region ? 'Regione: '.$appointment->region : null,
            $user->bookingPhone() ? 'Telefono: '.$user->bookingPhone() : null,
            'Email: '.$user->email,
            $appointment->note ? "\nNote: ".$appointment->note : null,
        ])->filter(fn ($line) => $line !== null)->implode("\n");

        return $this->insertEvent(
            $appointment->manager,
            $appointment->typeLabel().': '.$user->name,
            $description,
            $appointment->meeting_at,
            $user->email,
            $user->name,
        );
    }

    public function cancelEvent(?User $manager, ?string $eventId): void
    {
        $account = $manager ? $this->usableAccount($manager) : null;
        if (! $account || ! $eventId) {
            return;
        }

        try {
            $res = $this->http($account)->withQueryParameters(['sendUpdates' => 'all'])
                ->delete(self::API.'/calendars/primary/events/'.rawurlencode($eventId));
            // 404 e 410: l'evento è già stato tolto a mano da Google Calendar, va bene così.
            if ($res->failed() && ! in_array($res->status(), [404, 410], true)) {
                $res->throw();
            }
        } catch (\Throwable $e) {
            Log::warning('Google Calendar: evento non eliminato: '.$e->getMessage());
        }
    }

    /**
     * Com'è oggi l'evento su Google (per allineare il portale a quello che il manager fa dal suo calendario).
     *
     * @return array{state: 'ok'|'deleted'|'error', start: ?CarbonImmutable, meet_url: ?string}
     */
    public function fetchEvent(User $manager, string $eventId): array
    {
        $account = $this->usableAccount($manager);
        if (! $account) {
            return ['state' => 'error', 'start' => null, 'meet_url' => null];
        }

        try {
            $res = $this->http($account)->get(self::API.'/calendars/primary/events/'.rawurlencode($eventId));
            if (in_array($res->status(), [404, 410], true)) {
                return ['state' => 'deleted', 'start' => null, 'meet_url' => null];
            }
            $event = $res->throw()->json() ?? [];
        } catch (\Throwable $e) {
            Log::warning('Google Calendar: evento non letto: '.$e->getMessage());

            return ['state' => 'error', 'start' => null, 'meet_url' => null];
        }

        if (($event['status'] ?? null) === 'cancelled') {
            return ['state' => 'deleted', 'start' => null, 'meet_url' => null];
        }
        $start = ! empty($event['start']['dateTime'])
            ? CarbonImmutable::parse($event['start']['dateTime'])->setTimezone(config('app.timezone'))
            : null;

        return ['state' => 'ok', 'start' => $start, 'meet_url' => $this->meetLink($event)];
    }

    /**
     * @return array{event_id: ?string, meet_url: ?string}
     */
    private function insertEvent(?User $manager, string $summary, string $description, CarbonInterface $start, string $attendeeEmail, string $attendeeName): array
    {
        $none = ['event_id' => null, 'meet_url' => null];
        $account = $manager ? $this->usableAccount($manager) : null;
        if (! $account) {
            return $none;
        }

        $tz = config('app.timezone');
        $startAt = CarbonImmutable::instance($start)->setTimezone($tz);
        $endAt = $startAt->addMinutes(config('effepi.videocall.slot_minutes'));

        try {
            $http = $this->http($account);
            $event = $http->withQueryParameters(['conferenceDataVersion' => 1, 'sendUpdates' => 'all'])
                ->post(self::API.'/calendars/primary/events', [
                    'summary' => $summary,
                    'description' => $description,
                    'start' => ['dateTime' => $startAt->toRfc3339String(), 'timeZone' => $tz],
                    'end' => ['dateTime' => $endAt->toRfc3339String(), 'timeZone' => $tz],
                    'attendees' => [['email' => $attendeeEmail, 'displayName' => $attendeeName]],
                    'conferenceData' => ['createRequest' => [
                        'requestId' => (string) Str::uuid(),
                        'conferenceSolutionKey' => ['type' => 'hangoutsMeet'],
                    ]],
                ])->throw()->json();

            $link = $this->meetLink($event);
            if (! $link && ! empty($event['id'])) {
                // Google crea la conferenza in modo asincrono: una seconda lettura dopo un istante.
                usleep(700_000);
                $link = $this->meetLink($http->get(self::API.'/calendars/primary/events/'.rawurlencode($event['id']))->json() ?? []);
            }

            return ['event_id' => $event['id'] ?? null, 'meet_url' => $link];
        } catch (\Throwable $e) {
            Log::warning('Google Calendar: evento non creato: '.$e->getMessage());

            return $none;
        }
    }

    /** Il link Meet dentro la risposta di Google. */
    private function meetLink(array $event): ?string
    {
        if (! empty($event['hangoutLink'])) {
            return $event['hangoutLink'];
        }
        foreach ($event['conferenceData']['entryPoints'] ?? [] as $entry) {
            if (($entry['entryPointType'] ?? null) === 'video' && ! empty($entry['uri'])) {
                return $entry['uri'];
            }
        }

        return null;
    }

    private function usableAccount(User $manager): ?GoogleAccount
    {
        $account = $manager->googleAccount;

        return $account && $account->isUsable() ? $account : null;
    }

    private function http(GoogleAccount $account): PendingRequest
    {
        return Http::withToken($this->oauth->accessToken($account))->acceptJson()->timeout(10);
    }
}
