<?php

namespace App\Services;

use App\Models\FidelityCard;
use App\Models\FidelityMovement;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/** Punti Fidelity Card (schermata del cliente, dicembre 2026): totali, rete, negozi e clienti, con i punti del mese scelto. */
class FidelityReport
{
    private const ZERO = ['cards' => 0, 'physical' => 0, 'digital' => 0, 'active' => 0, 'active_physical' => 0, 'active_digital' => 0, 'new' => 0,
        'issued' => 0, 'redeemed' => 0, 'month_issued' => 0, 'month_redeemed' => 0, 'last' => null];

    /** Una riga per carta con i suoi punti. */
    public function cards(Carbon $month): Collection
    {
        $from = $month->copy()->startOfMonth()->toDateString();
        $to = $month->copy()->endOfMonth()->toDateString();
        $points = FidelityMovement::query()->toBase()->selectRaw('fidelity_card_id, sum(issued) as issued, sum(redeemed) as redeemed, max(moved_at) as last,
            sum(case when moved_at between ? and ? then issued else 0 end) as month_issued,
            sum(case when moved_at between ? and ? then redeemed else 0 end) as month_redeemed', [$from, $to, $from, $to])
            ->groupBy('fidelity_card_id')->get()->keyBy('fidelity_card_id');

        return FidelityCard::query()->with(['dealer.agent.user', 'dealer.agent.areaHead.user', 'dealer.productsAgent.user', 'dealer.productsAgent.areaHead.user'])->get()
            ->map(function (FidelityCard $card) use ($points, $from, $to) {
                $p = $points->get($card->id);
                $digital = $card->type === 'digitale';
                $activated = $card->activated_at?->toDateString();
                $agent = $card->dealer?->agentForProducts();

                return [
                    'card' => $card,
                    'dealer' => $card->dealer?->business_name ?? $card->dealer_name,
                    'dealer_key' => $card->dealer_id ? 'd'.$card->dealer_id : 'n'.OperatorContractImporter::key($card->dealer_name),
                    'agent' => $agent?->user?->name ?? 'Senza agente',
                    'agent_key' => $agent?->id ?? 0,
                    'areahead' => $agent?->areaHead?->user?->name ?? 'Senza capoarea',
                    'areahead_key' => $agent?->area_head_id ?? 0,
                    'cards' => 1, 'physical' => (int) ! $digital, 'digital' => (int) $digital,
                    'active' => (int) $card->active, 'active_physical' => (int) ($card->active && ! $digital), 'active_digital' => (int) ($card->active && $digital),
                    'new' => (int) ($activated !== null && $activated >= $from && $activated <= $to),
                    'issued' => (int) ($p->issued ?? 0), 'redeemed' => (int) ($p->redeemed ?? 0),
                    'month_issued' => (int) ($p->month_issued ?? 0), 'month_redeemed' => (int) ($p->month_redeemed ?? 0),
                    'last' => $p?->last ? substr($p->last, 0, 10) : null,
                ];
            });
    }

    public static function totals(Collection $rows): array
    {
        $t = self::ZERO;
        foreach ($rows as $row) {
            foreach (self::ZERO as $k => $zero) {
                $t[$k] = $k === 'last' ? max($t[$k], $row[$k]) : $t[$k] + $row[$k];
            }
        }

        return $t + ['balance' => $t['issued'] - $t['redeemed'], 'rate' => $t['issued'] ? round($t['redeemed'] / $t['issued'] * 100, 1) : null];
    }

    /** @return Collection<int, array> righe per dealer, agente o capoarea, dalla più attiva */
    public static function groupBy(Collection $rows, string $field): Collection
    {
        return $rows->groupBy($field.'_key')->map(fn (Collection $g) => ['label' => $g->first()[$field], 'agent' => $g->first()['agent'],
            'shops' => $g->unique('dealer_key')->count()] + self::totals($g))->sortByDesc('active')->values();
    }
}
