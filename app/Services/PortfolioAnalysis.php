<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * Dati delle due pagine di analisi del cliente, nella forma che leggono public/js/analisi-portafoglio.js e analisi-negozio.js:
 * stato e azione proposta di ogni dealer, compensi a Effepi e ai negozi, pezzi e compensi per prodotto. Importi in euro.
 */
class PortfolioAnalysis
{
    /** Variazione degli ultimi 3 mesi sui 3 precedenti oltre la quale un dealer è in crescita o in calo. */
    public const TREND = 0.30;

    /** Un dealer è "nuovo" se il codice è attivo da non più di questi mesi; "non ancora partito" nei primi 3. */
    public const NEW_MONTHS = 10;

    public const START_MONTHS = 3;

    /** Da quanti storni si propone di controllare la qualità dei contratti, e sotto che quota di compensi un dealer fa solo SIM. */
    public const REVERSALS = 3;

    public const ONLY_SIM_SHARE = 0.05;

    public const BONUS = 'Effepi (bonus)';

    public function __construct(private readonly PortfolioHistory $history) {}

    /** Analisi del portafoglio: solo back office, contiene i compensi di Optima a Effepi. */
    public function portfolio(User $user): array
    {
        abort_unless($user->isBackOffice(), 403);
        $h = $this->history->load($user);
        // Si ferma all'ultimo invito Optima: i mesi dopo non hanno ancora compensi a Effepi.
        $n = $h['last_invite'] + 1;
        $months = array_slice($h['months'], 0, $n);

        $dealers = [];
        $totals = [];
        foreach ($h['shops']->sortByDesc(fn ($s) => array_sum(array_slice($s['master'], 0, $n)))->values() as $i => $s) {
            $master = array_slice($s['master'], 0, $n);
            $shop = array_slice($s['shop'], 0, $n);
            $state = self::state($master, $shop, $months, $s);
            $products = [];
            foreach ($s['products'] as $key => $v) {
                [$product, $segment] = explode('|', $key);
                $products[PortfolioHistory::PRODUCTS[$product].'|'.($segment === 'b' ? 'Business' : 'Consumer')] = [$v[0], $v[1] / 100];
            }
            $lines = null;
            foreach (array_keys(PortfolioHistory::LINES) as $l) {
                foreach ($months as $m => $_) {
                    if ($s['pieces'][$l][$m] || $s['cents'][$l][$m]) {
                        $lines ??= array_fill_keys(array_keys(PortfolioHistory::LINES), array_fill(0, $n, [0, 0]));
                        $lines[$l][$m] = [$s['pieces'][$l][$m], $s['cents'][$l][$m] / 100];
                    }
                }
            }
            $produced = array_keys(array_filter($master, fn ($c) => $c > 0));
            foreach ($master as $m => $c) {
                $totals[$s['portfolio']][$m] = ($totals[$s['portfolio']][$m] ?? 0) + $c;
            }
            $dealers[] = [
                'id' => $i, 'n' => $s['name'], 'p' => $s['portfolio'], 'reg' => $s['region'], 'prov' => $s['province'], 'com' => $s['city'], 'cod' => $s['code_date'],
                'ex' => $s['in_dashboard'] ? 0 : 1, 'ag' => $s['agent'], 'st' => $state['state'], 'az' => $state['action'], 'l3' => $state['last3'] / 100, 'p3' => $state['previous3'] / 100,
                'tot' => array_sum($master) / 100, 'ult' => $produced ? $months[end($produced)] : null, 'ma' => count($produced),
                'm' => self::euros($master), 'ng' => self::euros($shop), 'pr' => (object) $products, 'td' => $lines,
                'sto' => $s['reversals'], 'ref' => $s['referent'], 'cel' => $s['phone'] ? preg_replace('/\.0$/', '', $s['phone']) : null, 'nota' => $s['note'],
            ];
        }

        // Portafogli dal più grande; "Da attribuire" e il bonus sempre in fondo.
        $names = collect($h['shops'])->pluck('portfolio')->unique()->sortByDesc(fn ($p) => $p === PortfolioHistory::UNASSIGNED ? -INF : array_sum($totals[$p] ?? []))->values();
        $monthly = $names->mapWithKeys(fn ($p) => [$p => self::euros(($totals[$p] ?? []) + array_fill(0, $n, 0), true)])->all();
        $monthly[self::BONUS] = self::euros(array_slice($h['bonus'], 0, $n));
        $byProduct = [];
        foreach ($h['product_months'] as $portfolio => $products) {
            foreach ($products as $product => $segments) {
                foreach ($segments as $segment => $cells) {
                    $byProduct[$portfolio][PortfolioHistory::PRODUCTS[$product] ?? $product][$segment === 'b' ? 'Business' : 'Consumer']
                        = array_map(fn ($c) => [$c[0], $c[1] / 100], $cells);
                }
            }
        }

        return [
            'mesi' => $months,
            'ports' => $names->all(),
            'bonus' => self::BONUS,
            'unassigned' => PortfolioHistory::UNASSIGNED,
            'dealers' => $dealers,
            'mon' => $monthly,
            'ps' => (object) $byProduct,
            'ra' => (object) array_map(fn ($c) => $c / 100, $h['withholding']),
            'cmp' => (object) $h['averages']->mapWithKeys(fn ($t, $product) => [PortfolioHistory::PRODUCTS[$product] => [$t->pieces, $t->shop_cents / 100, $t->cents / 100]])->all(),
            'historyEnd' => $h['history_end'],
            'computed' => $h['computed_months'],
        ];
    }

