<?php

namespace App\Http\Controllers;

use App\Models\ActivityLog;
use App\Models\BillComparison;
use App\Models\Dealer;
use App\Services\BillComparator;
use App\Services\ComparatorRates;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** Comparatore bollette del cliente dentro il portale: confronto, salvataggio, stampa, WhatsApp e passaggio al contratto. */
class ComparatorController extends Controller
{
    public function index(Request $request)
    {
        $user = $request->user();
        $from = $request->query('da') ? BillComparison::query()->visibleTo($user)->findOrFail((int) $request->query('da')) : null;

        return view('comparator.index', [
            'rates' => ComparatorRates::current(),
            'browser' => ComparatorRates::forBrowser(),
            'from' => $from,
            'phone' => $from?->showsPhoneTo($user) ? $from->customer_phone : null,
            // Dopo un errore di salvataggio si riparte dai dati appena scritti.
            'start' => json_decode((string) old('payload'), true) ?: $from?->inputs,
            'dealers' => $user->dealer ? collect() : Dealer::query()->visibleTo($user)->orderBy('business_name')->get(['id', 'business_name']),
        ]);
    }

    public function store(Request $request)
    {
        $user = $request->user();
        $data = $request->validate([
            'payload' => ['required', 'string', 'max:20000', 'json'],
            'customer_name' => ['nullable', 'string', 'max:190'],
            'customer_phone' => ['nullable', 'string', 'max:40', 'regex:/^[0-9+ .\/-]{6,40}$/'],
            'dealer_id' => ['nullable', 'integer', Rule::in($user->dealer ? [] : Dealer::query()->visibleTo($user)->pluck('id'))],
        ], ['customer_phone.regex' => 'Il telefono del cliente non è corretto.', 'dealer_id.in' => 'Scegli un dealer dall\'elenco.']);

        $inputs = BillComparator::validate((array) json_decode($data['payload'], true));
        $result = BillComparator::calculate($inputs, ComparatorRates::current());
        if (! $result['rows']) {
            throw ValidationException::withMessages(['payload' => 'Inserisci almeno un consumo di luce o gas prima di salvare.']);
        }

        $comparison = BillComparison::query()->create([
            'user_id' => $user->id, 'dealer_id' => $user->dealer?->id ?? $data['dealer_id'] ?? null, 'agent_id' => $user->agent?->id,
            'segment' => $inputs['seg'], 'customer_name' => trim((string) ($data['customer_name'] ?? '')) ?: null,
            'customer_phone' => trim((string) ($data['customer_phone'] ?? '')) ?: null,
            'inputs' => $inputs, 'result' => $result, 'year_saving' => $result['year'] === null ? null : round($result['year'], 2),
        ]);

        return redirect()->route('comparator.show', $comparison)->with('status', 'Confronto salvato: ora puoi stamparlo o mandarlo al cliente.');
    }

    public function saved(Request $request)
    {
        $user = $request->user();
        $q = trim(is_string($request->query('q')) ? $request->query('q') : '');
        $segment = array_key_exists((string) $request->query('tipo'), BillComparator::SEGMENTS) ? $request->query('tipo') : null;
        $base = BillComparison::query()->visibleTo($user);
        $like = '%'.addcslashes($q, '%_\\').'%';

        return view('comparator.saved', [
            'q' => $q, 'segment' => $segment,
            'stats' => [
                'month' => (clone $base)->where('created_at', '>=', now()->startOfMonth())->count(),
                'total' => (clone $base)->count(),
                'contracts' => (clone $base)->whereNotNull('contract_request_id')->count(),
            ],
            'comparisons' => (clone $base)->with('user', 'dealer')
                ->when($segment, fn ($x) => $x->where('segment', $segment))
                ->when($q !== '', fn ($x) => $x->where(fn ($w) => $w->where('customer_name', 'like', $like)
                    ->orWhereHas('dealer', fn ($d) => $d->where('business_name', 'like', $like))
                    ->orWhereHas('user', fn ($u) => $u->where('name', 'like', $like))))
                ->latest('id')->paginate(30)->withQueryString(),
        ]);
    }

    public function show(Request $request, int $comparison)
    {
        $user = $request->user();
        $c = $this->find($request, $comparison);

        return view('comparator.show', ['c' => $c, 'phone' => $c->showsPhoneTo($user) ? $c->customer_phone : null,
            // Il contratto lo invia il dealer del confronto (modulo "Invio documenti per contratti").
            'canSendContract' => $user->dealer && $c->dealer_id === $user->dealer->id && ! $c->contract_request_id]);
    }

    public function print(Request $request, int $comparison)
    {
        return view('comparator.print', ['c' => $this->find($request, $comparison)]);
    }

    public function destroy(Request $request, int $comparison)
    {
        $c = $this->find($request, $comparison);
        abort_unless($c->canBeDeletedBy($request->user()), 403);
        ActivityLog::record('bill_comparison.deleted', $c);
        $c->delete();

        return redirect()->route('comparator.saved')->with('status', 'Confronto eliminato.');
    }

    private function find(Request $request, int $id): BillComparison
    {
        return BillComparison::query()->visibleTo($request->user())->with('user', 'dealer', 'contractRequest')->findOrFail($id);
    }
}
