<?php

namespace App\Http\Controllers\Manager;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\DataImport;
use App\Models\Dealer;
use App\Models\FidelityCard;
use App\Models\FidelityMovement;
use App\Models\SharersPurchase;
use App\Models\SharersSite;
use App\Models\SharersSiteOrder;
use App\Services\DataFileImporter;
use App\Services\MasterInvoiceImporter;
use App\Services\SharersSitesReport;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use RuntimeException;

/** Dati di Sharers e Fidelity Card: caricamento dei file con scelta delle colonne, inserimento a mano, negozi da abbinare. */
class DataImportController extends Controller implements HasMiddleware
{
    public const AREAS = ['sharers' => 'Sharers', 'fidelity' => 'Fidelity Card'];

    /** Le pagine dei servizi in effepi.hidden_services non si aprono nemmeno dall'indirizzo diretto. */
    public static function middleware(): array
    {
        return [function (Request $request, Closure $next) {
            foreach (array_intersect(array_keys(self::AREAS), (array) config('effepi.hidden_services', [])) as $area) {
                abort_if($request->is("manager/dati/{$area}", "manager/dati/{$area}/*", "manager/dati/file/{$area}*"), 404);
            }

            return $next($request);
        }];
    }

    public function index(string $area)
    {
        $kinds = array_filter(DataFileImporter::KINDS, fn ($k) => $k['area'] === $area);

        return view('manager.data', [
            'area' => $area,
            'title' => self::AREAS[$area],
            'kinds' => $kinds,
            'imports' => DataImport::query()->with('user')->whereIn('kind', array_keys($kinds))->latest('id')->limit(30)->get(),
            'unmatched' => $this->model($area)::query()->whereNull('dealer_id')->selectRaw('dealer_name, count(*) as n')->groupBy('dealer_name')->orderBy('dealer_name')->get(),
            'dealers' => Dealer::query()->orderBy('business_name')->get(['id', 'business_name', 'sharers_since']),
            'recent' => $area === 'sharers' ? SharersPurchase::query()->with('dealer')->whereNull('data_import_id')->latest('id')->limit(20)->get() : collect(),
        ]);
    }

    /** Primo passo: il file si mette da parte e si scelgono le colonne. */
    public function upload(Request $request, string $kind, DataFileImporter $importer)
    {
        $request->validate(['file' => ['required', 'file', 'max:15360', 'extensions:xls,xlsx,csv']], ['file.extensions' => 'Il file deve essere Excel o CSV.']);
        $file = $request->file('file');
        $token = Str::random(24).'.'.Str::lower($file->getClientOriginalExtension());
        $file->storeAs('data-imports', $token, 'local');
        try {
            $headers = $importer->headers(Storage::disk('local')->path('data-imports/'.$token));
        } catch (RuntimeException $e) {
            Storage::disk('local')->delete('data-imports/'.$token);

            return back()->withErrors(['file' => $e->getMessage()]);
        }
        if ($old = $request->session()->get('data_import')) {
            Storage::disk('local')->delete('data-imports/'.$old['token']);
        }
        $request->session()->put('data_import', ['token' => $token, 'name' => $file->getClientOriginalName(), 'kind' => $kind, 'headers' => $headers]);

        return redirect()->route('manager.data.mapping', $kind);
    }

    public function mapping(Request $request, string $kind, DataFileImporter $importer)
    {
        $pending = $this->pending($request, $kind);

        return view('manager.data-mapping', ['kind' => $kind, 'spec' => DataFileImporter::KINDS[$kind], 'pending' => $pending,
            'saved' => $importer->savedMap($kind, $pending['headers'])]);
    }

