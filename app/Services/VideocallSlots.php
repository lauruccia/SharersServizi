<?php

namespace App\Services;

use App\Models\Appointment;
use App\Models\RegistrationRequest;
use App\Models\User;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

/** Orari prenotabili per la videocall di presentazione. */
class VideocallSlots
{
    public function __construct(private CalendarGateway $calendar) {}

    /** Il manager che segue le videocall di una regione. */
    public function managerFor(string $region): ?User
    {
        $username = config('effepi.manager_by_region')[$region] ?? config('effepi.default_manager');

        return User::query()->where('role', User::ROLE_ADMIN)->where('username', $username)->first()
            ?? User::query()->where('role', User::ROLE_ADMIN)->where('active', true)->orderBy('id')->first();
    }

    /**
     * Da chiamare dentro la transazione che salva la prenotazione: fa aspettare chi prenota nello stesso
     * istante con lo stesso manager, così il ricontrollo dell'orario libero vale davvero.
     */
    public function lockManager(string $region): void
    {
        if ($manager = $this->managerFor($region)) {
            User::query()->whereKey($manager->id)->lockForUpdate()->first();
        }
    }

    public function isBookableDay(CarbonInterface $day): bool
    {
        $cfg = config('effepi.videocall');
        $today = CarbonImmutable::today();

        return in_array($day->isoWeekday(), $cfg['weekdays'], true)
            && $day->greaterThanOrEqualTo($today)
            && $day->lessThanOrEqualTo($today->addDays($cfg['max_days_ahead']));
    }

    /**
     * Tutti gli orari teorici della giornata (14:00 … 18:30).
     *
     * @return list<string>
     */
    public function daySlots(): array
    {
        $cfg = config('effepi.videocall');
        $slots = [];
        $cursor = CarbonImmutable::createFromFormat('H:i', $cfg['start']);
        $end = CarbonImmutable::createFromFormat('H:i', $cfg['end']);
        while ($cursor->addMinutes($cfg['slot_minutes'])->lessThanOrEqualTo($end)) {
            $slots[] = $cursor->format('H:i');
            $cursor = $cursor->addMinutes($cfg['slot_minutes']);
        }

        return $slots;
    }

    /**
     * Orari ancora liberi per quel giorno e quella regione.
     *
     * @return list<string>
     */
    public function available(CarbonInterface $day, string $region): array
    {
        return $this->freeSlots(CarbonImmutable::parse($day->toDateString()), $this->managerFor($region), true);
    }

    /**
     * Per il calendario mensile: i giorni prenotabili con il numero di orari liberi (0 = pieno).
     * Non interroga Google (sarebbe una chiamata per giorno): l'orario esatto si verifica
     * quando l'utente sceglie il giorno.
     *
     * @return array<string, int> data "Y-m-d" => orari liberi
     */
    public function monthDays(CarbonInterface $month, string $region): array
    {
        $manager = $this->managerFor($region);
        $first = CarbonImmutable::parse($month->format('Y-m-01'));
        $days = [];
        for ($day = $first; $day->month === $first->month; $day = $day->addDay()) {
            if ($this->isBookableDay($day)) {
                $days[$day->toDateString()] = count($this->freeSlots($day, $manager, false));
            }
        }

        return $days;
    }

    /** @return list<string> */
    private function freeSlots(CarbonImmutable $day, ?User $manager, bool $withCalendar): array
    {
        if (! $this->isBookableDay($day)) {
            return [];
        }
        $earliest = CarbonImmutable::now()->addHours(config('effepi.videocall.min_notice_hours'));

        $taken = RegistrationRequest::query()
            ->where('status', '!=', RegistrationRequest::REJECTED)
            ->whereNull('meeting_cancelled_at') // call tolta dal calendario Google: l'orario è libero
            ->when($manager, fn ($q) => $q->where('meeting_manager_id', $manager->id))
            ->whereDate('meeting_at', $day->toDateString())
            ->get()
            ->map(fn (RegistrationRequest $r) => $r->meeting_at->format('H:i'))
            ->all();
        // Anche le call di allineamento degli utenti già registrati occupano lo slot.
        $taken = array_merge($taken, Appointment::query()
            ->where('status', Appointment::CONFIRMED)
            ->when($manager, fn ($q) => $q->where('manager_id', $manager->id))
            ->whereDate('meeting_at', $day->toDateString())
            ->get()
            ->map(fn (Appointment $a) => $a->meeting_at->format('H:i'))
            ->all());
        if ($manager && $withCalendar) {
            $taken = array_merge($taken, $this->calendar->busySlots($manager, $day));
        }

        return array_values(array_filter(
            $this->daySlots(),
            fn (string $slot) => ! in_array($slot, $taken, true)
                && $day->setTimeFromTimeString($slot)->greaterThan($earliest),
        ));
    }
}
