<?php

namespace App\Services;

use App\Models\Dealer;
use App\Models\HistoryMonth;
use App\Models\HistoryShop;
use App\Models\HistoryTotal;
use App\Models\MasterInvoiceImport;
use App\Models\MasterInvoiceRow;
use App\Models\OptimaDealerInvite;
use App\Models\ProductionRow;
use App\Models\User;
use App\Support\Region;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Storia mensile dei negozi per le pagine "Analisi portafoglio" e "Analisi punto vendita" (dashboard HTML del cliente, 23/12/2026).
 *
 * Fino all'ultimo mese dello storico (tabelle history_*) valgono i dati del cliente. Dal mese dopo valgono i dati del portale:
 * - compenso a Effepi e pezzi: inviti Optima → Effepi caricati (mese dell'invito, storni in negativo);
 * - compenso al negozio: invito Optima al dealer se è stato caricato, altrimenti il calcolo del portale;
 * - mesi senza invito a Effepi: pezzi dal ReportDealer, compensi "in attesa".
 *
 * Ogni utente vede solo i negozi abbinati ai dealer che può vedere; i negozi dello storico non abbinati li vede solo il back office.
 */
class PortfolioHistory
{
    /** Linee: lettera usata nelle pagine => [service_type, prodotto]. */
    public const LINES = ['S' => ['sim', 'mobile'], 'L' => ['luce', 'energia'], 'G' => ['gas', 'gas'], 'A' => ['fibra', 'fibra']];

    public const PRODUCTS = ['mobile' => 'Mobile', 'energia' => 'Energia', 'gas' => 'Gas', 'fibra' => 'ADSL/Fibra', 'servizi' => 'Servizi (H24/Tutela)'];

    public const UNASSIGNED = 'Da attribuire';

    /** Punti dell'analisi del punto vendita: energy, fibra, SIM. */
    public const POINTS = ['energy' => 5, 'fibra' => 3, 'sim' => 1];

    /** Al massimo tre anni di mesi nelle pagine. */
    private const MAX_MONTHS = 36;

    public function __construct(private readonly ProductionReport $report) {}

    /**
     * @return array{months: array<int, string>, last_invite: int, history_end: ?string, shops: Collection, bonus: array<int, int>, withholding: array<string, int>, averages: Collection, product_months: array, computed_months: array<int, string>, partial: array<string, string>}
     */
    public function load(User $user): array
    {
        $staff = $user->isBackOffice();
        if ($staff) {
            $this->linkByName();
        }
        $historyEnd = ($end = HistoryMonth::query()->max('month')) ? substr((string) $end, 0, 7) : null;
        [$months, $lastInvite] = $this->months($user, $historyEnd);
        $index = array_flip($months);
        $n = count($months);

        $shops = $this->historyShops($user, $index, $n);
        $byDealer = $shops->filter(fn ($s) => $s['dealer_id'])->mapWithKeys(fn ($s, $k) => [$s['dealer_id'] => $k])->all();
        $byName = $shops->mapWithKeys(fn ($s, $k) => [OperatorContractImporter::key($s['name']) => $k])->all();
        // Regione → portafoglio, come lo divide il cliente (la Campania sta con il Lazio).
        $portfolioOf = $shops->filter(fn ($s) => $s['region'] && $s['portfolio'])->groupBy('region')
            ->map(fn (Collection $g) => $g->countBy('portfolio')->sortDesc()->keys()->first())->all();

        $bonus = array_fill(0, $n, 0);
        $productMonths = [];
        if ($staff) {
            foreach (HistoryTotal::query()->whereNotNull('month')->whereIn('kind', ['bonus', 'product'])->get() as $t) {
                $m = $t->month->format('Y-m');
                if (! isset($index[$m])) {
                    continue;
                }
                if ($t->kind === 'bonus') {
                    $bonus[$index[$m]] += $t->cents;
                } else {
                    $this->addProduct($productMonths, $t->portfolio, $t->product, $t->segment, $m, $t->pieces, $t->cents);
                }
            }
        }

        // Dealer del portale non ancora nello storico.
        $dealers = Dealer::query()->visibleTo($user)->with('agent.user')->get()->keyBy('id');
        $addDealer = function (Dealer $d) use (&$shops, &$byDealer, $n, $portfolioOf) {
            if (! isset($byDealer[$d->id])) {
                $region = Region::normalize($d->region);
                $shops->push(['dealer_id' => $d->id, 'name' => $d->business_name, 'region' => $region,
                    'portfolio' => $region ? ($portfolioOf[$region] ?? $region) : self::UNASSIGNED,
                    'city' => $d->municipality, 'agent' => $d->agent?->user?->name,
                    'phone' => $d->phone] + $this->blank($n));
                $byDealer[$d->id] = $shops->count() - 1;
            }

            return $byDealer[$d->id];
        };

        $liveFrom = $historyEnd ? Carbon::parse($historyEnd.'-01')->addMonth() : ($n ? Carbon::parse($months[0].'-01') : null);
        $live = $n ? array_slice($months, $historyEnd ? (($index[$historyEnd] ?? -1) + 1) : 0) : [];

        if ($live && $staff) {
            $rows = MasterInvoiceRow::query()->join('master_invoice_imports as i', 'i.id', '=', 'master_invoice_rows.master_invoice_import_id')
                ->where('i.month', '>=', $liveFrom->toDateString())
                ->get(['master_invoice_rows.dealer_id', 'master_invoice_rows.dealer_name', 'master_invoice_rows.service_type', 'master_invoice_rows.is_consumer',
                    'master_invoice_rows.sims', 'master_invoice_rows.amount_cents', DB::raw('i.month as invite_month')]);
            foreach ($rows as $r) {
                $m = substr((string) $r->invite_month, 0, 7);
                if (! isset($index[$m])) {
                    continue;
                }
                $i = $index[$m];
                $dealer = $r->dealer_id ? $dealers->get($r->dealer_id) : null;
                if (! $dealer && $r->dealer_name === 'Senza dealer') {
                    $bonus[$i] += $r->amount_cents; // bonus di Optima a Effepi, senza negozio

                    continue;
                }
                $nameKey = OperatorContractImporter::key($r->dealer_name);
                $k = $dealer ? $addDealer($dealer) : ($byName[$nameKey] ?? null);
                if ($k === null) {
                    $shops->push(['name' => $r->dealer_name, 'portfolio' => self::UNASSIGNED] + $this->blank($n));
                    $k = $byName[$nameKey] = $shops->count() - 1;
                }
                $shop = $shops[$k];
                [$line, $product] = self::lineOf($r->service_type);
                $pieces = ($r->amount_cents < 0 ? -1 : 1) * ($line === 'S' ? max(1, (int) $r->sims) : 1);
                $shop['master'][$i] += $r->amount_cents;
                $shop['reversals'] += $r->amount_cents < 0 ? 1 : 0;
                if ($line) {
                    $shop['pieces'][$line][$i] += $pieces;
                    $shop['cents'][$line][$i] += $r->amount_cents;
                }
                $segment = $r->is_consumer ? 'c' : 'b';
                $sum = $shop['products'][$product.'|'.$segment] ?? [0, 0];
                $shop['products'][$product.'|'.$segment] = [$sum[0] + $pieces, $sum[1] + $r->amount_cents];
                $this->addProduct($productMonths, $shop['portfolio'], $product, $segment, $m, $pieces, $r->amount_cents);
                $shops[$k] = $shop;
            }
        } elseif ($live) {
            // Agenti e capoarea: solo i pezzi, mai gli importi pagati a Effepi.
            $rows = MasterInvoiceRow::query()->join('master_invoice_imports as i', 'i.id', '=', 'master_invoice_rows.master_invoice_import_id')
                ->where('i.month', '>=', $liveFrom->toDateString())->whereIn('master_invoice_rows.dealer_id', $dealers->keys())
                ->get(['master_invoice_rows.dealer_id', 'master_invoice_rows.service_type', 'master_invoice_rows.sims', 'master_invoice_rows.amount_cents', DB::raw('i.month as invite_month')]);
            foreach ($rows as $r) {
                $i = $index[substr((string) $r->invite_month, 0, 7)] ?? null;
                [$line] = self::lineOf($r->service_type);
                if ($i === null || ! $line) {
                    continue;
                }
                $k = $addDealer($dealers[$r->dealer_id]);
                $shop = $shops[$k];
                $shop['pieces'][$line][$i] += ($r->amount_cents < 0 ? -1 : 1) * ($line === 'S' ? max(1, (int) $r->sims) : 1);
                $shops[$k] = $shop;
            }
        }

        // Compensi ai negozi e pezzi dei mesi senza invito.
        $computed = [];
        if ($live) {
            $lines = $this->report->build($user, new DateRange('custom', $liveFrom->copy(), now()->endOfMonth()->startOfDay(), []));
            foreach ($lines as $line) {
                foreach ($line['months'] as $m => $res) {
                    $i = $index[$m] ?? null;
                    if ($i === null) {
                        continue;
                    }
                    $k = $addDealer($line['dealer']);
                    $shop = $shops[$k];
                    if ($i > $lastInvite) {
                        foreach (self::LINES as $l => [$service]) {
                            $shop['pieces'][$l][$i] += $res['metrics'][$service];
                        }
                    }
                    $shop['shop'][$i] = $res['earnings']['total'];
                    $computed[$m] = true;
                    $shops[$k] = $shop;
                }
            }
            $invites = OptimaDealerInvite::query()->where('month', '>=', $liveFrom->toDateString())->whereIn('dealer_id', $dealers->keys())->get()
                ->groupBy(fn ($v) => $v->dealer_id.'|'.$v->month->format('Y-m'));
            foreach ($invites as $group) {
                $m = $group->first()->month->format('Y-m');
                if (isset($index[$m])) {
                    $k = $addDealer($dealers[$group->first()->dealer_id]);
                    $shop = $shops[$k];
                    $shop['shop'][$index[$m]] = (int) $group->sum('total_cents');
                    $shops[$k] = $shop;
                }
            }
        }
        if ($staff) {
            foreach ($dealers as $d) {
                // Un dealer con lo stesso nome di un negozio dello storico non abbinato non si ripete: si abbina a mano.
                if (! isset($byDealer[$d->id]) && ! isset($byName[OperatorContractImporter::key($d->business_name)])) {
                    $addDealer($d);
                }
            }
        }

        // Il dealer del portale comanda su nome dell'agente e recapiti.
        $shops = $shops->map(function (array $s) use ($dealers) {
            $d = $s['dealer_id'] ? $dealers->get($s['dealer_id']) : null;
            $s['agent'] = $d?->agent?->user?->name ?? $s['agent'];
            $s['region'] = $s['region'] ?? Region::normalize($d?->region);

            return $s;
        });

        $current = now()->format('Y-m');
        $lastSigned = $live ? ProductionRow::query()->where('signed_at', '>=', now()->startOfMonth()->toDateString())->max('signed_at') : null;

        return [
            'months' => $months,
            'last_invite' => $lastInvite,
            'history_end' => $historyEnd,
            'shops' => $shops,
            'bonus' => $bonus,
            'withholding' => $staff ? HistoryTotal::query()->where('kind', 'withholding')->get()->mapWithKeys(fn ($t) => [$t->month->format('Y-m') => $t->cents])->all() : [],
            'averages' => $staff ? HistoryTotal::query()->where('kind', 'average')->get()->keyBy('product') : collect(),
            'product_months' => $productMonths,
            'computed_months' => array_values(array_filter(array_keys($computed), fn ($m) => $index[$m] <= $lastInvite)),
            'partial' => isset($index[$current]) && $index[$current] > $lastInvite && $lastSigned ? [$current => substr((string) $lastSigned, 0, 10)] : [],
        ];
    }

    /** Abbina da solo i negozi dello storico ai dealer con lo stesso nome (solo se il nome è di un dealer solo). */
    public function linkByName(): int
    {
        $shops = HistoryShop::query()->whereNull('dealer_id')->where('link_locked', false)->get(['id', 'name']);
        if ($shops->isEmpty()) {
            return 0;
        }
        $taken = HistoryShop::query()->whereNotNull('dealer_id')->pluck('dealer_id')->flip();
        $dealers = Dealer::query()->get(['id', 'business_name'])->reject(fn ($d) => $taken->has($d->id))
            ->groupBy(fn ($d) => OperatorContractImporter::key($d->business_name))->filter(fn ($g, $key) => $key !== '' && $g->count() === 1);
        $linked = 0;
        foreach ($shops->groupBy(fn ($s) => OperatorContractImporter::key($s->name)) as $key => $group) {
            if ($group->count() === 1 && $dealers->has($key)) {
                HistoryShop::query()->whereKey($group->first()->id)->update(['dealer_id' => $dealers[$key]->first()->id]);
                $linked++;
            }
        }

        return $linked;
    }

    /** Mesi della pagina, in fila senza buchi, e indice dell'ultimo mese con invito Optima (-1 = nessuno). @return array{0: array<int, string>, 1: int} */
    private function months(User $user, ?string $historyEnd): array
    {
        $historyStart = ($s = HistoryMonth::query()->min('month')) ? substr((string) $s, 0, 7) : null;
        $invite = substr((string) MasterInvoiceImport::query()->max('month'), 0, 7) ?: null;
        $visible = Dealer::query()->visibleTo($user)->select('id');
        $signed = ProductionRow::query()->whereIn('dealer_id', $visible);
        $first = collect([$historyStart, $historyStart ? null : (substr((string) MasterInvoiceImport::query()->min('month'), 0, 7) ?: null),
            $historyStart ? null : (substr((string) (clone $signed)->min('signed_month'), 0, 7) ?: null)])->filter()->min();
        if (! $first) {
            return [[], -1];
        }
        $lastInvite = max((string) $historyEnd, (string) $invite);
        $last = min(now()->format('Y-m'), max($lastInvite, substr((string) (clone $signed)->max('signed_month'), 0, 7)));
        $last = max($last, $lastInvite);

        $months = [];
        for ($m = Carbon::parse($first.'-01'); $m->format('Y-m') <= $last; $m->addMonth()) {
            $months[] = $m->format('Y-m');
        }
        $months = array_slice($months, -self::MAX_MONTHS);
        $i = $lastInvite !== '' ? array_search($lastInvite, $months, true) : false;

        return [$months, $i === false ? -1 : $i];
    }

    private function historyShops(User $user, array $index, int $n): Collection
    {
        $query = HistoryShop::query()->with('months')->orderBy('name');
        if (! $user->isBackOffice()) {
            $query->whereIn('dealer_id', Dealer::query()->visibleTo($user)->select('id'));
        }

        $staff = $user->isBackOffice();

        return $query->get()->map(function (HistoryShop $h) use ($index, $n, $staff) {
            $s = ['history_id' => $h->id, 'dealer_id' => $h->dealer_id, 'name' => $h->name, 'portfolio' => $h->portfolio ?: self::UNASSIGNED, 'region' => $h->region,
                'city' => $h->city, 'province' => $h->province, 'code_date' => $h->code_date?->toDateString(), 'in_dashboard' => $h->in_dashboard, 'agent' => $h->agent_name,
                'referent' => $h->referent, 'phone' => $h->phone, 'note' => $h->note, 'reversals' => $h->reversals, 'products' => $h->products ?? [], 'units' => $h->unit_prices ?? []] + $this->blank($n);
            foreach ($h->months as $m) {
                $i = $index[$m->month->format('Y-m')] ?? null;
                if ($i === null) {
                    continue;
                }
                $s['master'][$i] = $staff ? $m->master_cents : 0;
                $s['shop'][$i] = $m->shop_cents;
                foreach (self::LINES as $l => [$service]) {
                    $s['pieces'][$l][$i] = $m->{$service};
                    $s['cents'][$l][$i] = $staff ? $m->{$service.'_cents'} : 0;
                }
            }

            // Compensi a Effepi e note interne restano al back office.
            return $staff ? $s : ['products' => [], 'note' => null] + $s;
        })->values();
    }

    private function blank(int $n): array
    {
        $zero = array_fill(0, $n, 0);
        $lines = array_fill_keys(array_keys(self::LINES), $zero);

        return ['history_id' => null, 'dealer_id' => null, 'region' => null, 'city' => null, 'province' => null, 'code_date' => null, 'in_dashboard' => true, 'agent' => null,
            'referent' => null, 'phone' => null, 'note' => null, 'reversals' => 0, 'products' => [], 'units' => [], 'master' => $zero, 'shop' => $zero, 'pieces' => $lines, 'cents' => $lines];
    }

    private function addProduct(array &$months, ?string $portfolio, ?string $product, ?string $segment, string $month, int $pieces, int $cents): void
    {
        $cell = &$months[$portfolio ?: self::UNASSIGNED][$product][$segment === 'b' ? 'b' : 'c'][$month];
        $cell = [($cell[0] ?? 0) + $pieces, ($cell[1] ?? 0) + $cents];
    }

    /** @return array{0: ?string, 1: string} lettera della linea (null = servizi) e prodotto */
    private static function lineOf(?string $service): array
    {
        foreach (self::LINES as $letter => [$type, $product]) {
            if ($type === $service) {
                return [$letter, $product];
            }
        }

        return [null, 'servizi'];
    }
}
