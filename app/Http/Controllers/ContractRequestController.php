<?php

namespace App\Http\Controllers;

use App\Mail\ContractRequestMail;
use App\Models\ActivityLog;
use App\Models\BillComparison;
use App\Models\ContractRequest;
use App\Models\ContractRequestFile;
use App\Services\ContractDrafts;
use App\Support\CustomerCall;
use App\Support\Iban;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Throwable;

/** "Invio documenti per contratti" (Assistenza del dealer): il dealer manda una pratica al back office e ne segue lo stato. */
class ContractRequestController extends Controller
{
    public function __construct(private readonly ContractDrafts $drafts) {}

    public function index(Request $request)
    {
        return view('contracts.index', [
            'contracts' => ContractRequest::query()->where('dealer_id', $request->user()->dealer()->firstOrFail()->id)->latest('id')->paginate(30),
        ]);
    }

    public function create(Request $request)
    {
        $key = old('draft') ?: (string) \Illuminate\Support\Str::uuid();
        $earliest = CustomerCall::earliest();

        return view('contracts.create', [
            'comparison' => $this->comparison($request, old('confronto', $request->query('confronto'))),
            'dealer' => $request->user()->dealer()->firstOrFail(),
            'draft' => $key,
            'kept' => $this->drafts->files($key),
            'earliest' => $earliest,
            'days' => CustomerCall::days($earliest),
            'slots' => CustomerCall::slots(),
        ]);
    }

    /** Confronto del comparatore bollette da cui parte la pratica: solo del dealer e non ancora diventato contratto. */
    private function comparison(Request $request, mixed $id): ?BillComparison
    {
        return is_numeric($id)
            ? BillComparison::query()->where('dealer_id', $request->user()->dealer()->firstOrFail()->id)->whereNull('contract_request_id')->find((int) $id)
            : null;
    }

    public function store(Request $request)
    {
        $dealer = $request->user()->dealer()->firstOrFail();
        $key = $this->drafts->key($request);
        // I file validi si mettono da parte subito: se un altro campo è sbagliato non vanno ricaricati.
        $this->drafts->keep($request, $key);
        $kept = $this->drafts->files($key);

        $services = array_values(array_intersect(array_keys(ContractRequest::SERVICES), array_filter((array) $request->input('services'), 'is_string')));
        $business = $request->input('kind') === 'business';
        $has = fn (string $s) => in_array($s, $services, true);
        $voice = ! $business && $has('fibra') && ($has('luce') || $has('gas'));
        $request->merge(['draft' => $key, 'services' => $services, 'iban' => Iban::clean(is_string($request->input('iban')) ? $request->input('iban') : ''),
            'sdi_code' => strtoupper(trim(is_string($request->input('sdi_code')) ? $request->input('sdi_code') : ''))]);

        $rules = [
            'kind' => ['required', Rule::in(['consumer', 'business'])],
            'customer_name' => ['required', 'string', 'max:190'],
            'sdi_code' => $business ? ['required', 'regex:/^[A-Z0-9]{7}$/'] : ['nullable'],
            'phone' => ['required', 'string', 'max:40', 'regex:/^[0-9+ .\/-]{6,40}$/'],
            'email' => ['required', 'email', 'max:190'],
            'services' => ['required', 'array', 'min:1'],
            'type_luce' => [$has('luce') ? 'required' : 'nullable', Rule::in(ContractRequest::ENERGY_TYPES)],
            'type_gas' => [$has('gas') ? 'required' : 'nullable', Rule::in(ContractRequest::ENERGY_TYPES)],
            'type_sim' => [$has('sim') ? 'required' : 'nullable', Rule::in(ContractRequest::SIM_TYPES)],
            'type_fibra' => [$voice ? 'required' : 'nullable', Rule::in(ContractRequest::VOICE_TYPES)],
            'payment' => ['required', Rule::in($business ? ['iban'] : array_keys(ContractRequest::PAYMENTS))],
            'iban' => $request->input('payment') === 'iban'
                ? ['required', fn ($attribute, $value, $fail) => Iban::valid($value) || $fail('L\'IBAN non è corretto: 27 caratteri, inizia con IT.')] : ['nullable'],
            'identity_document' => ['required', Rule::in(array_keys(ContractRequest::IDENTITY))],
            'call_day' => ['required', 'date_format:Y-m-d'],
            'call_time' => ['required', Rule::in(CustomerCall::slots())],
            'notes' => ['nullable', 'string', 'max:2000'],
            'informed' => ['accepted'],
            'authorized' => ['accepted'],
        ];
        $needed = ContractRequest::requiredDocuments($services, $business, $request->input('identity_document'), $request->input('type_sim'));
        foreach (array_keys(ContractRequest::DOCUMENTS) as $type) {
            $rules['documents.'.$type] = [in_array($type, $needed, true) && ! isset($kept[$type]) ? 'required' : 'nullable', 'array', 'max:'.ContractDrafts::MAX_FILES];
            $rules['documents.'.$type.'.*'] = ContractDrafts::rules();
        }
        $data = $request->validate($rules, [
            'sdi_code.required' => 'Il codice SDI serve per i contratti business.',
            'sdi_code.regex' => 'Il codice SDI ha 7 caratteri tra lettere e numeri.',
            'services.required' => 'Scegli almeno un servizio.',
            'type_luce.required' => 'Luce: scegli il tipo di attivazione.',
            'type_gas.required' => 'Gas: scegli il tipo di attivazione.',
            'type_sim.required' => 'SIM: scegli portabilità o nuovo numero.',
            'type_fibra.required' => 'Fibra: scegli con o senza chiamate.',
            'payment.required' => 'Scegli la modalità di pagamento.',
            'payment.in' => 'Per i contratti business il pagamento è solo con IBAN.',
            'iban.required' => 'Scrivi l\'IBAN del cliente.',
            'identity_document.required' => 'Scegli il tipo di documento d\'identità.',
            'informed.accepted' => 'Conferma di aver informato il cliente.',
            'authorized.accepted' => 'Serve la tua autorizzazione al caricamento su Optimaster.',
        ], ['customer_name' => $business ? 'ragione sociale' : 'nome e cognome del cliente', 'phone' => 'telefono del cliente', 'email' => 'email del cliente',
            'call_day' => 'giorno della chiamata', 'call_time' => 'ora della chiamata']
            + collect(ContractRequest::DOCUMENTS)->flatMap(fn ($d, $type) => ['documents.'.$type => mb_strtolower($d[0]), 'documents.'.$type.'.*' => mb_strtolower($d[0])])->all());

        $callAt = Carbon::createFromFormat('Y-m-d H:i', $data['call_day'].' '.$data['call_time'])->startOfMinute();
        if (! CustomerCall::isAvailable($callAt)) {
            return back()->withInput()->withErrors(['call_day' => 'La chiamata si può fissare dal '.CustomerCall::earliest()->translatedFormat('l j F').' alle '.CustomerCall::earliest()->format('H:i').', nei giorni lavorativi.']);
        }

        $contract = DB::transaction(function () use ($data, $dealer, $request, $services, $business, $voice, $callAt, $key, $needed) {
            $contract = ContractRequest::query()->create([
                'dealer_id' => $dealer->id, 'user_id' => $request->user()->id, 'is_business' => $business,
                'customer_name' => trim($data['customer_name']), 'sdi_code' => $business ? $data['sdi_code'] : null,
                'phone' => trim($data['phone']), 'email' => trim($data['email']),
                'services' => collect($services)->mapWithKeys(fn ($s) => [$s => match ($s) {
                    'luce' => $data['type_luce'], 'gas' => $data['type_gas'], 'sim' => $data['type_sim'],
                    'fibra' => $business ? 'telefonate illimitate incluse' : ($voice ? $data['type_fibra'] : null),
                }])->all(),
                'payment' => $data['payment'], 'iban' => $data['payment'] === 'iban' ? $data['iban'] : null,
                'identity_document' => $data['identity_document'], 'call_at' => $callAt, 'notes' => $data['notes'] ?? null,
                'status' => 'ricevuta', 'authorized_at' => now(),
            ]);
            $this->drafts->attach($key, $contract, [...$needed, 'altro']);
            $this->comparison($request, $request->input('confronto'))?->update(['contract_request_id' => $contract->id]);

            return $contract;
        });
        $this->drafts->forget($key);
        ActivityLog::record('contract.sent', $contract);
        $sent = self::notify($contract, true, 'Nuovi documenti per un contratto');

        return redirect()->route('contracts.show', $contract)->with('status', 'Pratica inviata al back office: qui ne segui lo stato.'
            .($sent ? '' : ' L\'avviso per email non è partito, ma il back office la vede già nel portale.'));
    }

