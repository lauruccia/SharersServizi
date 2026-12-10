<?php

namespace App\Services;

use App\Models\CommissionPlan;
use App\Models\Order;
use App\Models\ProductionImport;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Riepilogo per la home delle aree riservate (dealer, agente, capoarea): mese in corso e oggi.
 * Tutti i numeri passano da ProductionReport, quindi rispettano lo scope visibleTo dell'utente:
 * ognuno vede solo i dealer che stanno sotto di lui.
 */
class AreaSummary
{
    public function __construct(private readonly ProductionReport $report) {}

    /**
     * @return array{month: DateRange, lines: Collection, totals: array, today: Collection, todayTotals: array, updatedAt: ?Carbon}
     */
    public function for(User $user): array
    {
        $now = now();
        $month = new DateRange('month', $now->copy()->startOfMonth(), $now->copy()->endOfMonth()->startOfDay(), ['month' => $now->format('Y-m')]);
        $day = new DateRange('custom', $now->copy()->startOfDay(), $now->copy()->startOfDay(), ['from' => $now->toDateString(), 'to' => $now->toDateString()]);

        $lines = $this->report->build($user, $month)->keyBy(fn ($l) => $l['dealer']->id);
        $today = $this->report->build($user, $day)->keyBy(fn ($l) => $l['dealer']->id);

        return [
            'month' => $month,
            'lines' => $lines,
            'totals' => $this->report->totals($lines),
            'today' => $today,
            'todayTotals' => $this->report->totals($today),
            'updatedAt' => self::lastImportAt(),
            'unpaidOrders' => Order::query()->visibleTo($user)->where('payment_status', '!=', 'pagato')->count(),
        ];
    }

    /** Data dell'ultimo caricamento del ReportDealer (vale per tutti: è solo un orario). */
    public static function lastImportAt(): ?Carbon
    {
        $at = ProductionImport::query()->max('created_at');

        return $at ? Carbon::parse($at) : null;
    }

    /**
     * Prossimo scaglione SIM del dealer nel mese: quante SIM mancano e la nuova tariffa di attivazione (offerta 4,95).
     * Null se il dealer è già nell'ultimo scaglione o se il piano non ha scaglioni SIM.
     *
     * @return array{missing: int, from: float, to: float, range: string, current: int}|null
     */
    public static function nextSimTier(int $simThisMonth): ?array
    {
        $plan = CommissionPlan::query()->exists() ? CommissionPlan::forMonth(now()) : null;
        if (! $plan) {
            return null;
        }
        $rules = $plan->rules->where('product', 'sim_495')->sortBy('min_qty')->values();
        // Senza SIM nel mese il primo scaglione è scontato: si punta a quello dopo.
        $floor = max($simThisMonth, (int) ($rules->first()?->min_qty ?? 0));
        $next = $rules->first(fn ($r) => $r->min_qty > $floor);
        if (! $next) {
            return null;
        }
        $current = $simThisMonth > 0 ? $plan->rule('sim_495', $simThisMonth) : null;

        return [
            'missing' => $next->min_qty - $simThisMonth,
            'from' => (float) ($current?->base_amount ?? 0),
            'to' => (float) $next->base_amount,
            'range' => $next->rangeLabel(),
            'current' => $simThisMonth,
        ];
    }
}
