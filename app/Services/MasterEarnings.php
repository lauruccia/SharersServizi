<?php

namespace App\Services;

use App\Models\Agent;
use App\Models\AreaHead;
use App\Models\ProductionRow;
use App\Models\Target;
use App\Models\User;
use Illuminate\Support\Carbon;

/**
 * Guadagni del Master (Effepi) in un mese, dal piano compensi del Master (MasterPlan) sui pezzi di tutta la rete
 * del ReportDealer (data di stipula). La fascia di ogni linea (energy, fibra, SIM) dipende da quanto la rete ha
 * raggiunto del target totale del Master del mese ed è applicata a tutti i pezzi della linea.
 * Lo vedono solo superadmin e admin (route /manager). Importi in centesimi.
 */
class MasterEarnings
{
    /** Linee del target del Master su cui si misurano le fasce. */
    public const LINES = ['luce_gas' => 'Energy (luce e gas)', 'fibra' => 'Fibra', 'sim' => 'SIM'];

    public function __construct(
        private readonly ProductionReport $report,
        private readonly AgentEarnings $agents,
        private readonly MasterRevenue $revenue,
        private readonly AreaHeadEarnings $areaHeads,
        private readonly InviteReversals $reversals,
    ) {}

    /**
     * @return array{month: Carbon, plan: array, pieces: array<string,int>, pending: array<string,int>, lines: array<string,array>,
     *     items: array<string,array>, gross: int, reversals: int, total: int, missed: int, scenarios: array<string,int>, target_value: ?int,
     *     has_target: bool, forecast: array, invoiced: ?int}
     */
    public function month(Carbon $month, ?Carbon $today = null): array
    {
        $month = $month->copy()->startOfMonth();
        $today ??= now();
        $plan = MasterPlan::forMonth($month);
        [$pieces, $pending] = $this->count($month, $plan);
        $target = Target::master($month);

        $lines = [];
        $items = [];
        $total = 0;
        $missed = 0;
        $scenarios = array_fill_keys(array_keys(MasterPlan::BANDS), 0);
        foreach (self::LINES as $line => $label) {
            $keys = self::itemsOf($line);
            $done = array_sum(array_map(fn ($k) => $pieces[$k], $keys));
            $tg = $target?->$line;
            $percent = $tg ? round($done / $tg * 100, 1) : null;
            $band = MasterPlan::band($plan, $percent);
            $cents = 0;
            foreach ($keys as $k) {
                $rate = MasterPlan::rate($plan, $k, $band);
                $items[$k] = ['label' => MasterPlan::ITEMS[$k][0], 'line' => $line, 'pieces' => $pieces[$k], 'pending' => $pending[$k],
                    'band' => $band, 'rate' => $rate, 'cents' => $pieces[$k] * $rate];
                $cents += $pieces[$k] * $rate;
                // Quanto renderebbero gli stessi pezzi almeno alla fascia del 100%.
                $missed += $pieces[$k] * max(0, MasterPlan::rate($plan, $k, 'base') - $rate);
                foreach (array_keys(MasterPlan::BANDS) as $b) {
                    $scenarios[$b] += $pieces[$k] * MasterPlan::rate($plan, $k, $b);
                }
            }
            $total += $cents;
            $lines[$line] = ['label' => $label, 'done' => $done, 'target' => $tg, 'percent' => $percent, 'band' => $band, 'cents' => $cents]
                + ['next' => $this->next($plan, $line, $pieces, $tg, $band, $cents)];
        }

        return [
            'month' => $month,
            'plan' => $plan,
            'pieces' => $pieces,
            'pending' => $pending,
            'lines' => $lines,
            'items' => $items,
            'gross' => $total,
            'reversals' => $reversed = $this->reversals($month),
            'total' => $total + $reversed, // al netto degli storni
            'missed' => $target ? $missed : 0,
            'scenarios' => $scenarios,
            'has_target' => $target !== null,
            'target_value' => $target ? $this->targetValue($plan, $target) : null,
            'forecast' => $this->forecast($plan, $month, $pieces, $pending, $target, $today),
            'invoiced' => $this->revenue->byMonth($month->year)[$month->format('Y-m')] ?? null,
        ];
    }

    /**
     * Costi della rete nel mese (compensi di dealer, agenti e capoarea dai loro piani) e margine del Master.
     *
     * @return array{dealers: int, agents: int, area_heads: int, margin: int}
     */
    public function costs(User $backOffice, Carbon $month, int $masterTotal): array
    {
        $month = $month->copy()->startOfMonth();
        $range = new DateRange('month', $month->copy(), $month->copy()->endOfMonth()->startOfDay(), ['month' => $month->format('Y-m')]);
        $dealers = $this->report->totals($this->report->build($backOffice, $range))['earnings']['total'];
        $agents = 0;
        foreach (Agent::query()->with('user')->get() as $agent) {
            $agents += $this->agents->month($agent, $month)['total'];
        }

        $areaHeads = 0;
        foreach (AreaHead::query()->with('user')->get() as $head) {
            $areaHeads += $this->areaHeads->month($head, $month)['total'];
        }

        return ['dealers' => $dealers, 'agents' => $agents, 'area_heads' => $areaHeads, 'margin' => $masterTotal - $dealers - $agents - $areaHeads];
    }

