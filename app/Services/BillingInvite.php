<?php

namespace App\Services;

use App\Models\Agent;
use App\Models\AreaHead;
use App\Models\CommissionAdjustment;
use App\Models\Dealer;
use App\Models\PayPlanItem;
use App\Models\ProductionRow;
use App\Models\User;
use Illuminate\Support\Carbon;

/**
 * Inviti a fatturare generati dal portale (richiesta del cliente, Panoramica.docx 11/12/2026; modello: invito Optima ai dealer):
 * righe dei compensi del mese, poi imponibile, IVA, ritenuta e netto secondo il regime di chi fattura. Importi in centesimi.
 */
class BillingInvite
{
    public function __construct(private readonly AgentEarnings $earnings, private readonly AreaHeadEarnings $headEarnings, private readonly ProductionReport $report, private readonly OperatorCompensation $operators, private readonly InviteReversals $reversals) {}

    /** Resoconti di produzione già calcolati, per utente e mese: la pagina degli inviti chiede lo stesso mese per ogni dealer. */
    private array $reports = [];

    /**
     * @return array{lines: array<int, array{label: string, detail: ?string, cents: int}>, regime: ?string, billing: array}
     */
    public function forAgent(Agent $agent, Carbon $month): array
    {
        return $this->finish(fn (Carbon $m) => $this->networkLines($this->earnings->month($agent, $m)), $month, $agent->billing_regime,
            $agent->user ? Dealer::query()->visibleTo($agent->user)->select('id') : []);
    }

    /** Compensi del capoarea nel mese (piano compensi capoarea) con il suo regime fiscale. */
    public function forAreaHead(AreaHead $head, Carbon $month): array
    {
        return $this->finish(fn (Carbon $m) => $this->networkLines($this->headEarnings->month($head, $m)), $month, $head->billing_regime,
            $head->user ? Dealer::query()->visibleTo($head->user)->select('id') : []);
    }

    /** Righe dell'invito dal resoconto del mese di un agente o di un capoarea (NetworkEarnings::month). */
    private function networkLines(array $res): array
    {
        $labels = PayPlanItem::AGENT_METRICS;
        $lines = [['label' => 'Fisso mensile', 'detail' => ($res['fixed_tier'] ?? null) ? (($p = $res['fixed_tier']['percent']) === null ? 'target di luce e gas non assegnato' : 'luce e gas al '.number_format($p, 0, ',', '.').'% del target') : null, 'cents' => $res['fixed']]];
        foreach ($res['commissions'] as $product => $cents) {
            $unit = $res['bands'][$product][$product] ?? 0;
            $lines[] = ['label' => 'Provvigioni '.($labels[$product] ?? $product), 'detail' => $res['done'][$product].' pz × '.number_format($unit, 2, ',', '.').' €', 'cents' => $cents];
        }
        foreach ($res['extra_plans'] ?? [] as $x) {
            $lines[] = ['label' => $x['name'], 'detail' => 'piano aggiuntivo', 'cents' => $x['cents']];
        }
        $lines[] = ['label' => 'Bonus target del mese', 'detail' => $res['bonus'] ? null : 'non raggiunto', 'cents' => $res['bonus']];
        if ($res['quarterly']) {
            $lines[] = ['label' => 'Premio produzione trimestrale', 'detail' => null, 'cents' => $res['quarterly']];
        }
        if ($res['other_operators'] ?? 0) {
            $lines[] = ['label' => 'Margine SIM altri operatori', 'detail' => 'ordini del mese', 'cents' => $res['other_operators']];
        }
        if ($res['sharers'] ?? 0) {
            $lines[] = ['label' => 'Acquisti Sharers dei dealer', 'detail' => SharersReport::rateLabel().' dell\'imponibile', 'cents' => $res['sharers']];
        }

        if ($res['reversal'] ?? 0) {
            $lines[] = self::reversalLine($res['reversal_count'], $res['reversal']);
        }

        return $lines;
    }

