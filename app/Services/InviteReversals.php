<?php

namespace App\Services;

use App\Models\BillingInviteSend;
use App\Models\Dealer;
use App\Models\ProductionRow;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Conseguenze degli storni sui compensi (deciso da Laura il 22/12/2026): contano gli storni dell'invito a fatturare Optima → Effepi.
 *
 * Quando Optima storna un contratto, nel mese dell'invito si toglie quello che quel contratto aveva fatto guadagnare nel suo mese di
 * stipula: al dealer il compenso del contratto, ad agente e capoarea la provvigione a pezzo, al Master la tariffa del suo piano.
 * Non si toglie l'importo dell'invito (è la quota di Effepi, non quella del dealer) e non si toccano fisso, bonus, premi e scaglioni.
 *
 * Il contratto resta contato nel mese di stipula: se il ReportDealer lo ha poi annullato ma era già in un invito inviato al dealer,
 * continua a valere in quel mese (keepBilled) e si toglie una volta sola, nel mese dello storno. Se era stato annullato prima di
 * essere fatturato non è mai stato pagato, quindi non c'è niente da togliere.
 */
class InviteReversals
{
    public const APPLIED = 'applied';     // compenso tolto

    public const UNPAID = 'unpaid';       // contratto mai pagato: niente da togliere

    public const UNKNOWN = 'unknown';     // contratto non presente tra quelli importati dal ReportDealer

    public function __construct(private readonly EarningsCalculator $calculator, private readonly PlanResolver $plans = new PlanResolver) {}

    /**
     * Storni degli inviti il cui mese inizia nell'intervallo, solo per i contratti dei dealer dati (sottoquery di id) o per tutti.
     *
     * @return Collection<int, array{id: int, contract: string, row: ProductionRow, dealer_id: int, signed_month: Carbon, month: Carbon, reason: string, share: float, metrics: array<string,int>, cents: int, state: string}> per id della riga dell'invito
     */
    public function between(Carbon $from, Carbon $to, mixed $dealerIds = null): Collection
    {
        $wanted = self::query()->whereBetween('i.month', [$from->toDateString(), $to->toDateString()])->pluck('r.contract_id')->unique();
        if ($wanted->isEmpty()) {
            return collect();
        }
        $rows = ProductionRow::query()->whereIn('contract_id', $wanted)
            ->when($dealerIds !== null, fn ($q) => $q->whereIn('dealer_id', $dealerIds))->get()->keyBy('contract_id');
        if ($rows->isEmpty()) {
            return collect();
        }
        self::keepBilled($rows);

        $out = collect();
        $taken = []; // quota del contratto già stornata da inviti precedenti: lo stesso contratto non si toglie due volte
        $byRow = [];
        foreach (self::query()->whereIn('r.contract_id', $rows->keys())->orderBy('i.month')->orderBy('r.id')
            ->get(['r.id', 'r.contract_id', 'r.sims', 'r.note', 'i.month']) as $r) {
            /** @var ProductionRow $row */
            $row = $rows[$r->contract_id];
            $sold = (int) $row->sims_sold;
            $share = $row->service_type === 'sim' && $r->sims > 0 && $sold > 0 ? min(1.0, $r->sims / $sold) : 1.0;
            $share = min($share, 1.0 - ($taken[$r->contract_id] ?? 0.0));
            $taken[$r->contract_id] = ($taken[$r->contract_id] ?? 0.0) + $share;
            $month = Carbon::parse($r->month)->startOfMonth();
            if ($month->lt($from) || $month->gt($to)) {
                continue;
            }
            $key = $row->dealer_id.'|'.$row->signed_month->format('Y-m');
            $byRow[$key] ??= $this->monthByRow($row);
            $cents = -(int) round(($byRow[$key][$row->id] ?? 0) * $share);
            $counted = $row->effectiveOutcome() === ProductionRow::OUTCOME_ACTIVE && $share > 0;
            $metrics = $this->calculator->month(collect([$row]), null)['metrics'];
            $out[$r->id] = [
                'id' => (int) $r->id, 'contract' => (string) $r->contract_id, 'row' => $row, 'dealer_id' => (int) $row->dealer_id,
                'signed_month' => $row->signed_month->copy()->startOfMonth(), 'month' => $month,
                'reason' => trim((string) $r->note), 'share' => $share, 'cents' => $cents,
                'metrics' => $counted ? array_map(fn ($v) => (int) round($v * $share), $metrics) : array_fill_keys(EarningsCalculator::METRICS, 0),
                'state' => $counted || $cents !== 0 ? self::APPLIED : self::UNPAID,
            ];
        }

        return $out;
    }