    /**
     * Mesi dal 1° gennaio al mese dato: guadagno calcolato e fatturato Optima caricato.
     *
     * @return array{total: int, invoiced: int, months: array<string, array{cents: int, invoiced: ?int, pieces: int}>}
     */
    public function yearToDate(?Carbon $until = null): array
    {
        $until = ($until ?? now())->copy()->startOfMonth();
        $invoiced = $this->revenue->byMonth($until->year);
        $months = [];
        for ($m = $until->copy()->startOfYear(); $m->lte($until); $m->addMonth()) {
            $res = $this->month($m);
            $months[$m->format('Y-m')] = ['cents' => $res['total'], 'invoiced' => $invoiced[$m->format('Y-m')] ?? null, 'pieces' => array_sum($res['pieces']),
                'band' => collect($res['lines'])->pluck('band')->all()];
        }

        return ['total' => array_sum(array_column($months, 'cents')), 'invoiced' => array_sum(array_filter(array_column($months, 'invoiced'))), 'months' => $months];
    }

    /** Voci del piano che appartengono a una linea del target. */
    public static function itemsOf(string $line): array
    {
        return array_keys(array_filter(MasterPlan::ITEMS, fn ($i) => $i[1] === $line));
    }

    /** Pezzi attivi e in lavorazione del mese per voce del piano (tutta la rete). */
    private function count(Carbon $month, array $plan): array
    {
        $pieces = array_fill_keys(array_keys(MasterPlan::ITEMS), 0);
        $pending = $pieces;
        $rows = ProductionRow::query()->whereBetween('signed_at', [$month->toDateString(), $month->copy()->endOfMonth()->toDateString()])->get();
        InviteReversals::keepBilled($rows);
        foreach ($rows as $row) {
            $outcome = $row->effectiveOutcome();
            foreach (self::piecesOf($row, $plan) as $key => $qty) {
                if ($outcome === ProductionRow::OUTCOME_ACTIVE) {
                    $pieces[$key] += $qty;
                } elseif ($outcome === ProductionRow::OUTCOME_PENDING) {
                    $pending[$key] += $qty;
                }
            }
        }

        return [$pieces, $pending];
    }

    /** Pezzi di un contratto per voce del piano del Master. @return array<string,int> */
    private static function piecesOf(ProductionRow $row, array $plan): array
    {
        if ($row->service_type === 'sim') {
            $sold = max(0, (int) $row->sims_sold);
            $mnp = min(max(0, (int) $row->sims_portability), $sold);
            $tariff = in_array(strtoupper((string) $row->offer_code), array_map('strtoupper', $plan['sim_695_codes']), true) ? '695' : '495';

            return ["sim_{$tariff}_mnp" => $mnp, "sim_{$tariff}_na" => $sold - $mnp];
        }

        return match ($row->service_type) {
            'luce', 'gas' => ['energy' => 1],
            'fibra' => ['fibra' => 1],
            default => [],
        };
    }

    /**
     * Guadagno da togliere per i contratti stornati nell'invito Optima del mese: la tariffa che avevano nel loro mese di stipula.
     * Così il margine resta coerente: lo stesso storno toglie anche i compensi di dealer, agenti e capoarea.
     */
    private function reversals(Carbon $month): int
    {
        $sum = 0.0;
        $entries = $this->reversals->between($month, $month->copy()->endOfMonth()->startOfDay())->where('state', InviteReversals::APPLIED);
        foreach ($entries->groupBy(fn ($r) => $r['signed_month']->format('Y-m')) as $group) {
            $signed = $group->first()['signed_month'];
            $plan = MasterPlan::forMonth($signed);
            [$pieces] = $this->count($signed, $plan);
            $target = Target::master($signed);
            foreach ($group as $r) {
                foreach (self::piecesOf($r['row'], $plan) as $key => $qty) {
                    $line = MasterPlan::ITEMS[$key][1];
                    $done = array_sum(array_map(fn ($k) => $pieces[$k], self::itemsOf($line)));
                    $percent = $target?->$line ? round($done / $target->$line * 100, 1) : null;
                    $sum += $qty * $r['share'] * MasterPlan::rate($plan, $key, MasterPlan::band($plan, $percent));
                }
            }
        }

        return -(int) round($sum);
    }

