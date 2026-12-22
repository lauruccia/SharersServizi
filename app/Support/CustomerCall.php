<?php

namespace App\Support;

use Illuminate\Support\Carbon;

/**
 * Chiamata QCC al cliente finale (regole del modulo del cliente, dicembre 2026): solo giorni lavorativi, fasce 9:15–12:45
 * e 15:00–17:45 ogni 15 minuti, non prima di 48 ore lavorative dal caricamento.
 */
class CustomerCall
{
    /** @return list<string> orari "HH:MM" */
    public static function slots(): array
    {
        $out = [];
        foreach ([[555, 765], [900, 1065]] as [$from, $to]) {
            for ($m = $from; $m <= $to; $m += 15) {
                $out[] = sprintf('%02d:%02d', intdiv($m, 60), $m % 60);
            }
        }

        return $out;
    }

    public static function isWorkingDay(Carbon $day): bool
    {
        if ($day->isWeekend() || in_array($day->format('m-d'), ['01-01', '01-06', '04-25', '05-01', '06-02', '08-15', '11-01', '12-08', '12-25', '12-26'], true)) {
            return false;
        }

        return $day->format('m-d') !== self::easter($day->year)->addDay()->format('m-d'); // Pasquetta
    }

    /** Prima data e ora disponibili per un caricamento fatto adesso. */
    public static function earliest(?Carbon $now = null): Carbon
    {
        $d = ($now ?? now())->copy()->second(0)->microsecond(0);
        $slot = collect(self::slots())->first(fn (string $s) => $s >= $d->format('H:i'));
        if (! self::isWorkingDay($d) || $slot === null) {
            $d = self::nextWorkingDay($d);
            $slot = self::slots()[0];
        }
        $d = self::nextWorkingDay(self::nextWorkingDay($d));

        return $d->setTimeFromTimeString($slot);
    }

    /** @return list<Carbon> i prossimi giorni che il cliente può scegliere */
    public static function days(Carbon $earliest, int $count = 15): array
    {
        $days = [];
        for ($d = $earliest->copy()->startOfDay(); count($days) < $count; $d->addDay()) {
            if (self::isWorkingDay($d)) {
                $days[] = $d->copy();
            }
        }

        return $days;
    }

    /** Il giorno e l'ora scelti sono validi? (mezz'ora di tolleranza per chi ha tenuto aperto il modulo) */
    public static function isAvailable(Carbon $at, ?Carbon $now = null): bool
    {
        $now ??= now();

        return self::isWorkingDay($at) && in_array($at->format('H:i'), self::slots(), true)
            && $at->gte(self::earliest($now->copy()->subMinutes(30))) && $at->lte($now->copy()->addDays(60));
    }

    private static function nextWorkingDay(Carbon $day): Carbon
    {
        $d = $day->copy();
        do {
            $d->addDay();
        } while (! self::isWorkingDay($d));

        return $d;
    }

    /** Domenica di Pasqua (algoritmo di Gauss/Meeus: l'estensione calendar di PHP può mancare sull'hosting). */
    private static function easter(int $y): Carbon
    {
        $a = $y % 19;
        $b = intdiv($y, 100);
        $c = $y % 100;
        $h = (19 * $a + $b - intdiv($b, 4) - intdiv($b - intdiv($b + 8, 25) + 1, 3) + 15) % 30;
        $l = (32 + 2 * ($b % 4) + 2 * intdiv($c, 4) - $h - $c % 4) % 7;
        $m = intdiv($a + 11 * $h + 22 * $l, 451);
        $n = $h + $l - 7 * $m + 114;

        return Carbon::create($y, intdiv($n, 31), $n % 31 + 1)->startOfDay();
    }
}
