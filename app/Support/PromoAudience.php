<?php

namespace App\Support;

use App\Models\Agent;
use App\Models\AreaHead;
use App\Models\BusinessLine;
use App\Models\Dealer;
use App\Models\User;
use Illuminate\Support\Collection;

/**
 * Destinatari di una promo (30/12/2026), salvati in promos.audience; null = tutti.
 *
 *   roles  chi la vede: dealer, agent, capoarea (vuoto = tutti e tre)
 *   store  'yes' solo i dealer con lo store Sharers, 'no' solo quelli senza
 *   lines  linee di business: basta averne una
 *   rules  regioni, aree, capoarea, agenti, dealer (come le gare): basta rientrare in una
 *
 * store, lines e rules scelgono i DEALER e si sommano (devono valere tutti). Agenti e capoarea vedono la promo
 * se almeno un loro dealer rientra, oppure se sono stati scelti per nome. Per aggiungere un criterio nuovo:
 * clean(), matchesDealer(), label() e il modulo manager/partials/promo-audience.
 */
class PromoAudience
{
    public const ROLES = [User::ROLE_DEALER => 'Dealer', User::ROLE_AGENT => 'Agenti', User::ROLE_AREA_HEAD => 'Capoarea'];

    public const STORE = ['yes' => 'Solo chi ha lo store Sharers', 'no' => 'Solo chi non ha lo store Sharers'];

    /** Relazioni da caricare sui dealer prima di matchesDealer(), per non fare una query a dealer. */
    public const DEALER_WITH = ['agent', 'productsAgent', 'customLines'];

    /** Dal modulo: audience[roles][], audience[scope] = all|some, audience[store], audience[lines][], audience[assign][region][]... */
    public static function fromInput(array $in): ?array
    {
        $roles = array_values(array_intersect(array_keys(self::ROLES), (array) ($in['roles'] ?? [])));
        $out = ['roles' => count($roles) === count(self::ROLES) ? [] : $roles];
        if (($in['scope'] ?? 'all') === 'some') {
            $out['store'] = array_key_exists((string) ($in['store'] ?? ''), self::STORE) ? $in['store'] : null;
            $out['lines'] = array_values(array_intersect(array_keys(BusinessLine::options()), (array) ($in['lines'] ?? [])));
            $assign = (array) ($in['assign'] ?? []);
            unset($assign['all']); // "tutti" qui è audience[scope], non una regola
            $out['rules'] = Audience::fromInput($assign);
        }

        return array_filter($out) ?: null;
    }

    /** C'è almeno una condizione sui dealer (non solo sul ruolo)? */
    public static function limitsDealers(?array $a): bool
    {
        return ! empty($a['store']) || ! empty($a['lines']) || ! empty($a['rules']);
    }

    public static function allowsRole(?array $a, string $role): bool
    {
        return empty($a['roles']) || in_array($role, $a['roles'], true);
    }

    /** Il dealer rientra? Non guarda chi la vede: una promo solo per agenti vale per i dealer per cui l'agente ordina. */
    public static function matchesDealer(?array $a, Dealer $dealer): bool
    {
        if (! empty($a['store']) && ($a['store'] === 'yes') !== (bool) $dealer->has_sharers_store) {
            return false;
        }
        if (! empty($a['lines']) && ! array_intersect($a['lines'], array_keys($dealer->businessLines()))) {
            return false;
        }

        return empty($a['rules']) || collect($a['rules'])->contains(fn ($r) => self::ruleHits((array) $r, $dealer));
    }

    /**
     * L'utente vede la promo?
     *
     * @param  callable(): Collection<int, Dealer>  $followed  dealer di agente e capoarea, letti solo se servono
     */
    public static function matchesUser(?array $a, User $user, callable $followed): bool
    {
        if ($user->isBackOffice()) {
            return true;
        }
        if (! array_key_exists($user->role, self::ROLES) || ! self::allowsRole($a, $user->role)) {
            return false;
        }
        if ($user->role === User::ROLE_DEALER) {
            return $user->dealer !== null && self::matchesDealer($a, $user->dealer);
        }
        if (! self::limitsDealers($a) || $followed()->contains(fn (Dealer $d) => self::matchesDealer($a, $d))) {
            return true;
        }

        return self::namesStaff($a, $user->role === User::ROLE_AGENT ? $user->agent : null, $user->role === User::ROLE_AREA_HEAD ? $user->areaHead : null);
    }

    /** Agente o capoarea scelto per nome, anche se non ha ancora dealer. Con store o linee serve comunque un dealer che rientra. */
    private static function namesStaff(?array $a, ?Agent $agent, ?AreaHead $head): bool
    {
        if (! empty($a['store']) || ! empty($a['lines'])) {
            return false;
        }
        $headId = $head?->id ?? $agent?->area_head_id;

        return collect($a['rules'] ?? [])->contains(fn ($r) => match ($r['scope'] ?? '') {
            'agent' => $agent !== null && (int) ($r['id'] ?? 0) === $agent->id,
            'area_head' => $headId !== null && (int) ($r['id'] ?? 0) === (int) $headId,
            default => false,
        });
    }