    public function import(Request $request, string $kind, DataFileImporter $importer)
    {
        $pending = $this->pending($request, $kind);
        $fields = DataFileImporter::KINDS[$kind]['fields'];
        $rules = $messages = [];
        foreach ($fields as $key => [$label, $required]) {
            $rules['map.'.$key] = [$required ? 'required' : 'nullable', 'integer', Rule::in(array_keys($pending['headers']))];
            $messages['map.'.$key.'.required'] = 'Scegli la colonna: '.$label.'.';
        }
        $map = array_map(fn ($v) => $v === null || $v === '' ? null : (int) $v, $request->validate($rules, $messages)['map']);
        if ($kind === 'fidelity-movimenti' && ! isset($map['issued']) && ! isset($map['redeemed']) && ! isset($map['points'])) {
            return back()->withInput()->withErrors(['map' => 'Scegli almeno una colonna con i punti.']);
        }

        try {
            $res = $importer->import($kind, Storage::disk('local')->path('data-imports/'.$pending['token']), $pending['name'], $map, $request->input('vat') === 'inclusa', $request->user());
        } catch (RuntimeException $e) {
            return back()->withInput()->withErrors(['map' => $e->getMessage()]);
        }
        Storage::disk('local')->delete('data-imports/'.$pending['token']);
        $request->session()->forget('data_import');
        ActivityLog::record('data.imported', $res['import'], ['kind' => $kind, 'file' => $pending['name'], 'rows' => $res['rows']]);

        return redirect()->route('manager.data', DataFileImporter::KINDS[$kind]['area'])->with('status', implode(' ', array_filter([
            'Righe importate: '.$res['rows'].'.',
            $res['updated'] ? ($kind === 'sharers-siti' ? 'Siti aggiornati: ' : 'Carte aggiornate: ').$res['updated'].'.' : null,
            $res['skipped'] ? 'Già presenti e saltate: '.$res['skipped'].'.' : null,
            $res['unmatched'] ? 'Negozi da abbinare a un dealer: '.$res['unmatched'].' (li trovi qui sotto).' : null,
            $res['unknown_cards'] ? 'Carte non trovate nel portale: '.$res['unknown_cards'].'. Carica prima il file delle carte e poi ricarica questo.' : null,
        ])));
    }

    public function destroy(DataImport $import)
    {
        ActivityLog::record('data.import_deleted', $import, ['kind' => $import->kind, 'file' => $import->filename]);
        $import->delete();

        return back()->with('status', 'Caricamento "'.$import->filename.'" eliminato con le sue righe.');
    }

    /** Un nome del file che non corrisponde a nessun dealer: si sceglie il dealer una volta per tutte le sue righe. */
    public function match(Request $request, string $area)
    {
        $data = $request->validate(['dealer_name' => ['required', 'string'], 'dealer_id' => ['required', 'exists:dealers,id']]);
        $dealer = Dealer::query()->findOrFail($data['dealer_id']);
        $query = $this->model($area)::query()->whereNull('dealer_id')->where('dealer_name', $data['dealer_name']);
        if ($area === 'sharers') {
            $first = (clone $query)->min('purchased_at');
            $n = $query->update(['dealer_id' => $dealer->id, 'agent_id' => $dealer->productsAgentId()]);
            if ($n && ! $dealer->sharers_since) {
                $dealer->update(['sharers_since' => substr((string) $first, 0, 10)]);
            }
        } else {
            $n = $query->update(['dealer_id' => $dealer->id]);
        }
        ActivityLog::record('data.matched', $dealer, ['area' => $area, 'name' => $data['dealer_name'], 'rows' => $n]);

        return back()->with('status', '"'.$data['dealer_name'].'" abbinato a '.$dealer->business_name.'.');
    }

    // --- Sharers a mano ----------------------------------------------------

