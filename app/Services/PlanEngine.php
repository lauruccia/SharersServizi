<?php

namespace App\Services;

use App\Models\PayPlan;
use App\Models\PayPlanItem;
use App\Models\PayPlanTier;

/**
 * Calcolo di un piano compensi dealer su un insieme di "pezzi" del mese (righe del ReportDealer o contratti di un operatore).
 *
 * Ogni pezzo: service, qty (SIM o quantità), mnp (quante in portabilità), consumer (bool|null), offer_code, payment_method,
 * invoice_delivery, activation_type, ref (riferimento alla riga di origine).
 * Per ogni voce: si filtrano i pezzi, si conta lo scaglione sul gruppo della voce (voci con lo stesso gruppo contano insieme),
 * poi retroattivo = tutti i pezzi alla tariffa dello scaglione raggiunto; progressivo = ogni pezzo alla tariffa dello scaglione
 * in cui cade. Più maggiorazione MNP a pezzo, maggiorazioni sui campi del contratto e premio una tantum dello scaglione.
 * Importi in centesimi.
 */
class PlanEngine
{
    /**
     * @param  array<int, array<string, mixed>>  $pieces
     * @return array{items: array<int, array{item: PayPlanItem, qty: int, mnp: int, cents: int, tier: ?PayPlanTier, refs: array}>, by_category: array<string,int>, total: int, by_ref: array<int|string,int>}
     */
    public function compute(PayPlan $plan, array $pieces): array
    {
        $items = $plan->items;
        $units = [];   // [itemIndex][pieceIndex] => [q, m]
        $groupCount = [];
        foreach ($items as $i => $item) {
            foreach ($pieces as $p => $piece) {
                if ($u = $this->units($item, $piece)) {
                    $units[$i][$p] = $u;
                    $groupCount[$item->groupKey()] = ($groupCount[$item->groupKey()] ?? 0) + $u[0];
                }
            }
        }

        $out = [];
        foreach ($items as $i => $item) {
            $out[$i] = ['item' => $item, 'qty' => 0, 'mnp' => 0, 'cents' => 0, 'tier' => null, 'refs' => [], 'group_count' => $groupCount[$item->groupKey()] ?? 0];
        }

        // Progressivo: i pezzi si numerano nel gruppo nell'ordine in cui arrivano.
        $running = [];
        $byRef = []; // compenso di ogni pezzo (per contratto), senza i bonus di scaglione
        foreach ($pieces as $p => $piece) {
            foreach ($items as $i => $item) {
                if (! isset($units[$i][$p])) {
                    continue;
                }
                [$q, $m] = $units[$i][$p];
                $g = $item->groupKey();
                $out[$i]['qty'] += $q;
                $out[$i]['mnp'] += $m;
                $out[$i]['refs'][] = $piece['ref'] ?? $p;
                if (! $item->tierFor($groupCount[$g])) {
                    continue; // sotto il primo scaglione: niente compenso
                }
                $before = $out[$i]['cents'];
                $out[$i]['cents'] += $q * $this->extras($item, $piece);

                if ($item->tier_mode === 'progressive') {
                    $start = $running[$g] ?? 0;
                    for ($k = 1; $k <= $q; $k++) {
                        if ($t = $item->tierFor($start + $k)) {
                            $out[$i]['cents'] += $this->cents($t->amount) + ($k <= $m ? $this->cents($t->mnp_amount) : 0);
                        }
                    }
                    $running[$g] = $start + $q;
                } elseif ($t = $item->tierFor($groupCount[$g])) {
                    $out[$i]['cents'] += $q * $this->cents($t->amount) + $m * $this->cents($t->mnp_amount);
                }
                $ref = $piece['ref'] ?? $p;
                $byRef[$ref] = ($byRef[$ref] ?? 0) + $out[$i]['cents'] - $before;
            }
        }

        $by = [];
        foreach ($out as $i => &$line) {
            if ($line['qty'] > 0) {
                $line['tier'] = $line['item']->tierFor($groupCount[$line['item']->groupKey()]);
                $line['cents'] += $this->cents($line['tier']?->bonus ?? 0);
            }
            $by[$line['item']->category] = ($by[$line['item']->category] ?? 0) + $line['cents'];
        }
        unset($line);

        return ['items' => array_values($out), 'by_category' => $by, 'total' => array_sum($by), 'by_ref' => $byRef];
    }

    /** Unità della voce per un pezzo: [quantità, di cui MNP], o null se il pezzo non rientra nella voce. */
    private function units(PayPlanItem $item, array $piece): ?array
    {
        $services = (array) ($item->services ?? []);
        if ($services && ! in_array($piece['service'] ?? null, $services, true)) {
            return null;
        }
        $consumer = $piece['consumer'] ?? null;
        if (($item->customer === 'consumer' && $consumer !== true) || ($item->customer === 'business' && $consumer !== false)) {
            return null;
        }
        if ($item->offer_mode !== 'all') {
            $codes = array_map('mb_strtoupper', (array) ($item->offer_codes ?? []));
            $in = in_array(mb_strtoupper((string) ($piece['offer_code'] ?? '')), $codes, true);
            if (($item->offer_mode === 'only') !== $in) {
                return null;
            }
        }

        $qty = max(0, (int) ($piece['qty'] ?? 1));
        $mnp = min(max(0, (int) ($piece['mnp'] ?? 0)), $qty);
        if ($item->unit !== 'sim') { // a contratto: uno per riga, MNP se ha portabilità
            $qty = $qty > 0 ? 1 : 0;
            $mnp = $mnp > 0 ? 1 : 0;
        }
        [$qty, $mnp] = match ($item->portability) {
            'only' => [$mnp, $mnp],
            'none' => [$qty - $mnp, 0],
            default => [$qty, $mnp],
        };

        return $qty > 0 ? [$qty, $mnp] : null;
    }

    /** Maggiorazioni a pezzo sui campi del contratto (es. SDD +15, fattura via email +5). */
    private function extras(PayPlanItem $item, array $piece): int
    {
        $sum = 0;
        foreach ((array) ($item->extras ?? []) as $x) {
            if (strcasecmp(trim((string) ($piece[$x['field'] ?? ''] ?? '')), trim((string) ($x['value'] ?? ''))) === 0) {
                $sum += $this->cents($x['amount'] ?? 0);
            }
        }

        return $sum;
    }

    private function cents(mixed $euro): int
    {
        return (int) round(((float) $euro) * 100);
    }
}