    /** Agenti e capoarea contano sia per Optima sia per gli altri prodotti (il dealer può avere due agenti). */
    private static function ruleHits(array $rule, Dealer $dealer): bool
    {
        $id = (int) ($rule['id'] ?? 0);

        return match ($rule['scope'] ?? '') {
            'agent' => in_array($id, self::agentIds($dealer), true),
            'area_head' => collect([$dealer->agent, $dealer->agentForProducts()])->contains(fn (?Agent $g) => $g?->area_head_id !== null && (int) $g->area_head_id === $id),
            'all' => false,
            default => Audience::dealerLevel((string) ($rule['scope'] ?? ''), $id, $rule['value'] ?? null, $dealer) > 0,
        };
    }

    /** @return list<int> */
    private static function agentIds(Dealer $dealer): array
    {
        return array_values(array_unique(array_map('intval', array_filter([$dealer->agent_id, $dealer->productsAgentId()]))));
    }

    /**
     * Quante persone raggiunge: per l'anteprima e per la tabella.
     *
     * @param  Collection<int, Dealer>  $dealers  tutti, con DEALER_WITH
     * @param  Collection<int, Agent>  $agents
     * @param  Collection<int, AreaHead>  $heads
     * @return array{eligible: int, dealer: int, agent: int, capoarea: int, names: list<string>}
     */
    public static function reach(?array $a, Collection $dealers, Collection $agents, Collection $heads): array
    {
        $eligible = $dealers->filter(fn (Dealer $d) => self::matchesDealer($a, $d));
        if (self::limitsDealers($a)) {
            $agentIds = $eligible->flatMap(fn (Dealer $d) => self::agentIds($d))->unique()->flip();
            $headIds = $agents->filter(fn (Agent $g) => $agentIds->has($g->id))->pluck('area_head_id')->filter()->flip();
            $agents = $agents->filter(fn (Agent $g) => $agentIds->has($g->id) || self::namesStaff($a, $g, null));
            $heads = $heads->filter(fn (AreaHead $h) => $headIds->has($h->id) || self::namesStaff($a, null, $h));
        }

        return [
            'eligible' => $eligible->count(),
            'dealer' => self::allowsRole($a, User::ROLE_DEALER) ? $eligible->count() : 0,
            'agent' => self::allowsRole($a, User::ROLE_AGENT) ? $agents->count() : 0,
            'capoarea' => self::allowsRole($a, User::ROLE_AREA_HEAD) ? $heads->count() : 0,
            'names' => $eligible->sortBy('business_name')->take(5)->pluck('business_name')->values()->all(),
        ];
    }

    public static function reachText(array $reach): string
    {
        $parts = array_filter([
            $reach['dealer'] ? $reach['dealer'].' dealer' : null,
            $reach['agent'] ? $reach['agent'].($reach['agent'] === 1 ? ' agente' : ' agenti') : null,
            $reach['capoarea'] ? $reach['capoarea'].' capoarea' : null,
        ]);

        return $parts ? implode(' · ', $parts) : 'nessuno';
    }

    /**
     * Destinatari in parole, un pezzo per criterio.
     *
     * @param  array  $choices  Audience::choices(), letto una volta sola per tutta la pagina
     * @param  array<string, string>  $lines  BusinessLine::options()
     * @return list<string>
     */
    public static function labels(?array $a, array $choices, array $lines): array
    {
        if (! $a) {
            return ['Tutti'];
        }
        $out = [];
        if (! empty($a['roles'])) {
            $out[] = 'Solo '.implode(' e ', array_map(fn ($r) => mb_strtolower(self::ROLES[$r] ?? $r), $a['roles']));
        }
        if (! empty($a['store'])) {
            $out[] = $a['store'] === 'yes' ? 'Con store' : 'Senza store';
        }
        if (! empty($a['lines'])) {
            $out[] = implode(' o ', array_map(fn ($l) => $lines[$l] ?? '(linea eliminata)', $a['lines']));
        }
        $names = ['region' => ['Regione', 'Regioni'], 'area' => ['Area', 'Aree'], 'area_head' => ['Capoarea', 'Capoarea'], 'agent' => ['Agente', 'Agenti'], 'dealer' => ['Dealer', 'Dealer']];
        foreach (collect($a['rules'] ?? [])->groupBy('scope') as $scope => $rules) {
            $who = $rules->map(fn ($r) => $scope === 'region' ? $r['value'] : ($choices[$scope][$r['id']] ?? '(eliminato)'));
            $out[] = ($names[$scope][$who->count() > 1 ? 1 : 0] ?? $scope).': '.$who->take(3)->implode(', ').($who->count() > 3 ? ' +'.($who->count() - 3) : '');
        }

        return $out;
    }
}