    /**
     * Compensi del dealer nel mese dal piano compensi dealer Optima (stessi numeri della pagina Produzione),
     * con il dettaglio contratto per contratto come nell'invito Optima (modello del 30/11/2026).
     */
    public function forDealer(Dealer $dealer, Carbon $month, User $viewer): array
    {
        $from = $month->copy()->startOfMonth();

        return $this->finish(fn (Carbon $m) => $this->dealerLines($dealer, $m, $viewer), $from, $dealer->billing_regime, [$dealer->id])
            + ['contracts' => $this->contracts($dealer, $from, $this->production($dealer, $from, $viewer))];
    }

    /** Conteggi e compensi Optima del dealer nel mese (riga di ProductionReport), null se non ha movimenti. */
    private function production(Dealer $dealer, Carbon $from, User $viewer): ?array
    {
        $range = new DateRange('month', $from->copy(), $from->copy()->endOfMonth()->startOfDay(), ['month' => $from->format('Y-m')]);
        $this->reports[$viewer->id.'|'.$from->format('Y-m')] ??= $this->report->build($viewer, $range)->keyBy(fn ($l) => $l['dealer']->id);

        return $this->reports[$viewer->id.'|'.$from->format('Y-m')]->get($dealer->id);
    }

    /** Voci dell'invito del dealer nel mese. */
    private function dealerLines(Dealer $dealer, Carbon $from, User $viewer): array
    {
        $line = $this->production($dealer, $from, $viewer);
        $m = $line['metrics'] ?? [];
        $e = $line['earnings'] ?? array_fill_keys(EarningsCalculator::EARNINGS, 0);
        $lines = [
            ['label' => 'Optima · SIM', 'detail' => ($m['sim'] ?? 0).' SIM, di cui '.($m['sim_mnp'] ?? 0).' in portabilità', 'cents' => $e['sim']],
            ['label' => 'Optima · Fibra', 'detail' => ($m['fibra'] ?? 0).' contratti', 'cents' => $e['fibra']],
            ['label' => 'Optima · Energia (luce e gas)', 'detail' => (($m['luce'] ?? 0) + ($m['gas'] ?? 0)).' contratti', 'cents' => $e['energy']],
        ];
        if ($e['other'] ?? 0) {
            $lines[] = ['label' => 'Optima · Altre voci del piano', 'detail' => null, 'cents' => $e['other']];
        }
        if ($e['adjust']) {
            $lines[] = ['label' => 'Rettifiche', 'detail' => null, 'cents' => $e['adjust']];
        }
        if ($e['reversal'] ?? 0) {
            $lines[] = self::reversalLine($line['reversals']->count(), $e['reversal']);
        }
        // Altri operatori: piano compensi per operatore e contratti importati dai loro file.
        foreach ($this->operators->month($from, [$dealer->id]) as $l) {
            if (! $l['operator']->active) {
                continue;
            }
            $lines[] = ['label' => $l['operator']->name.' · '.$l['product'],
                'detail' => $l['qty'].' × '.number_format($l['unit'], 2, ',', '.').' €', 'cents' => $l['cents']];
        }

        return $lines;
    }

    /**
     * Dettaglio per contratto (Id Ctr, data stipula, cliente, tipo, importo) più le rettifiche del mese;
     * "bonus" è la parte dei compensi Optima che non dipende da un singolo contratto (bonus di scaglione).
     *
     * @return array{rows: array<int, array{contract: string, date: string, customer: ?string, segment: string, type: string, cents: int, note: ?string}>, bonus: int}
     */
    private function contracts(Dealer $dealer, Carbon $from, ?array $line): array
    {
        $byRow = $line['months'][$from->format('Y-m')]['by_row'] ?? [];
        $rows = [];
        $paid = 0;
        $production = ProductionRow::query()->whereIn('id', array_keys($byRow))->orderBy('service_type')->orderBy('signed_at')->get();
        foreach ($production as $r) {
            $paid += $byRow[$r->id];
            $rows[] = ['contract' => (string) $r->contract_id, 'date' => $r->signed_at->format('d/m/Y'), 'customer' => $r->customer_name,
                'segment' => $r->is_consumer ? 'Consumer' : 'Business', 'type' => (string) $r->service_raw, 'cents' => $byRow[$r->id], 'note' => null];
        }
        foreach (CommissionAdjustment::query()->where('dealer_id', $dealer->id)->whereDate('month', $from->toDateString())->get() as $adj) {
            $rows[] = ['contract' => '—', 'date' => $from->format('m/Y'), 'customer' => null, 'segment' => '', 'type' => 'Rettifica',
                'cents' => $adj->amount_cents, 'note' => $adj->note];
        }
        foreach ($line['reversals'] ?? [] as $rev) {
            $r = $rev['row'];
            $rows[] = ['contract' => $rev['contract'], 'date' => $r->signed_at->format('d/m/Y'), 'customer' => $r->customer_name,
                'segment' => $r->is_consumer ? 'Consumer' : 'Business', 'type' => (string) $r->service_raw, 'cents' => $rev['cents'],
                'note' => 'Storno'.($rev['reason'] !== '' ? ': '.$rev['reason'] : '')];
        }
        $optima = ($line['earnings']['total'] ?? 0) - ($line['earnings']['adjust'] ?? 0) - ($line['earnings']['reversal'] ?? 0);

        return ['rows' => $rows, 'bonus' => $optima - $paid];
    }