    /**
     * Mesi, prima di quello dato, degli inviti Optima con storni di contratti dei dealer dati.
     *
     * @return array<int, string> in ordine, "2026-10"
     */
    public function monthsBefore(Carbon $month, mixed $dealerIds): array
    {
        return self::query()->where('i.month', '<', $month->toDateString())
            ->whereIn('r.contract_id', ProductionRow::query()->whereIn('dealer_id', $dealerIds)->whereNotNull('contract_id')->select('contract_id'))
            ->distinct()->orderBy('i.month')->pluck('i.month')->map(fn ($m) => substr((string) $m, 0, 7))->unique()->values()->all();
    }

    /**
     * Contratti annullati dal ReportDealer dopo essere stati fatturati (sono in un invito inviato al dealer) e poi stornati da Optima:
     * restano contati nel mese di stipula, perché il compenso si toglie nel mese dello storno.
     *
     * @param  iterable<ProductionRow>  $rows
     */
    public static function keepBilled(iterable $rows): void
    {
        $excluded = collect($rows)->filter(fn (ProductionRow $r) => $r->contract_id && $r->effectiveOutcome() === ProductionRow::OUTCOME_EXCLUDED && $r->force_count === null);
        if ($excluded->isEmpty()) {
            return;
        }
        $reversed = self::query()->pluck('r.contract_id')->flip();
        $excluded = $excluded->filter(fn (ProductionRow $r) => $reversed->has($r->contract_id));
        if ($excluded->isEmpty()) {
            return;
        }
        $billed = [];
        BillingInviteSend::query()->whereIn('dealer_id', $excluded->pluck('dealer_id')->unique())
            ->where('month', '>=', $excluded->min(fn ($r) => $r->signed_month->toDateString()))->get()
            ->each(function (BillingInviteSend $s) use (&$billed) {
                foreach ($s->payload['contracts']['rows'] ?? [] as $c) {
                    if (($c['cents'] ?? 0) > 0) {
                        $billed[$s->dealer_id.'|'.$s->month->format('Y-m').'|'.$c['contract']] = true;
                    }
                }
            });
        foreach ($excluded as $r) {
            $r->billedThenReversed = isset($billed[$r->dealer_id.'|'.$r->signed_month->format('Y-m').'|'.$r->contract_id]);
        }
    }

    /** Compenso di ogni contratto del dealer nel mese di stipula, con gli scaglioni di quel mese. */
    private function monthByRow(ProductionRow $row): array
    {
        $rows = ProductionRow::query()->where('dealer_id', $row->dealer_id)
            ->whereBetween('signed_at', [$row->signed_month->copy()->startOfMonth()->toDateString(), $row->signed_month->copy()->endOfMonth()->toDateString()])->get();
        self::keepBilled($rows);
        $plans = PlanResolver::flat($this->plans->forDealer(Dealer::query()->find($row->dealer_id), $row->signed_month));

        return $this->calculator->month($rows, $plans)['by_row'];
    }

    private static function query()
    {
        return DB::table('master_invoice_rows as r')->join('master_invoice_imports as i', 'i.id', '=', 'r.master_invoice_import_id')
            ->where('r.amount_cents', '<', 0)->whereNotNull('r.contract_id');
    }
}