    public function show(Request $request, ContractRequest $contract)
    {
        abort_unless($contract->visibleTo($request->user()), 403);

        return view('contracts.show', ['contract' => $contract->load('files', 'dealer'), 'back' => false]);
    }

    /** Documenti aggiunti dopo l'invio (li ha chiesti il back office o mancava una pagina). */
    public function addFiles(Request $request, ContractRequest $contract)
    {
        abort_unless($contract->visibleTo($request->user()), 403);
        abort_unless($contract->isOpen(), 409, 'Pratica già chiusa.');
        $data = $request->validate([
            'type' => ['required', Rule::in(array_keys(ContractRequest::DOCUMENTS))],
            'files' => ['required', 'array', 'max:'.ContractDrafts::MAX_FILES],
            'files.*' => ContractDrafts::rules(),
        ], ['files.required' => 'Scegli almeno un file.']);
        foreach ($request->file('files') as $file) {
            $contract->files()->create(['type' => $data['type'], 'path' => $file->store('contract-requests/'.$contract->id, 'local'),
                'original_name' => mb_substr($file->getClientOriginalName(), 0, 200)]);
        }
        if ($contract->status === 'da_integrare') {
            $contract->update(['status' => 'ricevuta']);
        }
        ActivityLog::record('contract.files_added', $contract, ['type' => $data['type']]);
        self::notify($contract, true, 'Documenti aggiunti a una pratica');

        return back()->with('status', 'Documenti aggiunti: il back office è avvisato.');
    }

    /** Apre un documento: solo il dealer della pratica e il back office, e ogni apertura resta nel registro. */
    public function file(Request $request, ContractRequestFile $file)
    {
        abort_unless($file->contractRequest->visibleTo($request->user()), 403);
        abort_unless(Storage::disk('local')->exists($file->path), 404);
        ActivityLog::record('contract.document_opened', $file->contractRequest, ['type' => $file->type]);

        return Storage::disk('local')->response($file->path, $file->original_name, ['Cache-Control' => 'private, no-store']);
    }

    /** L'email è solo un avviso: se non parte, la pratica resta comunque nel portale. */
    public static function notify(ContractRequest $contract, bool $toStaff, string $headline): bool
    {
        $to = $toStaff ? config('effepi.mail.backoffice') : ($contract->user?->email ?: $contract->dealer->email);
        if (! $to) {
            return false;
        }
        try {
            Mail::to($to)->send(new ContractRequestMail($contract->loadMissing('dealer'), $toStaff, $headline));

            return true;
        } catch (Throwable $e) {
            report($e);

            return false;
        }
    }
}
