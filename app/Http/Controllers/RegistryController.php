<?php

namespace App\Http\Controllers;

use App\Mail\RegistrySubmittedMail;
use App\Models\ActivityLog;
use App\Models\Dealer;
use App\Models\DealerDocument;
use App\Services\RegistryDrafts;
use App\Support\DealerProfile;
use App\Support\Region;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\Rule;

/** Nuova anagrafica dealer: la compila l'agente (anche per i dealer arrivati dalla home) o, al suo posto, il back office. */
class RegistryController extends Controller
{
    public function create(Request $request, RegistryDrafts $drafts, ?Dealer $dealer = null)
    {
        $dealer = $this->authorizeDealer($request, $dealer);

        // Dopo un errore il modulo torna con lo stesso codice e ritrova gli allegati messi da parte; aperto da capo riparte pulito.
        $draft = is_string(old('draft')) ? old('draft') : RegistryDrafts::newKey();

        return view('registry.form', [
            'draft' => $draft,
            'kept' => $drafts->files($draft),
            'dealer' => $dealer ?? new Dealer,
            'existing' => $dealer?->documents->keyBy('type') ?? collect(),
        ]);
    }

    public function store(Request $request, RegistryDrafts $drafts, ?Dealer $dealer = null)
    {
        $dealer = $this->authorizeDealer($request, $dealer);
        $agent = $request->user()->agent;
        $backOffice = $request->user()->isBackOffice();
        $existing = $dealer?->documents->keyBy('type') ?? collect();
        $maxKb = config('effepi.upload_max_kb');
        // Il back office può correggere anche un'anagrafica già verificata: il dealer resta attivo.
        $wasActive = $dealer?->registry_completed_at !== null;

        $rules = [
            'business_name' => ['required', 'string', 'max:255'],
            'vat_number' => ['required', 'digits:11'],
            'sdi_code' => ['required', 'alpha_num', 'size:7'],
            'iban' => ['required', 'string', 'regex:/^IT\d{2}[A-Z]\d{10}[0-9A-Z]{12}$/i'],
            'pec' => ['required', 'email', 'max:255'],
            'legal_address' => ['required', 'string', 'max:255'],
            'operating_address' => ['required', 'string', 'max:255'],
            // L'email diventa quella di accesso del dealer: non può essere già di un altro utente.
            'email' => ['required', 'email', 'max:255', Rule::unique('users', 'email')->ignore($dealer?->user_id)],
            'legal_rep_mobile' => ['required', 'string', 'max:40'],
            'expected_sim' => ['required', 'integer', 'min:0', 'max:100000'],
            'expected_energy' => ['required', 'integer', 'min:0', 'max:100000'],
            'expected_fiber' => ['required', 'integer', 'min:0', 'max:100000'],
            'billing_regime' => ['required', Rule::in(array_keys(Dealer::BILLING_REGIMES))],
            // Territorio, titolare e linee di business: obbligatori per i dealer nuovi, da completare con calma per quelli già attivi.
            'region' => [$wasActive ? 'nullable' : 'required', 'string', 'max:60'],
            'municipality' => [$wasActive ? 'nullable' : 'required', 'string', 'max:120'],
            ...DealerProfile::rules(! $wasActive, $backOffice),
            'privacy' => $wasActive ? ['nullable'] : ['accepted'],
        ];
        // I file validi si mettono da parte subito: se un altro campo è sbagliato non vanno ricaricati.
        $fileRules = ['file', 'mimes:pdf,jpg,jpeg,png', 'max:'.$maxKb];
        $draft = $drafts->key($request);
        $request->merge(['draft' => $draft]);
        $drafts->keep($request, $draft, $fileRules);
        $kept = $drafts->files($draft);
        foreach (array_keys(DealerDocument::TYPES) as $type) {
            // Un documento già caricato non va ricaricato.
            $rules['documents.'.$type] = [$existing->has($type) || isset($kept[$type]) ? 'nullable' : 'required', ...$fileRules];
        }
        $data = $request->validate($rules, [
            'iban.regex' => 'L\'IBAN deve essere italiano, di 27 caratteri, senza spazi.',
            'region.required' => 'Scegli la regione del negozio.',
            'municipality.required' => 'Scrivi il comune del negozio.',
        ] + DealerProfile::messages(), collect(DealerDocument::TYPES)->mapWithKeys(fn ($label, $type) => ['documents.'.$type => mb_strtolower($label)])->all());

        $dealer = DB::transaction(function () use ($request, $dealer, $agent, $data, $wasActive, $drafts, $draft) {
            $dealer ??= new Dealer(['agent_id' => $agent?->id]);
            $fields = [
                'business_name' => $data['business_name'],
                'vat_number' => $data['vat_number'],
                'sdi_code' => strtoupper($data['sdi_code']),
                'iban' => strtoupper($data['iban']),
                'pec' => $data['pec'],
                'legal_address' => $data['legal_address'],
                'operating_address' => $data['operating_address'],
                'email' => $data['email'],
                'legal_rep_mobile' => $data['legal_rep_mobile'],
                'expected_sim' => $data['expected_sim'],
                'expected_energy' => $data['expected_energy'],
                'expected_fiber' => $data['expected_fiber'],
                'billing_regime' => $data['billing_regime'],
            ] + DealerProfile::columns($data);
            if (array_key_exists('region', $data)) {
                $fields['region'] = Region::clean($data['region']);
            }
            if (array_key_exists('municipality', $data)) {
                $fields['municipality'] = $data['municipality'];
            }
            if (! $wasActive) {
                $fields += [
                    'privacy_confirmed_at' => now(),
                    'registry_submitted_at' => now(),
                    'registry_submitted_by' => $request->user()->id,
                    // Un nuovo invio chiude l'eventuale richiesta di correzione del back office.
                    'registry_returned_at' => null,
                    'registry_returned_by' => null,
                    'registry_return_note' => null,
                ];
            }
            $dealer->fill($fields)->save();
            DealerProfile::syncLines($dealer, $data);

            // L'email dell'anagrafica è quella di accesso: se il dealer ha già un accesso, resta allineata.
            if ($dealer->user_id) {
                $dealer->user()->update(['email' => $data['email']]);
            }

            $drafts->attach($draft, $dealer, $request->user());

            return $dealer;
        });
        $drafts->forget($draft);

        ActivityLog::record($wasActive ? 'registry.updated' : 'registry.submitted', $dealer);
        if ($backOffice && $wasActive) {
            return redirect()->route('manager.network')->with('status', 'Dati di '.$dealer->business_name.' aggiornati.');
        }
        if ($backOffice) {
            return redirect()->route('manager.network')->with('status', 'Anagrafica di '.$dealer->business_name.' salvata: ora la trovi in Anagrafiche per la verifica e l\'attivazione.');
        }

        Mail::to(config('effepi.mail.affiliations'))->send(new RegistrySubmittedMail($dealer->load('agent.user')));

        return redirect()->route('agent.area')->with('status', 'Anagrafica di '.$dealer->business_name.' inviata: il back office la verifica e attiva il dealer.');
    }

    /** L'agente lavora solo sui dealer del suo portafoglio, finché l'anagrafica non è attiva; il back office su tutti, sempre. */
    private function authorizeDealer(Request $request, ?Dealer $dealer): ?Dealer
    {
        if ($dealer === null) {
            // Il back office compila sempre l'anagrafica di un dealer esistente (dalla pagina Rete).
            abort_if($request->user()->isBackOffice(), 404);

            return null;
        }
        abort_unless($request->user()->isBackOffice() || $dealer->agent_id === $request->user()->agent?->id, 403);
        abort_if($dealer->registry_completed_at !== null && ! $request->user()->isBackOffice(), 409, 'Anagrafica già verificata dal back office.');

        return $dealer->load('documents');
    }
}
