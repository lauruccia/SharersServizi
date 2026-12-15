<?php

namespace App\Services;

use App\Models\MasterInvoiceRow;
use Illuminate\Support\Carbon;

/** Fatturato del Master: compensi che Optima riconosce a Effepi, dagli inviti a fatturare importati. Importi in centesimi. */
class MasterRevenue
{
    /** Totale per mese (chiave "Y-m") dell'anno dato. */
    public function byMonth(int $year): array
    {
        $out = [];
        MasterInvoiceRow::query()
            ->whereBetween('month', ["$year-01-01", "$year-12-31"])
            ->selectRaw('month, sum(amount_cents) as total')->groupBy('month')->orderBy('month')->get()
            ->each(function ($r) use (&$out) {
                $out[Carbon::parse($r->month)->format('Y-m')] = (int) $r->total;
            });

        return $out;
    }

    /**
     * Fatturato dal 1° gennaio all'ultima fattura caricata.
     *
     * @return array{total: int, last_month: ?Carbon, months: array<string,int>, previous_year_same_period: int}
     */
    public function yearToDate(?Carbon $today = null): array
    {
        $year = ($today ?? now())->year;
        $months = $this->byMonth($year);
        $last = $months ? Carbon::createFromFormat('Y-m-d', array_key_last($months).'-01')->startOfMonth() : null;
        $previous = $this->byMonth($year - 1);
        $samePeriod = $last ? array_sum(array_filter($previous, fn ($v, $k) => (int) substr($k, 5, 2) <= $last->month, ARRAY_FILTER_USE_BOTH)) : 0;

        return ['total' => array_sum($months), 'last_month' => $last, 'months' => $months, 'previous_year_same_period' => $samePeriod];
    }

    /**
     * Totali per linea (sim, luce, gas, fibra, altro) di un intervallo di mesi.
     *
     * @return array<string, array{pieces: int, amount: int}>
     */
    public function byService(Carbon $from, Carbon $to): array
    {
        $out = [];
        MasterInvoiceRow::query()->whereBetween('month', [$from->copy()->startOfMonth()->toDateString(), $to->toDateString()])
            ->selectRaw('service_type, sum(case when service_type = ? then sims else 1 end) as pieces, sum(amount_cents) as amount', ['sim'])
            ->groupBy('service_type')->get()
            ->each(function ($r) use (&$out) {
                $out[$r->service_type] = ['pieces' => (int) $r->pieces, 'amount' => (int) $r->amount];
            });

        return $out;
    }

    /**
     * Valore medio a pezzo per linea (sim, luce_gas, fibra) dagli ultimi inviti caricati (fino a 3 mesi).
     *
     * @return array<string, ?int> centesimi a pezzo, null se non ci sono dati
     */
    public function averageRates(int $months = 3): array
    {
        $last = MasterInvoiceRow::query()->max('month');
        $rates = ['sim' => null, 'luce_gas' => null, 'fibra' => null];
        if (! $last) {
            return $rates;
        }
        $to = Carbon::parse($last)->endOfMonth();
        $by = $this->byService($to->copy()->startOfMonth()->subMonths($months - 1), $to);
        $lines = ['sim' => ['sim'], 'luce_gas' => ['luce', 'gas'], 'fibra' => ['fibra']];
        foreach ($lines as $key => $types) {
            $pieces = array_sum(array_map(fn ($t) => max(0, $by[$t]['pieces'] ?? 0), $types));
            $amount = array_sum(array_map(fn ($t) => $by[$t]['amount'] ?? 0, $types));
            $rates[$key] = $pieces > 0 ? (int) round($amount / $pieces) : null;
        }

        return $rates;
    }

    /**
     * Stima del mese in corso dall'avanzamento del ReportDealer: pezzi proiettati a fine mese × valore medio a pezzo.
     * "Perso" = pezzi che mancano al target del Master × valore medio a pezzo (stima, in attesa delle regole di Optima).
     *
     * @param  array<string,int>  $done  pezzi attivi del mese finora (sim, sim_mnp, luce_gas, fibra)
     * @param  array<string,?int>  $target  target del Master (stesse chiavi)
     * @return array{projected: array<string,int>, forecast: ?int, lost: ?int, rates: array<string,?int>, elapsed: float}
     */
    public function forecast(array $done, array $target, ?Carbon $today = null): array
    {
        $today ??= now();
        $elapsed = min(1.0, $today->day / $today->daysInMonth);
        $rates = $this->averageRates();
        $projected = [];
        foreach ($done as $k => $v) {
            $projected[$k] = (int) round($v / max($elapsed, 0.01));
        }
        $forecast = null;
        $lost = null;
        foreach (['sim', 'luce_gas', 'fibra'] as $k) {
            if ($rates[$k] === null) {
                continue;
            }
            $forecast = ($forecast ?? 0) + $projected[$k] * $rates[$k];
            if (($target[$k] ?? null) !== null) {
                $lost = ($lost ?? 0) + max(0, $target[$k] - $projected[$k]) * $rates[$k];
            }
        }

        return ['projected' => $projected, 'forecast' => $forecast, 'lost' => $lost, 'rates' => $rates, 'elapsed' => $elapsed];
    }
}
