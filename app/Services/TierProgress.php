<?php

namespace App\Services;

use App\Models\CompensationOperator;
use App\Models\Dealer;
use App\Models\OperatorContract;
use App\Models\PayPlan;
use App\Models\PayPlanItem;
use App\Models\ProductionRow;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Avanzamento verso lo scaglione successivo (richiesta di Laura del 16/12/2026), per i dealer che l'utente può vedere.
 * Per ogni voce a scaglioni dei piani del dealer (una riga per gruppo di conteggio): pezzi fatti nel mese, scaglione attuale,
 * prossimo scaglione, quanti pezzi mancano e quanto rende in più raggiungerlo sulle pratiche già fatte. Importi in centesimi.
 */
class TierProgress
{
    public function __construct(
        private readonly EarningsCalculator $calculator = new EarningsCalculator,
        private readonly PlanEngine $engine = new PlanEngine,
        private readonly PlanResolver $plans = new PlanResolver,
    ) {}

    /**
     * @return Collection<int, array{dealer: Dealer, operator: string, plan: string, label: string, done: int, current: ?float, next_from: ?float, next: ?float, missing: ?int, extra: int, max: bool}>
     */
    public function dealers(User $user, Carbon $month, ?array $dealerIds = null): Collection
    {
        $from = $month->copy()->startOfMonth();
        $to = $from->copy()->endOfMonth();
        $dealers = Dealer::query()->visibleTo($user)->when($dealerIds !== null, fn ($q) => $q->whereIn('id', $dealerIds))
            ->with('agent.user')->orderBy('business_name')->get();
        $rows = ProductionRow::query()->whereIn('dealer_id', $dealers->pluck('id'))
            ->whereBetween('signed_at', [$from->toDateString(), $to->toDateString()])->get();
        InviteReversals::keepBilled($rows);
        $rows = $rows->groupBy('dealer_id');
        $contracts = OperatorContract::query()->whereIn('dealer_id', $dealers->pluck('id'))
            ->whereBetween('signed_at', [$from->toDateString(), $to->toDateString()])->get()->groupBy('dealer_id');
        $operators = CompensationOperator::query()->where('active', true)->orderBy('name')->get();

        $out = collect();
        foreach ($dealers as $dealer) {
            $mine = $rows->get($dealer->id, collect());
            foreach (PlanResolver::flat($this->plans->forDealer($dealer, $from)) as $plan) {
                $this->lines($out, $dealer, 'Optima', $plan, $this->calculator->pieces($mine, $plan));
            }
            foreach ($operators as $op) {
                $pieces = $contracts->get($dealer->id, collect())->where('compensation_operator_id', $op->id)
                    ->map(fn ($c) => ['service' => $c->product, 'qty' => (int) $c->quantity, 'mnp' => 0, 'consumer' => null, 'ref' => $c->id])->values()->all();
                foreach (PlanResolver::flat($this->plans->forDealer($dealer, $from, $op->id)) as $plan) {
                    $this->lines($out, $dealer, $op->name, $plan, $pieces);
                }
            }
        }

        return $out;
    }

    /** Le più vicine allo scaglione successivo (escluse quelle già al massimo e quelle senza pezzi). */
    public static function closest(Collection $lines, int $limit = 5): Collection
    {
        return $lines->filter(fn ($l) => ! $l['max'] && $l['missing'] !== null && $l['done'] > 0)
            ->sortBy([['missing', 'asc'], ['extra', 'desc']])->take($limit)->values();
    }

    /**
     * Cosa stanno perdendo i dealer (sezione per il back office): per ogni dealer con pezzi nel mese, quanto ha fatto per voce,
     * quanti pezzi mancano per salire di scaglione e quanto guadagnerebbe in tutto. Ordinati da chi perde di più.
     *
     * @return Collection<int, array{dealer: Dealer, done: array<string,int>, missing: array<string,int>, gain: int, lines: Collection}>
     */
    public static function losses(Collection $lines): Collection
    {
        $name = fn ($l) => (PayPlanItem::CATEGORIES[$l['category']] ?? $l['label']).($l['operator'] !== 'Optima' ? ' '.$l['operator'] : '');

        return $lines->filter(fn ($l) => $l['done'] > 0)->groupBy(fn ($l) => $l['dealer']->id)->map(function (Collection $ls) use ($name) {
            $up = $ls->filter(fn ($l) => ! $l['max'] && $l['missing'] > 0);
            $sum = fn (Collection $c, string $k) => $c->groupBy($name)->map(fn ($g) => (int) $g->sum($k))->all();

            return ['dealer' => $ls->first()['dealer'], 'done' => $sum($ls, 'done'), 'missing' => $sum($up, 'missing'), 'gain' => (int) $up->sum('gain'), 'lines' => $up->values()];
        })->filter(fn ($r) => $r['gain'] > 0)->sortByDesc('gain')->values();
    }