    /** Tutti i dati del documento per un dealer, un agente o un capoarea. */
    public function document(Dealer|Agent|AreaHead $party, Carbon $month, User $viewer): array
    {
        if ($party instanceof Dealer) {
            return $this->dealerDocument($party, $month, $viewer);
        }
        $agent = $party instanceof Agent;

        return ($agent ? $this->forAgent($party, $month) : $this->forAreaHead($party, $month)) + [
            'month' => $month->copy()->startOfMonth(),
            'kind' => $agent ? 'agente' : 'capoarea',
            'recipient' => ['name' => $party->user->name, 'rows' => array_values(array_filter([$party->user->email, $party->phone, $party->region]))],
            'regimes' => BillingCalculator::REGIMES,
            'reference' => ($agent ? 'AG' : 'CA').$party->id.'-'.$month->format('Ym'),
        ];
    }

    private static function reversalLine(int $count, int $cents): array
    {
        return ['label' => 'Storni', 'detail' => $count.($count === 1 ? ' contratto stornato' : ' contratti stornati').' da Optima', 'cents' => $cents, 'reversal' => true];
    }

    /**
     * Tutti i dati del documento per un dealer: quelli della pagina, dell'export e della copia inviata al dealer.
     */
    public function dealerDocument(Dealer $dealer, Carbon $month, User $viewer): array
    {
        return $this->forDealer($dealer, $month, $viewer) + [
            'month' => $month->copy()->startOfMonth(),
            'kind' => 'dealer',
            'recipient' => ['name' => $dealer->business_name, 'rows' => array_values(array_filter([
                $dealer->legal_address ?: $dealer->operating_address,
                $dealer->vat_number ? 'P.IVA '.$dealer->vat_number : null,
                $dealer->sdi_code ? 'Codice SDI '.$dealer->sdi_code : null,
                $dealer->pec ? 'PEC '.$dealer->pec : null,
            ]))],
            'regimes' => BillingCalculator::REGIMES,
            'reference' => 'DL'.$dealer->id.'-'.$month->format('Ym'),
        ];
    }

    /**
     * Aggiunge il riporto degli storni e calcola imponibile, IVA e netto. Se gli storni superano i compensi del mese l'invito resta a zero
     * e la differenza passa al mese dopo (deciso da Laura il 23/12/2026), finché non è recuperata.
     *
     * @param  callable(Carbon): array  $linesOf  voci del mese dato, senza riporti
     * @param  mixed  $dealerIds  dealer i cui storni pesano su chi fattura
     */
    private function finish(callable $linesOf, Carbon $month, ?string $regime, mixed $dealerIds): array
    {
        $month = $month->copy()->startOfMonth();
        $lines = $linesOf($month->copy());
        $carried = $this->carried($linesOf, $month, $dealerIds);
        $deferred = self::excess($lines, $carried);
        if ($carried) {
            $lines[] = ['label' => 'Storni riportati', 'detail' => 'non recuperati nei mesi precedenti', 'cents' => $carried];
        }
        if ($deferred) {
            $lines[] = ['label' => 'Storni rinviati', 'detail' => 'superano i compensi: si tolgono dal mese dopo', 'cents' => -$deferred];
        }
        $taxable = array_sum(array_column($lines, 'cents'));

        return ['lines' => $lines, 'regime' => $regime, 'deferred' => $deferred, 'billing' => BillingCalculator::invoice($taxable, $regime),
            'notes' => BillingCalculator::invoiceNotes($regime, $taxable)];
    }

