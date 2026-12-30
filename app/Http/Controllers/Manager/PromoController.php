<?php

namespace App\Http\Controllers\Manager;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\Agent;
use App\Models\AreaHead;
use App\Models\BusinessLine;
use App\Models\Dealer;
use App\Models\Promo;
use App\Models\ShowcaseProduct;
use App\Models\User;
use App\Services\PromoBoard;
use App\Support\Audience;
use App\Support\PromoAudience;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** Promo Dedicate nel back office: tabella con filtri e azioni su più righe, modulo con i destinatari, vetrina Sharers. */
class PromoController extends Controller
{
    /** Quante promo per pagina nella tabella. */
    private const PER_PAGE = 25;

    /** Filtro «Destinatari» della tabella. */
    public const AUDIENCE_FILTERS = [
        'tutti' => 'Per tutti',
        'riservate' => 'Tutte le riservate',
        'dealer' => 'Visibili ai dealer',
        'agent' => 'Visibili agli agenti',
        'capoarea' => 'Visibili ai capoarea',
        'solo-rete' => 'Non visibili ai dealer',
        'store' => 'Solo con store Sharers',
    ];

    public function index(Request $request)
    {
        $text = fn (string $key) => is_string($request->query($key)) ? trim($request->query($key)) : '';
        $state = $text('stato') === 'scadute' ? 'scadute' : 'attive';
        $q = $text('q');
        $category = $text('categoria');
        $audience = array_key_exists($text('destinatari'), self::AUDIENCE_FILTERS) ? $text('destinatari') : '';
        $sort = array_key_exists($text('ordina'), PromoBoard::SORTS) ? $text('ordina') : 'scadenza';

        $all = Promo::query()->get();
        $found = $all->filter(fn (Promo $p) => $p->matchesText($q)
            && ($category === '' || $p->category === $category)
            && $this->hasAudience($p->audience, $audience));
        [$active, $expired] = $found->partition(fn (Promo $p) => $p->isActive());
        $list = $state === 'scadute' && $sort === 'scadenza' ? $expired->sortByDesc('ends_at')->values() : PromoBoard::sort($state === 'scadute' ? $expired : $active, $sort);
        $page = LengthAwarePaginator::resolveCurrentPage();
        $promos = (new LengthAwarePaginator($list->forPage($page, self::PER_PAGE)->values(), $list->count(), self::PER_PAGE, $page, ['path' => $request->url()]))->withQueryString();
        $network = $this->network();

        return view('manager.promos', [
            'section' => $request->query('sezione') === 'catalogo' ? 'catalogo' : 'promo',
            'promos' => $promos,
            'counts' => ['attive' => $active->count(), 'scadute' => $expired->count()],
            'total' => $all->count(),
            'categories' => $this->categories(),
            'state' => $state,
            'filters' => ['q' => $q, 'categoria' => $category, 'destinatari' => $audience, 'ordina' => $sort === 'scadenza' ? '' : $sort],
            'filtered' => $q !== '' || $category !== '' || $audience !== '',
            'choices' => $promos->contains(fn (Promo $p) => $p->audience !== null) ? Audience::choices() : [],
            'lines' => BusinessLine::options(),
            'reach' => $promos->mapWithKeys(fn (Promo $p) => [$p->id => PromoAudience::reach($p->audience, ...$network)]),
            'showcase' => $this->showcase(),
        ]);
    }

    /** Modulo di una nuova offerta; con ?da= parte dai dati di una già fatta (anche scaduta). */
    public function create(Request $request)
    {
        $from = $request->query('da') ? Promo::query()->find((int) $request->query('da')) : null;

        return $this->form(new Promo($from ? $from->only(['name', 'category', 'description', 'price', 'photo_path', 'audience']) : []), $from);
    }

    public function edit(Promo $promo)
    {
        // Una scaduta non si modifica: si ripubblica, così lo storico resta com'era.
        return $promo->isActive() ? $this->form($promo) : redirect()->route('manager.promos.create', ['da' => $promo->id]);
    }

