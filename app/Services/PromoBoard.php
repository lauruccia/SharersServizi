<?php

namespace App\Services;

use App\Models\Dealer;
use App\Models\Promo;
use App\Models\User;
use App\Support\PromoAudience;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;

/** Promo in corso viste da un utente: solo quelle riservate a lui o a tutti. Unico punto da cui passano pagine, conteggi e ordini. */
class PromoBoard
{
    public const SORTS = ['scadenza' => 'In scadenza', 'nuove' => 'Ultime arrivate', 'prezzo' => 'Prezzo più basso', 'prezzo-alto' => 'Prezzo più alto'];

    public const PER_PAGE = 24;

    private ?Collection $followed = null;

    private function __construct(private readonly User $user) {}

    public static function for(User $user): self
    {
        return new self($user);
    }

    /** @return Collection<int, Promo> */
    public function visible(): Collection
    {
        return Promo::query()->active()->orderBy('ends_at')->orderBy('id')->get()
            ->filter(fn (Promo $p) => PromoAudience::matchesUser($p->audience, $this->user, fn () => $this->followed()))->values();
    }

    /** Promo che l'utente può ordinare per quel dealer (anche per sé). */
    public function orderable(?Dealer $dealer): Collection
    {
        return Promo::query()->active()->orderBy('ends_at')->orderBy('id')->get()
            ->filter(fn (Promo $p) => $dealer !== null
                && ($this->user->isBackOffice() || PromoAudience::allowsRole($p->audience, $this->user->role))
                && PromoAudience::matchesDealer($p->audience, $dealer))->values();
    }

    /** Dealer dell'agente o del capoarea per cui vale la promo; per il dealer, lui stesso. */
    public function dealersFor(Promo $promo): Collection
    {
        return $this->followed()->filter(fn (Dealer $d) => PromoAudience::matchesDealer($promo->audience, $d))->values();
    }

    /** Dati di partials/tab-promo: ricerca, categoria, ordinamento e pagine. */
    public function page(Request $request): array
    {
        $all = $this->visible();
        $q = trim(is_string($request->query('q')) ? $request->query('q') : '');
        $category = is_string($request->query('categoria')) ? $request->query('categoria') : '';
        $sort = is_string($request->query('ordina')) && isset(self::SORTS[$request->query('ordina')]) ? $request->query('ordina') : 'scadenza';

        $found = $all->filter(fn (Promo $p) => $p->matchesText($q));
        $counts = $found->countBy(fn (Promo $p) => $p->category ?: '')->sortKeys();
        $list = self::sort($category === '' ? $found : $found->where('category', $category), $sort);
        $page = LengthAwarePaginator::resolveCurrentPage();

        return [
            'promos' => (new LengthAwarePaginator($list->forPage($page, self::PER_PAGE)->values(), $list->count(), self::PER_PAGE, $page, ['path' => $request->url()]))->withQueryString(),
            'promoBoard' => $this,
            'promoTotal' => $all->count(),
            'promoFound' => $found->count(),
            'promoCategories' => $counts->forget(''),
            'promoFilters' => ['q' => $q, 'categoria' => $category, 'ordina' => $sort],
        ];
    }

    public static function sort(Collection $promos, string $sort): Collection
    {
        return (match ($sort) {
            'nuove' => $promos->sortByDesc(fn (Promo $p) => [$p->starts_at, $p->id]),
            'prezzo' => $promos->sortBy(fn (Promo $p) => (float) $p->price),
            'prezzo-alto' => $promos->sortByDesc(fn (Promo $p) => (float) $p->price),
            default => $promos->sortBy('ends_at'),
        })->values();
    }

    private function followed(): Collection
    {
        return $this->followed ??= match ($this->user->role) {
            User::ROLE_AGENT => Dealer::query()->followedBy($this->user->agent)->with(PromoAudience::DEALER_WITH)->orderBy('business_name')->get(),
            User::ROLE_AREA_HEAD => Dealer::query()->followedByAreaHead($this->user->areaHead)->with(PromoAudience::DEALER_WITH)->orderBy('business_name')->get(),
            User::ROLE_DEALER => collect([$this->user->dealer])->filter(),
            default => collect(),
        };
    }
}