    /** Analisi del punto vendita: nessun importo di Effepi, ognuno vede solo i negozi sotto di lui. */
    public function shops(User $user): array
    {
        $h = $this->history->load($user);
        $n = count($h['months']);
        // Nessun invito caricato: si mostrano i compensi calcolati dal portale.
        $last = $h['last_invite'] >= 0 ? $h['last_invite'] : $n - 1;

        $used = [];
        $shops = [];
        foreach ($h['shops']->sortBy(fn ($s) => Str::lower($s['name']))->values() as $s) {
            if (! array_filter($s['shop']) && ! array_filter(array_merge(...array_values($s['pieces'])))) {
                continue; // mai un pezzo né un compenso: niente da analizzare
            }
            $name = $s['name'];
            for ($i = 2; isset($used[$name]); $i++) {
                $name = $s['name'].' ('.$i.')';
            }
            $used[$name] = true;
            $u = $s['units'];
            $shops[] = ['n' => $name, 'r' => $s['region'] ?? PortfolioHistory::UNASSIGNED, 'com' => $s['city'], 'p' => $s['province'], 'cod' => $s['code_date'], 'ex' => $s['in_dashboard'] ? 0 : 1, 'ag' => $s['agent'],
                'c' => array_map(fn ($c, $i) => $i > $last ? null : $c / 100, $s['shop'], array_keys($s['shop'])),
                'S' => $s['pieces']['S'], 'L' => $s['pieces']['L'], 'G' => $s['pieces']['G'], 'A' => $s['pieces']['A'],
                'u' => ['L' => $u['L'] ?? 85, 'G' => $u['G'] ?? 80, 'A' => $u['A'] ?? 150, 'R' => $u['R'] ?? 0]];
        }

        return [
            'mesi' => $h['months'],
            'src' => array_map(fn ($i) => $i > $h['last_invite'] ? 'rep' : 'inv', array_keys($h['months'])),
            'lastInv' => $last,
            'shops' => $shops,
            'partial' => (object) $h['partial'],
            'computed' => $h['last_invite'] >= 0 ? $h['computed_months'] : $h['months'],
        ];
    }

