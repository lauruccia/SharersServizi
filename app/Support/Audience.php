<?php

namespace App\Support;

use App\Models\Agent;
use App\Models\Area;
use App\Models\AreaHead;
use App\Models\Dealer;

/**
 * A chi si rivolge qualcosa (piano compensi, extra gara): tutti, regioni, aree, capoarea, agenti, dealer.
 * Un dealer rientra se è nella regione/area, se è di quell'agente o di un agente di quel capoarea, o se è scelto lui.
 */
class Audience
{
    public const SCOPES = ['region' => 'Regioni', 'area' => 'Aree', 'area_head' => 'Capoarea (tutti i dealer dei suoi agenti)', 'agent' => 'Agenti (tutti i loro dealer)', 'dealer' => 'Dealer'];

    /** Specificità di una regola per il dealer (0 = non rientra): dealer 6 > agente 5 > capoarea 4 > area 3 > regione 2 > tutti 1. */
    public static function dealerLevel(string $scope, mixed $id, ?string $value, ?Dealer $dealer): int
    {
        $hit = match ($scope) {
            'all' => true,
            'dealer' => $dealer !== null && (int) $id === $dealer->id,
            'agent' => $dealer?->agent_id !== null && (int) $id === (int) $dealer?->agent_id,
            'area_head' => $dealer?->agent?->area_head_id !== null && (int) $id === (int) $dealer?->agent?->area_head_id,
            'area' => $dealer?->area_id !== null && (int) $id === (int) $dealer?->area_id,
            'region' => $dealer !== null && self::sameText($value, $dealer->region),
            default => false,
        };

        return $hit ? (['all' => 1, 'region' => 2, 'area' => 3, 'area_head' => 4, 'agent' => 5, 'dealer' => 6][$scope] ?? 0) : 0;
    }

    /** Il dealer rientra in almeno una delle regole [{scope, id, value}]? Nessuna regola = tutti. */
    public static function includesDealer(?array $rules, Dealer $dealer): bool
    {
        if (! $rules) {
            return true;
        }
        $dealer->loadMissing('agent');
        foreach ($rules as $r) {
            if (self::dealerLevel((string) ($r['scope'] ?? ''), $r['id'] ?? null, $r['value'] ?? null, $dealer) > 0) {
                return true;
            }
        }

        return false;
    }

    /** Regole dal form: assign[all], assign[region][], assign[area][], ... Vuoto = tutti. */
    public static function fromInput(array $assign): array
    {
        if (! empty($assign['all'])) {
            return [];
        }
        $rules = [];
        foreach (array_keys(self::SCOPES) as $scope) {
            foreach ((array) ($assign[$scope] ?? []) as $v) {
                if ($v !== null && $v !== '') {
                    $rules[] = $scope === 'region' ? ['scope' => 'region', 'value' => mb_substr((string) $v, 0, 60)] : ['scope' => $scope, 'id' => (int) $v];
                }
            }
        }

        return $rules;
    }

    /** Valori per i menu di scelta del form. */
    public static function choices(): array
    {
        return [
            'region' => collect(config('effepi.regions', []))->merge(Dealer::query()->whereNotNull('region')->distinct()->pluck('region'))
                ->merge(Agent::query()->whereNotNull('region')->distinct()->pluck('region'))
                ->map(fn ($r) => trim((string) $r))->filter()->unique(fn ($r) => mb_strtolower($r))->sort()->values()->mapWithKeys(fn ($r) => [$r => $r])->all(),
            'area' => Area::query()->orderBy('name')->pluck('name', 'id')->all(),
            'area_head' => AreaHead::query()->with('user')->get()->mapWithKeys(fn ($a) => [$a->id => $a->user->name ?? 'Capoarea #'.$a->id])->sort()->all(),
            'agent' => Agent::query()->with('user')->get()->mapWithKeys(fn ($a) => [$a->id => $a->user->name ?? 'Agente #'.$a->id])->sort()->all(),
            'dealer' => Dealer::query()->orderBy('business_name')->pluck('business_name', 'id')->all(),
        ];
    }

    /** Descrizione breve delle regole, per le pagine. */
    public static function label(?array $rules): string
    {
        if (! $rules) {
            return 'Tutti i dealer';
        }
        $c = self::choices();
        $names = ['region' => 'Regione', 'area' => 'Area', 'area_head' => 'Capoarea', 'agent' => 'Agente', 'dealer' => 'Dealer'];

        return collect($rules)->map(fn ($r) => ($names[$r['scope']] ?? $r['scope']).': '.($r['scope'] === 'region' ? $r['value'] : ($c[$r['scope']][$r['id']] ?? '(eliminato)')))->join(', ');
    }

    private static function sameText(?string $a, ?string $b): bool
    {
        return $a !== null && $b !== null && trim($a) !== '' && mb_strtolower(trim($a)) === mb_strtolower(trim($b));
    }
}