    /** Quanti pezzi mancano alla fascia successiva della linea e quanto renderebbe in più (sui pezzi fatti più quelli mancanti). */
    private function next(array $plan, string $line, array $pieces, ?int $target, string $band, int $cents): ?array
    {
        $nextBand = ['none' => 'base', 'base' => 'top'][$band] ?? null;
        if (! $target || ! $nextBand) {
            return null;
        }
        $keys = self::itemsOf($line);
        $done = array_sum(array_map(fn ($k) => $pieces[$k], $keys));
        $need = (int) ceil($target * $plan['thresholds'][$nextBand] / 100 - 1e-9);
        $missing = max(0, $need - $done);
        $mix = $this->mix($plan, $keys, $pieces);
        $value = 0.0;
        foreach ($keys as $k) {
            $value += ($pieces[$k] + $missing * $mix[$k]) * MasterPlan::rate($plan, $k, $nextBand);
        }

        return ['band' => $nextBand, 'missing' => $missing, 'cents' => (int) round($value), 'extra' => (int) round($value) - $cents];
    }

    /** Ripartizione dei pezzi tra le voci di una linea: quella reale del mese, o le ipotesi del piano se non ci sono pezzi. */
    private function mix(array $plan, array $keys, array $pieces): array
    {
        $sum = array_sum(array_map(fn ($k) => $pieces[$k], $keys));
        if ($sum > 0) {
            return array_combine($keys, array_map(fn ($k) => $pieces[$k] / $sum, $keys));
        }
        $na = $plan['sim_na_share'] / 100;
        $t695 = $plan['sim_695_share'] / 100;
        $assumed = [
            'energy' => 1.0, 'fibra' => 1.0,
            'sim_495_na' => $na * (1 - $t695), 'sim_495_mnp' => (1 - $na) * (1 - $t695),
            'sim_695_na' => $na * $t695, 'sim_695_mnp' => (1 - $na) * $t695,
        ];

        return array_combine($keys, array_map(fn ($k) => $assumed[$k], $keys));
    }

    /** Quanto vale il target del mese raggiunto esattamente al 100% (ripartizione SIM con le ipotesi del piano). */
    private function targetValue(array $plan, Target $target): int
    {
        $zero = array_fill_keys(array_keys(MasterPlan::ITEMS), 0);
        $value = 0.0;
        foreach (self::LINES as $line => $_) {
            $tg = (int) ($target->$line ?? 0);
            $keys = self::itemsOf($line);
            foreach ($this->mix($plan, $keys, $zero) as $k => $share) {
                $value += $tg * $plan['thresholds']['base'] / 100 * $share * MasterPlan::rate($plan, $k, 'base');
            }
        }

        return (int) round($value);
    }

    /**
     * Previsto a fine mese: (pezzi attivi + in lavorazione × % importati del piano) proiettati sui giorni del mese,
     * con la fascia che quei pezzi raggiungerebbero. "Perso" = quanto in più varrebbe arrivare almeno al 100% del target.
     *
     * @return array{elapsed: float, projected: array<string,int>, cents: int, lost: ?int, lines: array<string,array>}
     */
    private function forecast(array $plan, Carbon $month, array $pieces, array $pending, ?Target $target, Carbon $today): array
    {
        $elapsed = 1.0;
        if ($today->isSameMonth($month)) {
            $elapsed = min(1.0, max(0.01, $today->day / $today->daysInMonth));
        } elseif ($today->lt($month)) {
            $elapsed = 0.01;
        }
        $projected = [];
        foreach ($pieces as $k => $v) {
            $projected[$k] = (int) round(($v + $pending[$k] * $plan['import_rate'] / 100) / $elapsed);
        }
        $cents = 0;
        $lost = $target ? 0 : null;
        $lines = [];
        foreach (self::LINES as $line => $_) {
            $keys = self::itemsOf($line);
            $done = array_sum(array_map(fn ($k) => $projected[$k], $keys));
            $tg = $target?->$line;
            $percent = $tg ? round($done / $tg * 100, 1) : null;
            $band = MasterPlan::band($plan, $percent);
            $lineCents = 0;
            foreach ($keys as $k) {
                $lineCents += $projected[$k] * MasterPlan::rate($plan, $k, $band);
            }
            $cents += $lineCents;
            if ($tg && $band === 'none') {
                $need = (int) ceil($tg * $plan['thresholds']['base'] / 100 - 1e-9);
                $mix = $this->mix($plan, $keys, $projected);
                $atTarget = 0.0;
                foreach ($keys as $k) {
                    $atTarget += max($projected[$k], $need * $mix[$k]) * MasterPlan::rate($plan, $k, 'base');
                }
                $lost += max(0, (int) round($atTarget) - $lineCents);
            }
            $lines[$line] = ['done' => $done, 'percent' => $percent, 'band' => $band, 'cents' => $lineCents];
        }

        return ['elapsed' => $elapsed, 'projected' => $projected, 'cents' => $cents, 'lost' => $lost, 'lines' => $lines];
    }
}
