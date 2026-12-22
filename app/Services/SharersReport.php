<?php

namespace App\Services;

use App\Models\Dealer;
use App\Models\SharersPurchase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Acquisti dei dealer su sharers.it: totale e avanzamento per mese, dealer che comprano di più e la quota riconosciuta
 * all'agente di riferimento (1% dell'imponibile, trasporto escluso: effepi.sharers.agent_rate). Importi in centesimi.
 */
class SharersReport
{
    /**
     * @return array{year: int, total: int, commission: int, enabled: int, buyers: int, months: array<string, int>, dealers: Collection, agents: Collection}
     */
    public function year(int $year): array
    {
        $rows = SharersPurchase::query()->with(['dealer', 'agent.user'])->whereBetween('purchased_at', [$year.'-01-01', $year.'-12-31'])->get();

        $months = [];
        $lastMonth = $year === now()->year ? now()->month : 12;
        for ($m = 1; $m <= max($lastMonth, (int) $rows->max(fn ($r) => $r->purchased_at->month)); $m++) {
            $months[sprintf('%d-%02d', $year, $m)] = 0;
        }
        foreach ($rows as $r) {
            $months[$r->purchased_at->format('Y-m')] += $r->taxable_cents;
        }

        $agents = $rows->groupBy(fn ($r) => $r->agent_id ?? 0)->map(fn (Collection $g) => [
            'agent' => $g->first()->agent?->user?->name ?? 'Senza agente',
            'dealers' => $g->unique(fn ($r) => $r->dealer_id ?? $r->dealer_name)->count(),
            'total' => (int) $g->sum('taxable_cents'),
            // Mese per mese, come entra nei compensi dell'agente.
            'commission' => $g->first()->agent_id ? $g->groupBy(fn ($r) => $r->purchased_at->format('Y-m'))->sum(fn ($m) => self::share((int) $m->sum('taxable_cents'))) : 0,
        ])->sortByDesc('total')->values();

        return [
            'year' => $year,
            'total' => (int) $rows->sum('taxable_cents'),
            'commission' => (int) $agents->sum('commission'),
            'enabled' => Dealer::query()->whereNotNull('sharers_since')->count(),
            'buyers' => $rows->unique(fn ($r) => $r->dealer_id ?? $r->dealer_name)->count(),
            'months' => $months,
            'dealers' => $rows->groupBy(fn ($r) => $r->dealer_id ?? 'nome:'.OperatorContractImporter::key($r->dealer_name))->map(fn (Collection $g) => [
                'dealer' => $g->first()->dealer?->business_name ?? $g->first()->dealer_name,
                'matched' => $g->first()->dealer_id !== null,
                'agent' => $g->sortByDesc('purchased_at')->first()->agent?->user?->name ?? 'Senza agente',
                'purchases' => $g->count(),
                'last' => $g->max('purchased_at'),
                'total' => (int) $g->sum('taxable_cents'),
            ])->sortByDesc('total')->values(),
            'agents' => $agents,
        ];
    }

    /** Quota dell'agente sugli acquisti Sharers dei suoi dealer in un mese. */
    public static function agentMonth(int $agentId, Carbon $month): int
    {
        return self::share((int) SharersPurchase::query()->where('agent_id', $agentId)
            ->whereBetween('purchased_at', [$month->copy()->startOfMonth()->toDateString(), $month->copy()->endOfMonth()->toDateString()])->sum('taxable_cents'));
    }

    /** "1%", "1,5%". */
    public static function rateLabel(): string
    {
        return str_replace('.', ',', (string) (float) config('effepi.sharers.agent_rate', 1)).'%';
    }

    public static function share(int $cents): int
    {
        return (int) round($cents * (float) config('effepi.sharers.agent_rate', 1) / 100);
    }
}