    private function lines(Collection $out, Dealer $dealer, string $operator, PayPlan $plan, array $pieces): void
    {
        $res = $this->engine->compute($plan, $pieces);
        foreach (collect($res['items'])->filter(fn ($l) => $l['item']->tiers->isNotEmpty())->groupBy(fn ($l) => $l['item']->groupKey()) as $group) {
            $count = (int) $group->first()['group_count'];
            // Prossima soglia: la più bassa tra le voci del gruppo che sta sopra ai pezzi fatti.
            $nextFrom = $group->map(fn ($l) => $l['item']->tiers->sortBy('min_qty')->first(fn ($t) => $t->min_qty > $count + 1e-9)?->min_qty)->filter(fn ($v) => $v !== null)->min();
            $first = $group->first()['item'];
            $cur = $first->tierFor($count);
            $nxt = $nextFrom !== null ? $first->tierFor((float) $nextFrom) : null;
            $missing = $nextFrom !== null ? max(0, (int) ceil($nextFrom - 1e-9) - $count) : null;

            // Dettaglio voce per voce (es. SIM 4,95 e SIM 6,95 separate, con le portabilità): oggi e al prossimo scaglione.
            $extra = 0;
            $parts = [];
            foreach ($group as $l) {
                $item = $l['item'];
                $a = $item->tierFor($count);
                $b = $nextFrom !== null ? $item->tierFor((float) $nextFrom) : null;
                $up = 0;
                if ($b && $item->tier_mode !== 'progressive') { // nel progressivo le pratiche già fatte non cambiano importo
                    $up = (int) round($l['qty'] * (($b->amount ?? 0) - ($a->amount ?? 0)) * 100 + $l['mnp'] * (($b->mnp_amount ?? 0) - ($a->mnp_amount ?? 0)) * 100)
                        + ($l['qty'] > 0 ? (int) round((($b->bonus ?? 0) - ($a->bonus ?? 0)) * 100) : 0);
                }
                $extra += $up;
                $parts[] = [
                    'label' => $item->label, 'qty' => (int) $l['qty'], 'mnp' => (int) $l['mnp'], 'mode' => $item->tier_mode,
                    'now' => $a?->amount, 'now_mnp' => $a?->mnp_amount, 'now_cents' => (int) $l['cents'],
                    'next' => $b?->amount, 'next_mnp' => $b?->mnp_amount, 'next_bonus' => $b?->bonus, 'up' => max(0, $up),
                    'tiers' => $item->tiers->map(fn ($t) => ['range' => $t->rangeLabel(), 'amount' => $t->amount, 'mnp' => $t->mnp_amount, 'bonus' => $t->bonus])->values()->all(),
                ];
            }

            // Valore dei pezzi nuovi che servono per salire (senza portabilità né maggiorazioni): si prende la voce che rende meno.
            $newValue = 0;
            if ($missing) {
                $newValue = $group->map(function ($l) use ($count, $missing, $nextFrom) {
                    $sum = 0.0;
                    for ($k = 1; $k <= $missing; $k++) {
                        $t = $l['item']->tier_mode === 'progressive' ? $l['item']->tierFor($count + $k) : $l['item']->tierFor((float) $nextFrom);
                        $sum += $t->amount ?? 0;
                    }

                    return (int) round($sum * 100);
                })->min();
            }

            $out->push([
                'dealer' => $dealer, 'operator' => $operator, 'plan' => $plan->name,
                'label' => $group->map(fn ($l) => $l['item']->label)->join(' + '), 'category' => $first->category, 'mode' => $first->tier_mode,
                'done' => $count, 'current' => $cur?->amount, 'current_range' => $cur?->rangeLabel(),
                'next_from' => $nextFrom !== null ? (float) $nextFrom : null, 'next' => $nxt?->amount, 'next_range' => $nxt?->rangeLabel(),
                'missing' => $missing, 'extra' => max(0, $extra), 'new_value' => $newValue, 'gain' => max(0, $extra) + $newValue,
                'earned' => (int) $group->sum('cents'), 'max' => $nextFrom === null, 'parts' => $parts,
            ]);
        }
    }

