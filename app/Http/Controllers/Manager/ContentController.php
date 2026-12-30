<?php

namespace App\Http\Controllers\Manager;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\Faq;
use App\Models\Resource;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/** Materiali (moduli, grafiche, listini, guide, video) e FAQ mostrati nelle aree di dealer, agenti e capoarea. */
class ContentController extends Controller
{
    public const SORTS = [
        'ordine' => 'Ordine della pagina',
        'recenti' => 'Più recenti',
        'download' => 'Più scaricati',
        'titolo' => 'Titolo A-Z',
    ];

    public function index(Request $request)
    {
        $kind = array_key_exists((string) $request->query('tipo'), Resource::KINDS) ? $request->query('tipo') : null;
        $operator = $request->query('operatore');
        $operator = $operator === 'generali' || array_key_exists((string) $operator, Resource::OPERATORS) ? $operator : null;
        $state = in_array($request->query('stato'), ['visibili', 'nascosti'], true) ? $request->query('stato') : null;
        $sort = array_key_exists((string) $request->query('ordina'), self::SORTS) ? $request->query('ordina') : 'ordine';
        $q = trim((string) $request->query('q', ''));

        $all = Resource::query()->get(['id', 'kind', 'active', 'downloads']);
        $filtered = Resource::query()
            ->when($operator === 'generali', fn ($w) => $w->whereNull('operator'))
            ->when($operator && $operator !== 'generali', fn ($w) => $w->where('operator', $operator))
            ->when($state, fn ($w) => $w->where('active', $state === 'visibili'))
            ->search($q);

        $list = (clone $filtered)->when($kind, fn ($w) => $w->where('kind', $kind));
        match ($sort) {
            'recenti' => $list->orderByDesc('created_at')->orderByDesc('id'),
            'download' => $list->orderByDesc('downloads')->orderByDesc('id'),
            'titolo' => $list->orderBy('title'),
            // Stesso ordine dei tipi della pagina pubblica (Moduli, Grafiche, Listini, Guide, Video).
            default => $list->orderByRaw('case kind '.collect(array_keys(Resource::KINDS))->map(fn ($k, $i) => "when '{$k}' then {$i}")->implode(' ').' else 99 end')
                ->orderBy('position')->orderByDesc('id'),
        };

        return view('manager.content', [
            'section' => $request->query('sezione') === 'faq' ? 'faq' : 'materiali',
            'resources' => $list->paginate(25)->withQueryString(),
            // Conteggi per tipo con gli altri filtri applicati: le schede dicono quanti ce ne sono.
            'kindCounts' => (clone $filtered)->selectRaw('kind, count(*) as n')->groupBy('kind')->pluck('n', 'kind'),
            'stats' => ['total' => $all->count(), 'hidden' => $all->where('active', false)->count(), 'downloads' => (int) $all->sum('downloads')],
            'kind' => $kind,
            'operator' => $operator,
            'state' => $state,
            'sort' => $sort,
            'q' => $q,
            'filtered' => $operator || $state || $q !== '',
            // Le frecce su/giù hanno senso solo dentro un tipo e con l'ordine della pagina.
            'canMove' => $kind && $sort === 'ordine' && ! $operator && ! $state && $q === '',
            'faqs' => Faq::query()->orderBy('position')->orderBy('id')->get(),
        ]);
    }