    /** Storni dei mesi precedenti ancora da recuperare all'inizio del mese (zero o negativo). */
    private function carried(callable $linesOf, Carbon $month, mixed $dealerIds): int
    {
        $months = $this->reversals->monthsBefore($month, $dealerIds);
        $carried = 0;
        for ($m = $months ? Carbon::parse($months[0].'-01') : $month->copy(); $m->lt($month); $m->addMonth()) {
            // Senza storni nuovi né riporti il mese non lascia niente: non serve calcolarlo.
            if ($carried || in_array($m->format('Y-m'), $months, true)) {
                $carried = self::excess($linesOf($m->copy()), $carried);
            }
        }

        return $carried;
    }

    /** Parte degli storni (del mese e riportati) che i compensi del mese non coprono. Una rettifica negativa da sola non si riporta. */
    private static function excess(array $lines, int $carried): int
    {
        $total = array_sum(array_column($lines, 'cents')) + $carried;
        $reversals = array_sum(array_column(array_filter($lines, fn ($l) => $l['reversal'] ?? false), 'cents')) + $carried;

        return min(0, max($total, $reversals));
    }

    /**
     * Righe dell'invito per Excel e CSV: intestazioni, voci (importi in euro come numeri) e totali.
     *
     * @return array<int, array<int, string|float|null>>
     */
    public static function table(array $data): array
    {
        $eur = fn (int $c) => round($c / 100, 2);
        $b = $data['billing'];
        $company = config('effepi.company');
        $rows = [
            ['Invito a fatturare', 'Compensi di '.$data['month']->translatedFormat('F Y'), null],
            ['Riferimento', $data['reference'], null],
            ['Da fatturare a', trim($company['name'].' '.($company['vat'] ? 'P.IVA '.$company['vat'] : '')), null],
            [ucfirst($data['kind']), $data['recipient']['name'], null],
            ['Regime', BillingCalculator::REGIMES[$data['regime']] ?? 'da indicare (calcolato come ordinario)', null],
            [null, null, null],
            ['Voce', 'Dettaglio', 'Importo (€)'],
        ];
        foreach ($data['lines'] as $l) {
            $rows[] = [$l['label'], $l['detail'], $eur($l['cents'])];
        }
        $rows[] = [null, null, null];
        $rows[] = ['Imponibile', null, $eur($b['taxable'])];
        $rows[] = ['IVA '.BillingCalculator::VAT_PERCENT.'%', $data['regime'] === 'forfettario' ? 'non dovuta' : null, $eur($b['vat'])];
        $rows[] = ['Totale documento', null, $eur($b['document_total'])];
        if ($b['withholding']) {
            $rows[] = [BillingCalculator::withholdingLabel($data['regime']), null, -$eur($b['withholding'])];
        }
        $rows[] = ['Netto da pagare', null, $eur($b['net'])];
        if (! empty($data['contracts']['rows'])) {
            $rows[] = [null, null, null];
            $rows[] = ['Dettaglio contratti', null, null];
            $rows[] = ['Id Ctr · data stipula', 'Cliente · tipo contratto', 'Importo (€)'];
            foreach ($data['contracts']['rows'] as $c) {
                $rows[] = [$c['contract'].' · '.$c['date'], trim(implode(' · ', array_filter([$c['customer'], $c['segment'], $c['type'], $c['note']]))), $eur($c['cents'])];
            }
            if ($data['contracts']['bonus']) {
                $rows[] = ['Bonus di scaglione', 'non legato a un singolo contratto', $eur($data['contracts']['bonus'])];
            }
        }

        return $rows;
    }
}