    public function storePurchase(Request $request)
    {
        $data = $request->validate([
            'dealer_id' => ['required', 'exists:dealers,id'],
            'purchased_at' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'],
            'amount' => ['required', 'regex:/^-?[\d.,]{1,14}$/'],
            'vat' => ['nullable', 'in:esclusa,inclusa'],
            'reference' => ['nullable', 'string', 'max:80'],
        ], ['amount.regex' => 'Scrivi l\'importo come 1.234,50.']);
        $dealer = Dealer::query()->findOrFail($data['dealer_id']);
        if (! empty($data['reference']) && SharersPurchase::query()->where('dealer_id', $dealer->id)->where('reference', $data['reference'])->exists()) {
            return back()->withInput()->withErrors(['reference' => 'L\'acquisto '.$data['reference'].' di '.$dealer->business_name.' è già registrato.']);
        }
        $purchase = SharersPurchase::query()->create([
            'dealer_id' => $dealer->id, 'dealer_name' => $dealer->business_name, 'agent_id' => $dealer->productsAgentId(),
            'purchased_at' => $data['purchased_at'], 'reference' => $data['reference'] ?? null,
            'taxable_cents' => DataFileImporter::taxable(MasterInvoiceImporter::cents($data['amount']), ($data['vat'] ?? null) === 'inclusa'),
        ]);
        if (! $dealer->sharers_since) {
            $dealer->update(['sharers_since' => $data['purchased_at']]);
        }
        ActivityLog::record('sharers.purchase_added', $purchase);

        return back()->with('status', 'Acquisto di '.$dealer->business_name.' registrato.');
    }

    public function destroyPurchase(SharersPurchase $purchase)
    {
        ActivityLog::record('sharers.purchase_deleted', $purchase, ['dealer' => $purchase->dealer_name, 'cents' => $purchase->taxable_cents]);
        $purchase->delete();

        return back()->with('status', 'Acquisto eliminato.');
    }

    /** Dealer abilitato (con la data) o non più abilitato come rivenditore su Sharers. */
    public function reseller(Request $request)
    {
        $data = $request->validate(['dealer_id' => ['required', 'exists:dealers,id'], 'sharers_since' => ['nullable', 'date_format:Y-m-d']]);
        $dealer = Dealer::query()->findOrFail($data['dealer_id']);
        $dealer->update(['sharers_since' => $data['sharers_since'] ?? null]);
        ActivityLog::record('sharers.reseller', $dealer, ['since' => $data['sharers_since'] ?? null]);

        return back()->with('status', $dealer->business_name.($dealer->sharers_since ? ' abilitato su Sharers.' : ' tolto dai rivenditori Sharers.'));
    }

    // --- Siti Sharers a mano (disegno del cliente, 23/12/2026) --------------

    public function sharersTarget(Request $request)
    {
        $data = $request->validate([
            'month' => ['required', 'date_format:Y-m'],
            'target_amount' => ['nullable', 'regex:/^[\d.,]{1,14}$/'],
            'signups' => ['nullable', 'integer', 'min:0', 'max:1000000'],
        ], ['target_amount.regex' => 'Scrivi l\'importo come 1.234,50.']);
        $month = Carbon::createFromFormat('!Y-m', $data['month']);
        $cents = isset($data['target_amount']) ? MasterInvoiceImporter::cents($data['target_amount']) : null;
        SharersSitesReport::saveTarget($month, $cents ?: null, isset($data['signups']) ? ((int) $data['signups'] ?: null) : null);
        ActivityLog::record('sharers.target_updated', null, ['month' => $data['month'], 'cents' => $cents, 'signups' => $data['signups'] ?? null]);

        return back()->with('status', 'Target Sharers di '.$month->translatedFormat('F Y').' salvato.');
    }

    public function storeSite(Request $request)
    {
        $data = $request->validate([
            'customer_name' => ['required', 'string', 'max:190'],
            'joined_at' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'],
            'site' => ['required', 'string', 'max:190', 'regex:#^(https?://)?[\w\-]+(\.[\w\-]+)+(/[^\s"<>]*)?$#i'],
            'subscribers' => ['required', 'integer', 'min:0', 'max:100000000'],
        ], ['site.regex' => 'Scrivi l\'indirizzo del sito, per esempio negozio.sharers.it.']);
        $site = SharersSite::query()->updateOrCreate(['site' => SharersSite::normalize($data['site'])], array_diff_key($data, ['site' => 1]));
        ActivityLog::record('sharers.site_saved', $site, ['site' => $site->site]);

        return back()->with('status', 'Sito '.$site->site.' salvato.');
    }