    public function store(Request $request)
    {
        $data = $this->validated($request) + $request->validate([
            'duration_hours' => ['required', Rule::in(array_keys(config('effepi.promo_durations')))],
            'from' => ['nullable', 'integer'],
        ]);
        $photo = $request->file('photo')?->store('promos', 'uploads')
            ?? (empty($data['from']) ? null : Promo::query()->find($data['from'])?->photo_path);
        $promo = $this->publish($data + ['photo_path' => $photo], (int) $data['duration_hours']);
        ActivityLog::record('promo.published', $promo, ['audience' => $promo->audience]);

        return redirect()->route('manager.promos')->with('status', 'Offerta pubblicata fino a '.$promo->ends_at->isoFormat('dddd D MMMM [alle] HH:mm').'. La vedono: '.$this->reachOf($promo->audience).'.');
    }

    public function update(Request $request, Promo $promo)
    {
        if (! $promo->isActive()) {
            return redirect()->route('manager.promos')->withErrors(['promo' => 'L\'offerta nel frattempo è scaduta: puoi ripubblicarla.']);
        }
        $data = $this->validated($request) + $request->validate(['extend_hours' => ['nullable', Rule::in(array_keys(config('effepi.promo_durations')))]]);
        $before = $promo->only(['name', 'price', 'audience']);
        $promo->fill(array_intersect_key($data, array_flip(['name', 'category', 'description', 'price', 'audience'])));
        if ($file = $request->file('photo')) {
            $promo->photo_path = $file->store('promos', 'uploads');
        }
        $promo->save();
        if (! empty($data['extend_hours'])) {
            $promo->extend((int) $data['extend_hours']);
        }
        ActivityLog::record('promo.updated', $promo, ['before' => $before, 'after' => $promo->only(['name', 'price', 'audience'])]);

        return redirect()->route('manager.promos')->with('status', 'Offerta salvata. La vedono: '.$this->reachOf($promo->audience).'.');
    }

    /** Azioni sulle promo spuntate in tabella. */
    public function bulk(Request $request)
    {
        $durations = array_keys(config('effepi.promo_durations'));
        $data = $request->validate([
            'ids' => ['required', 'string', 'max:5000'],
            'azione' => ['required', Rule::in(['chiudi', 'prolunga', 'categoria', 'destinatari', 'ripubblica'])],
            'ore' => ['nullable', 'required_if:azione,prolunga,ripubblica', Rule::in($durations)],
            'categoria' => ['nullable', 'string', 'max:60'],
        ], ['ids.required' => 'Seleziona almeno una promo.', 'ore.required_if' => 'Scegli per quanto tempo.']);
        $promos = $this->picked($data['ids']);
        if ($data['azione'] === 'destinatari') {
            return redirect()->route('manager.promos.audience', ['ids' => $promos->implode('id', ',')]);
        }
        // Chiudi e prolunga solo quelle in corso, ripubblica solo quelle scadute.
        $promos = match ($data['azione']) {
            'chiudi', 'prolunga' => $promos->filter->isActive(),
            'ripubblica' => $promos->reject->isActive(),
            default => $promos,
        };
        if ($promos->isEmpty()) {
            return back()->withErrors(['ids' => 'Nessuna delle promo scelte: nel frattempo potrebbero essere scadute.']);
        }
        $hours = (int) ($data['ore'] ?? 0);
        foreach ($promos as $promo) {
            match ($data['azione']) {
                'chiudi' => $promo->update(['ends_at' => now()]),
                'prolunga' => $promo->extend($hours),
                'categoria' => $promo->update(['category' => self::cleanCategory($data['categoria'] ?? null)]),
                'ripubblica' => $this->publish($promo->only(['name', 'category', 'description', 'price', 'photo_path', 'audience']), $hours),
            };
        }
        ActivityLog::record('promo.bulk.'.$data['azione'], $promos->first(), ['ids' => $promos->modelKeys(), 'hours' => $hours ?: null]);
        $n = $promos->count();
        $one = $n === 1;
        $done = match ($data['azione']) {
            'chiudi' => $one ? 'chiusa' : 'chiuse',
            'prolunga' => ($one ? 'prolungata' : 'prolungate').' di '.config('effepi.promo_durations')[$hours],
            'categoria' => $one ? 'spostata di categoria' : 'spostate di categoria',
            'ripubblica' => ($one ? 'ripubblicata' : 'ripubblicate').' per '.config('effepi.promo_durations')[$hours].', con gli stessi destinatari',
        };

        return back()->with('status', ($one ? '1 promo ' : $n.' promo ').$done.'.');
    }

