<?php

namespace App\Http\Controllers;

use App\Models\Resource;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

/** Pagina Materiali di dealer, agenti e capoarea: ricerca, filtri per tipo e operatore, anteprime e download. */
class MaterialController extends Controller
{
    /** Materiali mostrati per ogni tipo nella vista a sezioni (gli altri con "Vedi tutti"). */
    public const SECTION_SIZE = 4;

    public function index(Request $request)
    {
        $user = $request->user();
        $operators = Resource::visibleOperators();
        $kind = array_key_exists((string) $request->query('tipo'), Resource::KINDS) ? $request->query('tipo') : null;
        $operator = $request->query('operatore');
        $operator = $operator === 'generali' || array_key_exists((string) $operator, $operators) ? $operator : null;
        $q = trim((string) $request->query('q', ''));

        $visible = Resource::query()->visibleTo($user)->search($q);
        // Quanti materiali ha ogni operatore (con la ricerca applicata): le schede degli operatori vuoti non compaiono.
        $operatorCounts = (clone $visible)->selectRaw("coalesce(operator, 'generali') as op, count(*) as n")->groupBy('op')->pluck('n', 'op');

        $base = (clone $visible)
            ->when($operator === 'generali', fn ($w) => $w->whereNull('operator'))
            ->when($operator && $operator !== 'generali', fn ($w) => $w->where('operator', $operator));
        $counts = (clone $base)->selectRaw('kind, count(*) as n')->groupBy('kind')->pluck('n', 'kind');

        // Con un tipo scelto o una ricerca: elenco unico a pagine. Altrimenti: sezioni per tipo, corte.
        $paged = $kind || $q !== '';
        $items = $paged
            ? (clone $base)->when($kind, fn ($w) => $w->where('kind', $kind))->ordered()->paginate(24)->withQueryString()
            : (clone $base)->ordered()->get();

        return view('materials.index', [
            'items' => $items,
            'paged' => $paged,
            'featured' => $paged ? collect() : $items->where('featured', true)->values(),
            'counts' => $counts,
            'total' => $counts->sum(),
            'operatorCounts' => $operatorCounts,
            'kind' => $kind,
            'operator' => $operator,
            'operators' => $operators,
            'q' => $q,
            'filtered' => $kind || $operator || $q !== '',
        ]);
    }

    /** Scarica il file (o apre il link) e conta il download. Con ?apri=1 il file si apre nel browser. */
    public function download(Request $request, Resource $resource)
    {
        abort_unless(Resource::query()->visibleTo($request->user())->whereKey($resource->id)->exists(), 404);
        $resource->increment('downloads');

        if (! $resource->isFile()) {
            return redirect()->away($resource->url);
        }

        $disk = Storage::disk('uploads');
        abort_unless($disk->exists($resource->file_path), 404, 'Il file non è più disponibile: avvisa il back office.');

        return $request->boolean('apri') && $resource->opensInBrowser()
            ? $disk->response($resource->file_path, $resource->downloadName())
            : $disk->download($resource->file_path, $resource->downloadName());
    }
}
