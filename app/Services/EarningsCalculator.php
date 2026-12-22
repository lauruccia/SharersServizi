<?php

namespace App\Services;

use App\Models\PayPlan;
use App\Models\ProductionRow;
use Illuminate\Support\Collection;

/**
 * Conteggi e compensi di UN dealer in UN mese (docs/03, "Calcolo dei guadagni").
 * I compensi li calcola PlanEngine con il piano (o i piani) del dealer: voci, scaglioni e regole di conteggio del piano.
 * Importi in centesimi (interi).
 */
class EarningsCalculator
{
    public const METRICS = [
        'sim', 'sim_mnp', 'luce', 'gas', 'fibra', 'fibra_mnp', 'other',
        'pending_sim', 'pending_luce', 'pending_gas', 'pending_fibra',
    ];

    public const EARNINGS = ['sim', 'fibra', 'energy', 'other', 'adjust', 'reversal', 'total'];

    public function __construct(private readonly PlanEngine $engine = new PlanEngine) {}

    /**
     * @param  Collection<int, ProductionRow>  $rows  righe di un solo dealer e di un solo mese
     * @param  PayPlan|array<int, PayPlan>|null  $plans  piano principale e aggiuntivi (PlanResolver)
     * @return array{metrics: array<string,int>, earnings: array<string,int>, items: array<int, array{label: string, plan: string, qty: int, cents: int}>, by_row: array<int,int>}
     */
    public function month(Collection $rows, PayPlan|array|null $plans): array
    {
        $plans = $plans instanceof PayPlan ? [$plans] : array_values(array_filter((array) $plans));
        $base = $plans[0] ?? new PayPlan(['params' => []]);
        $m = array_fill_keys(self::METRICS, 0);

        foreach ($rows as $row) {
            $outcome = $row->effectiveOutcome();
            $active = $outcome === ProductionRow::OUTCOME_ACTIVE;
            $pending = $outcome === ProductionRow::OUTCOME_PENDING;

            switch ($row->service_type) {
                case 'sim':
                    if ($active) {
                        $m['sim'] += (int) $row->sims_sold;
                        $m['sim_mnp'] += min((int) $row->sims_portability, (int) $row->sims_sold);
                    } elseif ($pending) {
                        $m['pending_sim'] += (int) $row->sims_sold;
                    }
                    break;
                case 'luce':
                case 'gas':
                    if ($active) {
                        $m[$row->service_type]++;
                    } elseif ($pending) {
                        $m['pending_'.$row->service_type]++;
                    }
                    break;
                case 'fibra':
                    if ($active) {
                        $m['fibra']++;
                        if ($this->fibraIsMnp($row, (string) $base->param('fibra_mnp'))) {
                            $m['fibra_mnp']++;
                        }
                    } elseif ($pending) {
                        $m['pending_fibra']++;
                    }
                    break;
                case 'voip': // opzione dell'ADSL: non si conteggia
                    break;
                default:
                    if ($active) {
                        $m['other']++;
                    }
            }
        }

        $e = array_fill_keys(self::EARNINGS, 0);
        $items = [];
        $byRow = [];
        foreach ($plans as $plan) {
            $res = $this->engine->compute($plan, $this->pieces($rows, $plan));
            foreach ($res['by_ref'] as $ref => $cents) {
                $byRow[$ref] = ($byRow[$ref] ?? 0) + $cents;
            }
            foreach ($res['by_category'] as $cat => $cents) {
                $e[array_key_exists($cat, $e) && ! in_array($cat, ['adjust', 'reversal', 'total'], true) ? $cat : 'other'] += $cents;
            }
            foreach ($res['items'] as $line) {
                if ($line['qty'] > 0) {
                    $items[] = ['label' => $line['item']->label, 'plan' => $plan->name, 'qty' => $line['qty'], 'cents' => $line['cents']];
                }
            }
        }
        $e['total'] = $e['sim'] + $e['fibra'] + $e['energy'] + $e['other'];

        // by_row: compenso di ogni contratto (id della riga), per il dettaglio dell'invito a fatturare.
        return ['metrics' => $m, 'earnings' => $e, 'items' => $items, 'by_row' => $byRow];
    }

    /** Righe del mese che il piano paga (attive, più quelle in lavorazione se il piano lo prevede), come pezzi per PlanEngine. */
    public function pieces(Collection $rows, PayPlan $plan): array
    {
        $payPending = (bool) $plan->param('count_pending');
        $pieces = [];
        foreach ($rows as $row) {
            $outcome = $row->effectiveOutcome();
            if (! ($outcome === ProductionRow::OUTCOME_ACTIVE || ($outcome === ProductionRow::OUTCOME_PENDING && $payPending)) || $row->service_type === 'voip') {
                continue;
            }
            $sim = $row->service_type === 'sim';
            $pieces[] = [
                'service' => $row->service_type,
                'qty' => $sim ? (int) $row->sims_sold : 1,
                'mnp' => $sim ? (int) $row->sims_portability : ($row->service_type === 'fibra' && $this->fibraIsMnp($row, (string) $plan->param('fibra_mnp')) ? 1 : 0),
                'consumer' => (bool) $row->is_consumer,
                'offer_code' => $row->offer_code, 'payment_method' => $row->payment_method,
                'invoice_delivery' => $row->invoice_delivery, 'activation_type' => $row->activation_type,
                'ref' => $row->id,
            ];
        }

        return $pieces;
    }

    private function fibraIsMnp(ProductionRow $row, string $source): bool
    {
        if ($row->fibra_mnp_force !== null) {
            return (bool) $row->fibra_mnp_force; // deciso a mano dall'admin
        }

        return $source === 'portabilita'
            ? (int) $row->sims_portability > 0
            : strcasecmp((string) $row->activation_type, 'MIGRASOLODATI') === 0;
    }

    private function cents(mixed $euro): int
    {
        return (int) round(((float) $euro) * 100);
    }
}