    /** Stessi destinatari per più promo insieme. */
    public function audience(Request $request)
    {
        $promos = $this->picked((string) $request->query('ids'))->filter->isActive();
        if ($promos->isEmpty()) {
            return redirect()->route('manager.promos')->withErrors(['ids' => 'Seleziona almeno una promo in corso.']);
        }
        $same = $promos->map(fn (Promo $p) => json_encode($p->audience))->unique()->count() === 1;

        return view('manager.promo-audience', ['promos' => $promos, 'audience' => $same ? $promos->first()->audience : null, 'same' => $same] + $this->audienceForm());
    }

    public function saveAudience(Request $request)
    {
        $request->validate(['ids' => ['required', 'string', 'max:5000']]);
        $audience = $this->validatedAudience($request);
        $promos = $this->picked($request->input('ids'))->filter->isActive();
        foreach ($promos as $promo) {
            $promo->update(['audience' => $audience]);
        }
        if ($promos->isEmpty()) {
            return redirect()->route('manager.promos')->withErrors(['ids' => 'Le promo scelte nel frattempo sono scadute.']);
        }
        ActivityLog::record('promo.bulk.destinatari', $promos->first(), ['ids' => $promos->modelKeys(), 'audience' => $audience]);

        return redirect()->route('manager.promos')->with('status', 'Destinatari aggiornati su '.$promos->count().' promo. Le vedono: '.$this->reachOf($audience).'.');
    }

    /** Anteprima mentre si scelgono i destinatari: quante persone vedranno la promo. */
    public function reach(Request $request)
    {
        $audience = $this->validatedAudience($request);
        $reach = PromoAudience::reach($audience, ...$this->network());

        return response()->json($reach + ['text' => PromoAudience::reachText($reach)]);
    }

    /** Chiude subito un'offerta in corso. */
    public function close(Promo $promo)
    {
        if ($promo->isActive()) {
            $promo->update(['ends_at' => now()]);
            ActivityLog::record('promo.closed', $promo);
        }

        return back()->with('status', 'Offerta chiusa.');
    }

    public function saveShowcase(Request $request)
    {
        $data = $request->validate([
            'products' => ['required', 'array', 'size:3'],
            'products.*.name' => ['nullable', 'string', 'max:255'],
            'products.*.url' => ['nullable', 'url', 'max:500', 'starts_with:https://www.sharers.it,https://sharers.it'],
            'products.*.photo' => ['nullable', 'image', 'mimes:jpg,jpeg,png', 'max:4096'],
        ], [], ['products.*.url' => 'link su sharers.it', 'products.*.name' => 'nome del prodotto', 'products.*.photo' => 'foto']);

        foreach ([1, 2, 3] as $position) {
            $row = $data['products'][$position] ?? [];
            $product = ShowcaseProduct::query()->firstOrNew(['position' => $position]);
            $product->fill(['name' => $row['name'] ?? null, 'url' => $row['url'] ?? null, 'updated_by' => auth()->id()]);
            if ($file = $request->file("products.$position.photo")) {
                $product->photo_path = $file->store('promos', 'uploads');
            }
            $product->save();
        }
        ActivityLog::record('showcase.saved');

        return redirect()->route('manager.promos', ['sezione' => 'catalogo'])->with('status', 'Prodotti del catalogo Sharers salvati.');
    }

    private function form(Promo $promo, ?Promo $from = null)
    {
        return view('manager.promo-form', ['promo' => $promo, 'from' => $from, 'audience' => $promo->audience, 'categories' => $this->categories()] + $this->audienceForm());
    }

    /** @return array dati del riquadro «Chi la vede» */
    private function audienceForm(): array
    {
        return ['choices' => Audience::choices(), 'lines' => BusinessLine::options()];
    }

