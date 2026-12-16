<?php

namespace App\Services;

use App\Models\OptimaDealerInvite;
use App\Models\ProductionRow;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Confronto tra l'invito Optima a un dealer e i compensi che il portale calcola dal ReportDealer con il piano compensi:
 * totale contro totale, contratti pagati da Optima ma non nel ReportDealer, contratti attivi nel mese ma non pagati.
 */
class OptimaInviteComparison
{
    public function __construct(private readonly ProductionReport $report) {}

    /** @return Collection<int, array{invite: OptimaDealerInvite, portal: ?int, diff: ?int}> */
    public function month(User $user, Carbon $month): Collection
    {
        $from = $month->copy()->startOfMonth();
        $range = new DateRange('month', $from, $from->copy()->endOfMonth()->startOfDay(), ['month' => $from->format('Y-m')]);
        $lines = $this->report->build($user, $range)->keyBy(fn ($l) => $l['dealer']->id);

        return OptimaDealerInvite::query()->with('dealer')->where('month', $from->toDateString())->orderBy('dealer_name')->get()
            ->map(function (OptimaDealerInvite $inv) use ($lines) {
                $portal = $inv->dealer_id ? (int) ($lines->get($inv->dealer_id)['earnings']['total'] ?? 0) : null;

                return ['invite' => $inv, 'portal' => $portal, 'diff' => $portal === null ? null : $inv->total_cents - $portal];
            });
    }

    /** @return array{not_in_report: Collection, not_in_invite: Collection} */
    public function contracts(OptimaDealerInvite $invite): array
    {
        $ids = $invite->rows->pluck('contract_id')->filter()->all();
        $known = ProductionRow::query()->whereIn('contract_id', $ids)->pluck('contract_id')->all();
        $active = $invite->dealer_id
            ? ProductionRow::query()->where('dealer_id', $invite->dealer_id)
                ->whereBetween('signed_at', [$invite->month->toDateString(), $invite->month->copy()->endOfMonth()->toDateString()])
                ->orderBy('signed_at')->get()
                ->filter(fn (ProductionRow $r) => $r->effectiveOutcome() === ProductionRow::OUTCOME_ACTIVE && $r->service_type !== 'voip')
            : collect();

        return [
            // Gli storni (importo negativo) non sono contratti del ReportDealer.
            'not_in_report' => $invite->rows->filter(fn ($r) => $r->amount_cents > 0 && ! in_array($r->contract_id, $known, true))->values(),
            'not_in_invite' => $active->reject(fn (ProductionRow $r) => in_array($r->contract_id, $ids, true))->values(),
        ];
    }
}