    /**
     * Spiegazione a parole di una riga, es. "Hai fatto 4 pezzi e prendi 40,00 € a pezzo (160,00 €). Se ne fai 1 in più
     * (arrivi a 5) passi a 65,00 € a pezzo: guadagni 100,00 € in più su quelli già fatti, più 65,00 € per il nuovo: in tutto +165,00 €."
     */
    public static function explain(array $l, bool $you = true): string
    {
        $eur = fn (int $c) => ProductionReport::eur($c);
        $m = fn ($v) => number_format((float) $v, 2, ',', '.').' €';
        $amounts = function (string $key) use ($l, $m) {
            $byItem = collect($l['parts'])->filter(fn ($p) => $p[$key] !== null);
            if ($byItem->pluck($key)->unique()->count() <= 1) {
                return $m($byItem->first()[$key] ?? 0).' a pezzo';
            }

            return $byItem->map(fn ($p) => $m($p[$key]).' per '.$p['label'])->join(', ');
        };
        $mnp = collect($l['parts'])->pluck('next_mnp')->filter(fn ($v) => (float) $v > 0)->max();
        $mnpText = $mnp ? ' (più '.$m($mnp).' per ogni portabilità)' : '';
        $done = $l['done'];
        [$one, $many, $fem] = match ($l['category'] ?? '') {
            'sim' => ['SIM', 'SIM', true], 'fibra' => ['fibra', 'fibre', true], 'energy' => ['contratto energy', 'contratti energy', false], default => ['pezzo', 'pezzi', false],
        };
        $pz = fn (int $n) => $n === 1 ? '1 '.$one : $n.' '.$many;
        $old = $fem ? 'su quelle già fatte' : 'su quelli già fatti';
        $each = $fem ? 'ognuna' : 'ognuno';
        $s = $you ? ['Hai', 'prendi', 'fai', 'passi', 'guadagni', 'sei', 'arrivi'] : ['Ha', 'prende', 'fa', 'passa', 'guadagna', 'è', 'arriva'];

        if ($l['max']) {
            return $done > 0
                ? "{$s[0]} fatto {$pz($done)}: {$s[5]} allo scaglione più alto ({$l['current_range']}) e {$each} vale {$amounts('now')}. Finora: {$eur($l['earned'])}."
                : "Nessun pezzo nel mese. Ognuno vale {$amounts('next')}.";
        }
        $nuovi = $l['missing'] === 1 ? ($fem ? 'per la nuova' : 'per il nuovo') : ($fem ? 'per le '.$l['missing'].' nuove' : 'per i '.$l['missing'].' nuovi');
        $target = rtrim(rtrim(number_format($l['next_from'], 2, ',', ''), '0'), ',');
        if ($l['current'] === null) {
            $txt = $done > 0 ? "{$s[0]} fatto {$pz($done)} ma non {$s[5]} ancora al primo scaglione. " : 'Nessun pezzo nel mese. ';
            $txt .= "Con {$pz($l['missing'])}".($done > 0 ? " in più ({$s[6]} a {$target})" : '')." {$s[1]} {$amounts('next')}{$mnpText}";

            return $txt.($l['extra'] > 0 ? ": {$eur($l['extra'])} {$old} più {$eur($l['new_value'])} {$nuovi}, in tutto +{$eur($l['gain'])}." : ', cioè +'.$eur($l['gain']).'.');
        }
        $txt = "{$s[0]} fatto {$pz($done)} e {$s[1]} {$amounts('now')} ({$eur($l['earned'])}). Se ne {$s[2]} {$l['missing']} in più ({$s[6]} a {$target}) {$s[3]} a {$amounts('next')}{$mnpText}";
        if ($l['mode'] === 'progressive') {
            return $txt.": {$old} non cambia nulla e {$s[4]} {$eur($l['new_value'])} {$nuovi}.";
        }

        return $txt.": {$s[4]} {$eur($l['extra'])} in più {$old}, più {$eur($l['new_value'])} {$nuovi}: in tutto +{$eur($l['gain'])}. Nella fascia {$l['next_range']} {$each} vale {$amounts('next')}.";
    }
}