    private function validated(Request $request): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'category' => ['nullable', 'string', 'max:60'],
            'description' => ['nullable', 'string', 'max:500'],
            'price' => ['required', 'numeric', 'min:0.01', 'max:99999'],
            'photo' => ['nullable', 'image', 'mimes:jpg,jpeg,png', 'max:4096'],
        ], [], ['category' => 'categoria', 'description' => 'descrizione']);

        return ['category' => self::cleanCategory($data['category'] ?? null), 'audience' => $this->validatedAudience($request)] + $data + ['description' => null];
    }

    /** Destinatari dal modulo. Una scelta lasciata a metà è un errore: mai pubblicare per tutti una promo che doveva essere riservata. */
    private function validatedAudience(Request $request): ?array
    {
        $request->validate([
            'audience' => ['nullable', 'array'],
            'audience.roles' => ['nullable', 'array'],
            'audience.roles.*' => [Rule::in(array_keys(PromoAudience::ROLES))],
            'audience.scope' => ['nullable', Rule::in(['all', 'some'])],
            'audience.store' => ['nullable', Rule::in(array_keys(PromoAudience::STORE))],
            'audience.lines' => ['nullable', 'array'],
            'audience.lines.*' => ['string', 'max:60'],
            'audience.assign' => ['nullable', 'array:'.implode(',', array_keys(Audience::SCOPES))],
            'audience.assign.*' => ['array', 'max:5000'],
            'audience.assign.*.*' => ['string', 'max:60'],
        ]);
        $input = (array) $request->input('audience', []);
        if ($input === []) {
            return null;
        }
        if (empty($input['roles'])) {
            throw ValidationException::withMessages(['audience.roles' => 'Scegli chi vede la promo: dealer, agenti o capoarea.']);
        }
        $audience = PromoAudience::fromInput($input);
        if (($input['scope'] ?? 'all') === 'some' && ! PromoAudience::limitsDealers($audience)) {
            throw ValidationException::withMessages(['audience.scope' => 'Hai scelto «Solo alcuni dealer»: indica almeno un criterio (store, linea, regione, area, capoarea, agente o dealer).']);
        }

        return $audience;
    }

    private function publish(array $data, int $hours): Promo
    {
        $start = now();

        return Promo::query()->create(array_intersect_key($data, array_flip(['name', 'category', 'description', 'price', 'photo_path', 'audience'])) + [
            'duration_hours' => $hours,
            'starts_at' => $start,
            'ends_at' => $start->copy()->addHours($hours),
            'created_by' => auth()->id(),
        ]);
    }

    private static function cleanCategory(?string $name): ?string
    {
        return trim(preg_replace('/\s+/u', ' ', (string) $name)) ?: null;
    }

    private function categories(): Collection
    {
        return Promo::query()->whereNotNull('category')->distinct()->orderBy('category')->pluck('category');
    }

    /** @return \Illuminate\Database\Eloquent\Collection<int, Promo> */
    private function picked(string $ids)
    {
        return Promo::query()->whereKey(array_filter(array_map('intval', explode(',', $ids))))->orderBy('ends_at')->get();
    }

    private function hasAudience(?array $a, string $filter): bool
    {
        return match ($filter) {
            '' => true,
            'tutti' => $a === null,
            'riservate' => $a !== null,
            'solo-rete' => ! PromoAudience::allowsRole($a, User::ROLE_DEALER),
            'store' => ($a['store'] ?? null) === 'yes',
            default => PromoAudience::allowsRole($a, $filter),
        };
    }

    /** @return array{Collection, Collection, Collection} dealer, agenti e capoarea per contare chi vede le promo */
    private function network(): array
    {
        return [Dealer::query()->with(PromoAudience::DEALER_WITH)->get(), Agent::query()->get(), AreaHead::query()->get()];
    }

    private function reachOf(?array $audience): string
    {
        return PromoAudience::reachText(PromoAudience::reach($audience, ...$this->network()));
    }

    private function showcase()
    {
        $saved = ShowcaseProduct::query()->get()->keyBy('position');

        return collect([1, 2, 3])->mapWithKeys(fn ($p) => [$p => $saved[$p] ?? new ShowcaseProduct(['position' => $p])]);
    }
}
