<?php

namespace App\Services;

use App\Models\Agent;
use App\Models\Dealer;
use App\Models\PayPlanItem;
use App\Models\User;
use Illuminate\Support\Carbon;

/**
 * Inviti a fatturare generati dal portale (richiesta del cliente, Panoramica.docx 11/12/2026; modello: invito Optima ai dealer):
 * righe dei compensi del mese, poi imponibile, IVA, ritenuta e netto secondo il regime di chi fattura. Importi in centesimi.
 */
class BillingInvite
{
    public function __construct(private readonly AgentEarnings $earnings, private readonly ProductionReport $report, private readonly OperatorCompensation $operators) {}

    /**
     * @return array{lines: array<int, array{label: string, detail: ?string, cents: int}>, regime: ?string, billing: array}
     */
    public function forAgent(Agent $agent, Carbon $month): array
    {
        $res = $this->earnings->month($agent, $month->copy()->startOfMonth());
        $labels = PayPlanItem::AGENT_METRICS;
        $lines = [['label' => 'Fisso mensile', 'detail' => null, 'cents' => $res['fixed']]];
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

        return $this->finish($lines, $agent->billing_regime);
    }

    /** Compensi del dealer nel mese dal piano compensi dealer Optima (stessi numeri della pagina Produzione). */
    public function forDealer(Dealer $dealer, Carbon $month, User $viewer): array
    {
        $from = $month->copy()->startOfMonth();
        $range = new DateRange('month', $from, $from->copy()->endOfMonth()->startOfDay(), ['month' => $from->format('Y-m')]);
        $line = $this->report->build($viewer, $range)->firstWhere(fn ($l) => $l['dealer']->id === $dealer->id);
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
            $lines[] = ['label' => 'Rettifiche e storni', 'detail' => null, 'cents' => $e['adjust']];
        }
        // Altri operatori: piano compensi per operatore e contratti importati dai loro file.
        foreach ($this->operators->month($from, [$dealer->id]) as $l) {
            if (! $l['operator']->active) {
                continue;
            }
            $lines[] = ['label' => $l['operator']->name.' · '.$l['product'],
                'detail' => $l['qty'].' × '.number_format($l['unit'], 2, ',', '.').' €', 'cents' => $l['cents']];
        }

        return $this->finish($lines, $dealer->billing_regime);
    }

    private function finish(array $lines, ?string $regime): array
    {
        $taxable = array_sum(array_column($lines, 'cents'));

        return ['lines' => $lines, 'regime' => $regime, 'billing' => BillingCalculator::invoice($taxable, $regime)];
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
            [$data['kind'] === 'agente' ? 'Agente' : 'Dealer', $data['recipient']['name'], null],
            ['Regime', $data['regimes'][$data['regime']] ?? 'da indicare (calcolato come ordinario)', null],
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
            $rows[] = ["Ritenuta d'acconto 23% sul 20%", null, -$eur($b['withholding'])];
        }
        $rows[] = ['Netto da pagare', null, $eur($b['net'])];

        return $rows;
    }
}