    public function destroySite(SharersSite $site)
    {
        ActivityLog::record('sharers.site_deleted', $site, ['site' => $site->site, 'customer' => $site->customer_name]);
        $site->delete();

        return back()->with('status', 'Sito eliminato.');
    }

    public function storeSiteOrder(Request $request)
    {
        $data = $request->validate([
            'order_site' => ['required', 'string', 'max:190'],
            'ordered_at' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'],
            'number' => ['nullable', 'string', 'max:80'],
            'order_amount' => ['required', 'regex:/^-?[\d.,]{1,14}$/'],
        ], ['order_amount.regex' => 'Scrivi l\'importo come 1.234,50.']);
        $site = SharersSite::normalize($data['order_site']);
        if (! empty($data['number']) && SharersSiteOrder::query()->where('site', $site)->where('number', $data['number'])->exists()) {
            return back()->withInput()->withErrors(['number' => 'L\'ordine '.$data['number'].' di '.$site.' è già registrato.']);
        }
        $order = SharersSiteOrder::query()->create(['site' => $site, 'ordered_at' => $data['ordered_at'], 'number' => $data['number'] ?? null,
            'amount_cents' => MasterInvoiceImporter::cents($data['order_amount'])]);
        ActivityLog::record('sharers.site_order_added', $order);

        return back()->with('status', 'Ordine di '.$site.' registrato.');
    }

    public function destroySiteOrder(SharersSiteOrder $order)
    {
        ActivityLog::record('sharers.site_order_deleted', $order, ['site' => $order->site, 'cents' => $order->amount_cents]);
        $order->delete();

        return back()->with('status', 'Ordine eliminato.');
    }

    // --- Fidelity Card a mano ----------------------------------------------

    public function storeCard(Request $request)
    {
        $data = $request->validate([
            'dealer_id' => ['required', 'exists:dealers,id'],
            'number' => ['required', 'string', 'max:60', 'unique:fidelity_cards,number'],
            'customer_name' => ['nullable', 'string', 'max:190'],
            'type' => ['required', Rule::in(array_keys(FidelityCard::TYPES))],
            'activated_at' => ['nullable', 'date_format:Y-m-d'],
        ], ['number.unique' => 'Questa carta è già registrata.']);
        $card = FidelityCard::query()->create($data + ['dealer_name' => Dealer::query()->findOrFail($data['dealer_id'])->business_name, 'active' => true]);
        ActivityLog::record('fidelity.card_added', $card);

        return back()->with('status', 'Carta '.$card->number.' registrata.');
    }

    public function storeMovement(Request $request)
    {
        $data = $request->validate([
            'card_number' => ['required', 'exists:fidelity_cards,number'],
            'moved_at' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'],
            'direction' => ['required', 'in:issued,redeemed'],
            'points' => ['required', 'integer', 'min:1', 'max:10000000'],
        ], ['card_number.exists' => 'Questa carta non è registrata.']);
        $card = FidelityCard::query()->where('number', $data['card_number'])->firstOrFail();
        DB::transaction(function () use ($card, $data) {
            $movement = FidelityMovement::query()->create(['fidelity_card_id' => $card->id, 'moved_at' => $data['moved_at'], $data['direction'] => $data['points']]);
            ActivityLog::record('fidelity.points_added', $movement, [$data['direction'] => (int) $data['points']]);
        });

        return back()->with('status', $data['points'].' punti '.($data['direction'] === 'issued' ? 'emessi' : 'riscattati').' sulla carta '.$card->number.'.');
    }

    /** @return class-string<SharersPurchase|FidelityCard> */
    private function model(string $area): string
    {
        return $area === 'sharers' ? SharersPurchase::class : FidelityCard::class;
    }

    private function pending(Request $request, string $kind): array
    {
        $pending = $request->session()->get('data_import');
        abort_unless($pending && $pending['kind'] === $kind && Storage::disk('local')->exists('data-imports/'.$pending['token']), 404);

        return $pending;
    }
}