    /** Azioni su più materiali insieme (spunte nella tabella). */
    public function bulkResources(Request $request)
    {
        $data = $request->validate([
            'ids' => ['required', 'string', 'max:5000'],
            'azione' => ['required', Rule::in(['nascondi', 'mostra', 'evidenza', 'no-evidenza', 'tipo', 'operatore', 'pubblico', 'elimina'])],
            'tipo' => ['nullable', Rule::in(array_keys(Resource::KINDS))],
            'operatore' => ['nullable', Rule::in(array_merge(['generale'], array_keys(Resource::OPERATORS)))],
            'pubblico' => ['nullable', Rule::in(array_keys(Resource::AUDIENCES))],
        ], ['ids.required' => 'Seleziona almeno un materiale.']);

        $ids = array_values(array_filter(array_map('intval', explode(',', $data['ids']))));
        $items = Resource::query()->whereIn('id', $ids)->orderBy('position')->get();
        if ($items->isEmpty()) {
            return back()->withErrors(['ids' => 'Seleziona almeno un materiale.']);
        }
        $n = $items->count();
        $what = $n === 1 ? '1 materiale' : "{$n} materiali";

        switch ($data['azione']) {
            case 'nascondi':
            case 'mostra':
                Resource::query()->whereKey($items->modelKeys())->update(['active' => $data['azione'] === 'mostra']);
                $msg = $data['azione'] === 'mostra' ? "{$what} di nuovo visibili." : "{$what} nascosti.";
                break;
            case 'evidenza':
            case 'no-evidenza':
                Resource::query()->whereKey($items->modelKeys())->update(['featured' => $data['azione'] === 'evidenza']);
                $msg = $data['azione'] === 'evidenza' ? "{$what} in evidenza." : "{$what} tolti dall'evidenza.";
                break;
            case 'tipo':
                if (empty($data['tipo'])) {
                    return back()->withErrors(['tipo' => 'Scegli il tipo.']);
                }
                $position = (int) Resource::query()->where('kind', $data['tipo'])->max('position');
                foreach ($items->where('kind', '!=', $data['tipo']) as $r) {
                    $r->update(['kind' => $data['tipo'], 'position' => ++$position]);
                }
                $msg = "{$what} spostati in ".Resource::KINDS[$data['tipo']].'.';
                break;
            case 'operatore':
                if (empty($data['operatore'])) {
                    return back()->withErrors(['operatore' => "Scegli l'operatore."]);
                }
                $op = $data['operatore'] === 'generale' ? null : $data['operatore'];
                Resource::query()->whereKey($items->modelKeys())->update(['operator' => $op]);
                $msg = "{$what}: operatore ".($op ? Resource::OPERATORS[$op] : 'generale Effepi').'.';
                break;
            case 'pubblico':
                if (empty($data['pubblico'])) {
                    return back()->withErrors(['pubblico' => 'Scegli chi lo vede.']);
                }
                Resource::query()->whereKey($items->modelKeys())->update(['audience' => $data['pubblico']]);
                $msg = "{$what}: ".mb_strtolower(Resource::AUDIENCES[$data['pubblico']]).'.';
                break;
            default: // elimina
                foreach ($items as $r) {
                    Storage::disk('uploads')->delete(array_filter([$r->file_path, $r->preview_path]));
                    $r->delete();
                }
                $msg = "{$what} eliminati.";
        }
        ActivityLog::record('resource.bulk.'.$data['azione'], $items->first(), ['ids' => $items->modelKeys()]);

        return back()->with('status', $msg);
    }

    /** Uno o più file insieme (ognuno diventa un materiale) oppure un link. */
    public function storeResource(Request $request)
    {
        $data = $request->validate($this->resourceRules() + [
            'url' => ['nullable', 'url', 'max:500', 'required_without:files'],
            'files' => ['nullable', 'array', 'max:20', 'required_without:url'],
            'files.*' => ['file', 'mimes:'.implode(',', Resource::EXTENSIONS), 'max:'.config('effepi.upload_max_kb')],
            'title' => ['nullable', 'string', 'max:255', Rule::requiredIf(fn () => ! $request->hasFile('files') || count($request->file('files')) === 1)],
        ], $this->messages());

        $files = $request->file('files', []);
        $position = (int) Resource::query()->where('kind', $data['kind'])->max('position');
        $common = $this->common($request, $data);

        if (! $files) {
            $resource = Resource::query()->create($common + ['title' => $data['title'], 'url' => $data['url'], 'position' => $position + 1]);
            ActivityLog::record('resource.created', $resource);
        }
        foreach ($files as $i => $file) {
            $resource = Resource::query()->create($common + $this->fileData($file) + [
                // Con più file insieme il titolo è il nome del file (si può cambiare dopo).
                'title' => count($files) === 1 ? $data['title'] : $this->titleFromName($file->getClientOriginalName()),
                'position' => $position + 1 + $i,
            ]);
            ActivityLog::record('resource.created', $resource);
        }
        $n = max(1, count($files));

        return redirect()->route('manager.content', ['tipo' => $data['kind']])
            ->with('status', $n === 1 ? 'Materiale pubblicato.' : "{$n} materiali pubblicati.");
    }

    public function updateResource(Request $request, Resource $resource)
    {
        $data = $request->validate($this->resourceRules() + [
            'title' => ['required', 'string', 'max:255'],
            'url' => ['nullable', 'url', 'max:500'],
            'file' => ['nullable', 'file', 'mimes:'.implode(',', Resource::EXTENSIONS), 'max:'.config('effepi.upload_max_kb')],
        ], $this->messages());

        $changes = $this->common($request, $data) + ['title' => $data['title'], 'active' => $request->boolean('active')];
        if ($request->hasFile('file')) {
            // Nuovo file al posto del vecchio (stesso materiale, stessi download).
            // L'anteprima del vecchio PDF non vale più: la rifà il browser alla prossima apertura della pagina.
            $old = array_filter([$resource->file_path, $resource->preview_path]);
            $changes += $this->fileData($request->file('file')) + ['url' => null, 'preview_path' => null];
            Storage::disk('uploads')->delete($old);
        } elseif (! $resource->file_path) {
            if (empty($data['url'])) {
                return back()->withErrors(['url' => 'Inserisci il link oppure carica un file.']);
            }
            $changes['url'] = $data['url'];
        }
        if ($changes['kind'] !== $resource->kind) {
            $changes['position'] = (int) Resource::query()->where('kind', $changes['kind'])->max('position') + 1;
        }
        $resource->update($changes);
        ActivityLog::record('resource.updated', $resource);

        return back()->with('status', 'Materiale aggiornato.');
    }

