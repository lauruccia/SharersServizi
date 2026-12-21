<?php

namespace App\Services;

use App\Models\Dealer;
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
            'unpaidOrders' => Order::query()->visibleTo($user)->where('payment_status', '!=', 'pagato')->notCancelled()->count(),
        ];
    }

    /** Data dell'ultimo caricamento del ReportDealer (vale per tutti: è solo un orario). */
    public static function lastImportAt(): ?Carbon
    {
        $at = ProductionImport::query()->max('created_at');

        return $at ? Carbon::parse($at) : null;
    }

    /**
     * Prossimo scaglione SIM del dealer nel mese: quante SIM mancano e la nuova tariffa della prima voce SIM del suo piano.
     * Null se il dealer è già nell'ultimo scaglione o se il piano non ha voci SIM a scaglioni.
     *
     * @return array{missing: int, from: float, to: float, range: string, current: int}|null
     */
    public static function nextSimTier(int $simThisMonth, ?Dealer $dealer = null): ?array
    {
        $plan = (new PlanResolver)->forDealer($dealer, now())['main'];
        $item = $plan?->items->first(fn ($i) => in_array('sim', (array) $i->services, true) && $i->tier_basis === 'qty' && $i->tiers->isNotEmpty());
        if (! $item) {
            return null;
        }
        $tiers = $item->tiers->sortBy('min_qty')->values();
        // Senza SIM nel mese il primo scaglione è scontato: si punta a quello dopo.
        $floor = max($simThisMonth, (int) ($tiers->first()?->min_qty ?? 0));
        $next = $tiers->first(fn ($t) => $t->min_qty > $floor);
        if (! $next) {
            return null;
        }
        $current = $simThisMonth > 0 ? $item->tierFor($simThisMonth) : null;

        return [
            'missing' => (int) $next->min_qty - $simThisMonth,
            'from' => (float) ($current?->amount ?? 0),
            'to' => (float) $next->amount,
            'range' => $next->rangeLabel(),
            'current' => $simThisMonth,
        ];
    }
}