    /**
     * Stato e azione proposta con le regole della pagina del cliente: ultimi 3 mesi di compensi a Effepi contro i 3 precedenti.
     *
     * @param  array<int, int>  $master  compensi a Effepi per mese (centesimi)
     * @param  array<int, int>  $shop  compensi al negozio per mese
     * @param  array<int, string>  $months
     * @param  array{code_date?: ?string, in_dashboard?: bool, reversals?: int, products?: array, note?: ?string}  $info
     * @return array{state: string, action: string, last3: int, previous3: int}
     */
    public static function state(array $master, array $shop, array $months, array $info): array
    {
        $n = count($months);
        $last3 = (int) array_sum(array_slice($master, -3));
        $previous3 = $n > 3 ? (int) array_sum(array_slice($master, max(0, $n - 6), min(3, $n - 3))) : 0;
        $positive = array_keys(array_filter($master, fn ($c) => $c > 0));
        $produced = array_filter($master, fn ($c) => $c !== 0) !== [];

        // Codice attivo dal; se non c'è, vale il primo mese con compensi quando lo storico inizia prima.
        $start = ! empty($info['code_date']) ? substr($info['code_date'], 0, 7) : ($positive && $positive[0] > 0 ? $months[$positive[0]] : null);
        $age = $start && $n ? (int) Carbon::parse($start.'-01')->diffInMonths(Carbon::parse($months[$n - 1].'-01'), false) + 1 : null;
        $new = $age !== null && $age <= self::NEW_MONTHS;

        $state = match (true) {
            ! $produced => ! empty($info['code_date']) && $age <= self::START_MONTHS ? 'Nuovo – non ancora partito' : 'Mai prodotto',
            $last3 <= 0 => 'Fermo',
            $new => 'Nuovo – in avvio',
            $previous3 <= 0 => 'Ripartito',
            $last3 / $previous3 - 1 > self::TREND => 'In crescita',
            $last3 / $previous3 - 1 < -self::TREND => 'In calo',
            default => 'Stabile',
        };

        $paidWithoutMaster = ! $produced && array_filter($shop) !== [];
        $actions = [match (true) {
            $paidWithoutMaster => 'Pagato da Optima come negozio ma senza compensi a Effepi: verificare a chi è agganciato',
            $state === 'Fermo' && ! ($info['in_dashboard'] ?? true) => 'Non più in cruscotto: verificare se cessato o da riattivare',
            $state === 'Fermo' => 'Fermo da '.($positive ? Carbon::parse($months[end($positive)].'-01')->translatedFormat('F Y') : 'sempre').': contatto/visita di riattivazione',
            $state === 'Mai prodotto' => 'Mai prodotto in '.$n.' mesi: visita di attivazione o chiusura',
            $state === 'Nuovo – non ancora partito' => 'Nuovo: accompagnarlo ai primi contratti',
            $state === 'Nuovo – in avvio' => 'Nuovo: seguire la crescita',
            $state === 'Ripartito' => 'Ripartito: seguire da vicino',
            $state === 'In crescita' => 'In crescita: consolidare, valutare obiettivi più alti',
            $state === 'In calo' => 'Produzione in calo: visita per capire cause',
            default => null,
        }];
        if ($last3 > 0 && self::onlySim($info['products'] ?? [])) {
            $actions[] = 'Solo SIM: proporre Energia/Gas/Fibra';
        }
        if (($info['reversals'] ?? 0) >= self::REVERSALS) {
            $actions[] = $info['reversals'].' storni: controllare qualità contratti';
        }
        if (! empty($info['note'])) {
            $actions[] = 'Nota interna: '.$info['note'];
        }

        return ['state' => $state, 'action' => implode('; ', array_filter($actions)) ?: 'Mantenere', 'last3' => $last3, 'previous3' => $previous3];
    }

    private static function onlySim(array $products): bool
    {
        $sim = $other = 0;
        foreach ($products as $key => $v) {
            match (explode('|', $key)[0]) {
                'mobile' => $sim += $v[1],
                'energia', 'gas', 'fibra' => $other += $v[1],
                default => null,
            };
        }

        return $sim > 0 && $other / ($sim + $other) < self::ONLY_SIM_SHARE;
    }

    private static function euros(array $cents, bool $sort = false): array
    {
        if ($sort) {
            ksort($cents);
        }

        return array_map(fn ($c) => $c / 100, array_values($cents));
    }
}
