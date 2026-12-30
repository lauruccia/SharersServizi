<?php

namespace App\Support;

use App\Models\Agent;
use App\Models\Area;
use App\Models\BusinessLine;
use App\Models\Dealer;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;

/** Filtri dei dealer nella pagina Rete e nell'esportazione delle anagrafiche: linea di business, agente, regione, area, testo. */
class DealerFilters
{
    /** Voci fisse del filtro: le tre linee e «SIM», che raccoglie Optima e altri operatori (risposta di Laura del 30/12/2026). */
    public const LINES = ['optima' => 'Optima', 'sharers' => 'Sharers', 'operators' => 'Altri operatori', 'sim' => 'SIM (Optima e altri operatori)'];

    public const NONE = 'nessuno';

    private function __construct(
        public readonly string $q,
        public readonly ?string $line,
        public readonly ?string $agent,
        public readonly ?string $region,
        public readonly ?string $area,
    ) {}

    /** @return array<string, string> tutte le voci del filtro: quelle fisse e le linee aggiunte dal back office */
    public static function lines(): array
    {
        return self::LINES + BusinessLine::options();
    }

    /** I valori non riconosciuti si ignorano: un link vecchio mostra tutti i dealer invece di dare errore. */
    public static function from(Request $request): self
    {
        $text = fn (string $key) => is_string($v = $request->query($key)) ? trim($v) : '';
        $id = fn (string $v) => $v === self::NONE || ctype_digit($v) ? $v : null;
        $region = $text('regione');

        return new self($text('q'), isset(self::lines()[$text('linea')]) ? $text('linea') : null, $id($text('agente')),
            $region === self::NONE ? $region : Region::clean($region), $id($text('area')));
    }

    public function active(): bool
    {
        return $this->query() !== [];
    }

    /** Parametri dell'indirizzo, per i link che conservano i filtri. */
    public function query(array $over = []): array
    {
        return array_filter([...['linea' => $this->line, 'agente' => $this->agent, 'regione' => $this->region, 'area' => $this->area, 'q' => $this->q], ...$over],
            fn ($v) => $v !== null && $v !== '');
    }

    /** @param bool $withLine false per contare i dealer di ogni linea a parità di altri filtri */
    public function apply(Builder $query, bool $withLine = true): Builder
    {
        $none = self::NONE;

        return $query
            ->when($this->q !== '', fn ($x) => $x->where(fn ($w) => $w->where('business_name', 'like', "%{$this->q}%")->orWhere('external_code', 'like', "%{$this->q}%")))
            ->when($withLine && $this->line, fn ($x) => $x->onLine($this->line))
            ->when($this->agent, fn ($x) => $x->followedOnLine($this->agent === $none ? null : (int) $this->agent, $this->line))
            ->when($this->region === $none, fn ($x) => $x->where(fn ($w) => $w->whereNull('region')->orWhere('region', '')))
            ->when($this->region && $this->region !== $none, fn ($x) => $x->whereIn('region', $this->regionSpellings()))
            ->when($this->area === $none, fn ($x) => $x->whereNull('area_id'))
            ->when($this->area && $this->area !== $none, fn ($x) => $x->where('area_id', (int) $this->area));
    }

    /** Dealer per linea ("" = tutti), a parità di altri filtri. */
    public function lineCounts(): array
    {
        $counts = ['' => $this->apply(Dealer::query(), false)->count()];
        foreach (array_keys(self::lines()) as $line) {
            $counts[$line] = (new self($this->q, $line, $this->agent, $this->region, $this->area))->apply(Dealer::query())->count();
        }

        return $counts;
    }

    /** Voci dei menu a tendina. */
    public static function options(): array
    {
        return [
            'agents' => Agent::query()->with('user')->get()->sortBy('user.name')->mapWithKeys(fn (Agent $a) => [$a->id => $a->user->name])->all(),
            'regions' => Dealer::query()->whereNotNull('region')->distinct()->pluck('region')->map(fn ($r) => Region::clean($r))->filter()->unique()->sort()->values()->all(),
            'areas' => Area::query()->orderBy('name')->pluck('name', 'id')->all(),
        ];
    }

    /** La stessa regione scritta in modi diversi ("lazio", "LAZIO "). */
    private function regionSpellings(): array
    {
        return Dealer::query()->whereNotNull('region')->distinct()->pluck('region')->filter(fn ($r) => Region::clean($r) === $this->region)
            ->push($this->region)->unique()->values()->all();
    }
}