    public function toggleResource(Resource $resource)
    {
        $resource->update(['active' => ! $resource->active]);

        return back()->with('status', $resource->active ? 'Materiale di nuovo visibile.' : 'Materiale nascosto: resta qui e puoi rimetterlo quando vuoi.');
    }

    /** Sposta su o giù nell'ordine del suo tipo. */
    public function moveResource(Request $request, Resource $resource)
    {
        $siblings = Resource::query()->where('kind', $resource->kind)->orderBy('position')->orderByDesc('id')->get()->values();
        $i = $siblings->search(fn ($r) => $r->id === $resource->id);
        $j = $request->input('dir') === 'su' ? $i - 1 : $i + 1;
        if ($j >= 0 && $j < $siblings->count()) {
            $ordered = $siblings->all();
            [$ordered[$i], $ordered[$j]] = [$ordered[$j], $ordered[$i]];
            foreach ($ordered as $pos => $r) {
                if ($r->position !== $pos + 1) {
                    $r->update(['position' => $pos + 1]);
                }
            }
        }

        return back();
    }

    /**
     * Anteprima della prima pagina di un PDF: la disegna il browser del back office (PDF.js) e la manda qui,
     * così sul server non servono programmi come Imagick o Ghostscript.
     */
    public function storePreview(Request $request, Resource $resource)
    {
        abort_unless($resource->isPdf(), 422);
        $request->validate(['preview' => ['required', 'file', 'mimes:jpg,jpeg,png,webp', 'max:1024']]);

        $old = $resource->preview_path;
        $resource->update(['preview_path' => $request->file('preview')->store('materiali/anteprime', 'uploads')]);
        if ($old) {
            Storage::disk('uploads')->delete($old);
        }

        return response()->json(['url' => $resource->previewUrl()]);
    }

    public function destroyResource(Resource $resource)
    {
        Storage::disk('uploads')->delete(array_filter([$resource->file_path, $resource->preview_path]));
        $resource->delete();

        return back()->with('status', 'Materiale rimosso.');
    }

    private function resourceRules(): array
    {
        return [
            'kind' => ['required', Rule::in(array_keys(Resource::KINDS))],
            'operator' => ['nullable', Rule::in(array_keys(Resource::OPERATORS))],
            'audience' => ['nullable', Rule::in(array_keys(Resource::AUDIENCES))],
            'description' => ['nullable', 'string', 'max:500'],
        ];
    }

    private function messages(): array
    {
        return [
            'url.required_without' => 'Carica un file oppure inserisci un link.',
            'files.required_without' => 'Carica un file oppure inserisci un link.',
            'title.required' => 'Scrivi il titolo.',
            'files.*.mimes' => 'Formato non accettato: PDF, Office, immagini, ZIP o MP4.',
            'files.*.max' => 'Un file supera il limite di '.intdiv(config('effepi.upload_max_kb'), 1024).' MB.',
            'file.max' => 'Il file supera il limite di '.intdiv(config('effepi.upload_max_kb'), 1024).' MB.',
        ];
    }

    private function common(Request $request, array $data): array
    {
        return [
            'kind' => $data['kind'],
            'operator' => $data['operator'] ?? null,
            'audience' => $data['audience'] ?? 'all',
            'description' => $data['description'] ?? null,
            'featured' => $request->boolean('featured'),
        ];
    }

    private function fileData(UploadedFile $file): array
    {
        return [
            'file_path' => $file->store('materiali', 'uploads'),
            'file_name' => mb_substr($file->getClientOriginalName(), 0, 255),
            'file_mime' => mb_substr((string) $file->getClientMimeType(), 0, 100),
            'file_size' => $file->getSize(),
        ];
    }

    private function titleFromName(string $name): string
    {
        $title = trim(preg_replace('/[_\-\s]+/', ' ', pathinfo($name, PATHINFO_FILENAME)));

        return mb_substr(Str::ucfirst($title !== '' ? $title : 'Materiale'), 0, 255);
    }

    public function storeFaq(Request $request)
    {
        $faq = Faq::query()->create($this->faqData($request) + ['position' => (int) Faq::query()->max('position') + 1]);
        ActivityLog::record('faq.created', $faq);

        return back()->with('status', 'Domanda aggiunta.');
    }

    public function updateFaq(Request $request, Faq $faq)
    {
        $faq->update(['active' => $request->boolean('active')] + $this->faqData($request));

        return back()->with('status', 'Domanda aggiornata.');
    }

    public function destroyFaq(Faq $faq)
    {
        $faq->delete();

        return back()->with('status', 'Domanda rimossa.');
    }

    private function faqData(Request $request): array
    {
        $data = $request->validate([
            'question' => ['required', 'string', 'max:255'],
            'answer' => ['required', 'string', 'max:5000'],
            'keywords' => ['nullable', 'string', 'max:255'],
        ]);
        $data['keywords'] = $data['keywords'] ?? null;

        return $data;
    }
}
