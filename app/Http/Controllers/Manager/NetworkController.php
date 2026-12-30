<?php

namespace App\Http\Controllers\Manager;

use App\Http\Controllers\Controller;
use App\Mail\CredentialsMail;
use App\Mail\TemporaryPasswordMail;
use App\Models\ActivityLog;
use App\Models\Agent;
use App\Models\Ambassador;
use App\Models\Area;
use App\Models\AreaHead;
use App\Models\BusinessLine;
use App\Models\Dealer;
use App\Models\User;
use App\Services\AccountProvisioner;
use App\Services\AgentLines;
use App\Services\DealerExport;
use App\Support\DealerFilters;
use App\Support\Region;
use App\Support\TableDownload;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\Rule;

/** La rete: dealer, agenti, capoarea, aree, ambassador e accessi interni, in un'unica pagina a schede. */
class NetworkController extends Controller
{
    public const TABS = [
        'dealer' => 'Dealer',
        'agenti' => 'Agenti',
        'capoarea' => 'Capoarea',
        'aree' => 'Aree',
        'ambassador' => 'Ambassador',
        'accessi' => 'Accessi interni',
    ];

    public function index(Request $request, string $tab = 'dealer')
    {
        abort_unless(isset(self::TABS[$tab]), 404);
        $q = trim((string) $request->query('q'));

        $data = ['tab' => $tab, 'tabs' => self::TABS, 'q' => $q];

        switch ($tab) {
            case 'dealer':
                $data['filters'] = $filters = DealerFilters::from($request);
                $data['filterOptions'] = DealerFilters::options();
                $data['lineCounts'] = $filters->lineCounts();
                $data['lineOptions'] = BusinessLine::options();
                $data['customLines'] = BusinessLine::query()->withCount('dealers')->orderBy('name')->get();
                $data['items'] = $filters->apply(Dealer::query())->with(['user', 'agent.user', 'productsAgent.user', 'area', 'ambassador', 'customLines'])
                    ->orderBy('business_name')->paginate(50)->withQueryString();
                $data['agents'] = Agent::query()->with('user')->get()->sortBy('user.name');
                $data['areas'] = Area::query()->orderBy('name')->get();
                $data['ambassadors'] = Ambassador::query()->orderBy('name')->get();
                break;
            case 'agenti':
                $agents = Agent::query()->with(['user', 'areaHead.user'])->withCount('dealers')->get()->sortBy('user.name');
                // Un agente è su una linea se segue almeno un dealer che ce l'ha.
                $data['agentLines'] = $agentLines = app(AgentLines::class)->counts();
                $data['line'] = $line = DealerFilters::from($request)->line;
                $data['lineCounts'] = ['' => $agents->count()] + collect(DealerFilters::lines())
                    ->map(fn ($label, $key) => $agents->filter(fn (Agent $a) => isset($agentLines[$a->id][$key]))->count())->all();
                $data['items'] = $line ? $agents->filter(fn (Agent $a) => isset($agentLines[$a->id][$line])) : $agents;
                $data['areaHeads'] = AreaHead::query()->with('user')->get()->sortBy('user.name');
                break;
            case 'capoarea':
                $data['items'] = AreaHead::query()->with('user')->withCount('agents')->get()->sortBy('user.name');
                break;
            case 'aree':
                $data['items'] = Area::query()->withCount(['dealers', 'ambassadors'])->orderBy('name')->get();
                break;
            case 'ambassador':
                $data['items'] = Ambassador::query()->with('area')->withCount('dealers')->orderBy('name')->get();
                $data['areas'] = Area::query()->orderBy('name')->get();
                break;
            case 'accessi':
                $data['items'] = User::query()->whereIn('role', [User::ROLE_SUPERADMIN, User::ROLE_ADMIN])->orderBy('name')->get();
                $data['creatableRoles'] = collect($request->user()->creatableStaffRoles())
                    ->mapWithKeys(fn ($role) => [$role => User::ROLE_LABELS[$role]]);
                break;
        }

        return view('manager.network', $data);
    }

    /** Anagrafiche dei dealer in Excel o CSV, con gli stessi filtri della pagina Rete. */
    public function exportDealers(Request $request, DealerExport $export)
    {
        $filters = DealerFilters::from($request);
        $rows = $export->rows($filters);
        if (count($rows) === 1) {
            return back()->withErrors(['export' => 'Nessun dealer con questi filtri: non c\'è niente da esportare.']);
        }
        $format = $request->query('formato') === 'csv' ? 'csv' : 'xlsx';
        // Il file contiene dati personali: resta scritto chi lo ha scaricato e con quali filtri.
        ActivityLog::record('dealer.exported', null, ['rows' => count($rows) - 1, 'format' => $format] + $filters->query());

        return TableDownload::response($rows, 'anagrafiche-dealer'.($filters->line ? '-'.$filters->line : '').'-'.now()->format('Y-m-d'), $format);
    }

    /** Anagrafiche dei soli dealer spuntati nella pagina Rete, anche in pagine diverse dell'elenco. */
    public function exportSelected(Request $request, DealerExport $export)
    {
        // Gli id arrivano in un campo solo: con molte spunte non si supera il limite di campi del server.
        $data = $request->validate(['dealer_ids' => ['required', 'string', 'max:100000', 'regex:/^\d{1,18}(,\d{1,18})*$/'], 'formato' => ['nullable', 'in:xlsx,csv']],
            ['dealer_ids.*' => 'Spunta almeno un dealer da esportare.']);
        $ids = array_values(array_unique(array_map('intval', explode(',', $data['dealer_ids']))));
        $rows = $export->rows($ids);
        if (count($rows) === 1) {
            return back()->withErrors(['export' => 'I dealer selezionati non ci sono più: ricarica la pagina e spuntali di nuovo.']);
        }
        $format = $data['formato'] ?? 'xlsx';
        ActivityLog::record('dealer.exported', null, ['rows' => count($rows) - 1, 'format' => $format, 'dealers' => $ids]);

        return TableDownload::response($rows, 'anagrafiche-dealer-selezionati-'.now()->format('Y-m-d'), $format);
    }

    public function assign(Request $request, Dealer $dealer)
    {
        $data = $request->validate([
            'agent_id' => ['nullable', 'exists:agents,id'],
            'products_agent' => ['nullable', Rule::in(['same', 'none', ...Agent::query()->pluck('id')->map(fn ($id) => (string) $id)])],
        ]);
        $changes = ['agent_id' => $data['agent_id'] ?? null];
        if (array_key_exists('products_agent', $data)) {
            $changes += Dealer::productsAgentColumns($data['products_agent']);
        }
        $before = $dealer->only(Dealer::AGENT_COLUMNS);
        $dealer->update($changes);
        ActivityLog::record('dealer.assigned', $dealer, $changes + $dealer->agentChanges($before));

        return back()->with('status', 'Agenti di '.$dealer->business_name.' aggiornati. '.$dealer->agentsSummary().'.');
    }

    /** Segna se il dealer ha lo store online Sharers: solo chi lo ha vede "Gestisci il tuo store". */
    public function setSharersStore(Request $request, Dealer $dealer)
    {
        $data = $request->validate(['has_store' => ['required', 'boolean']]);
        $dealer->update(['has_sharers_store' => (bool) $data['has_store']]);
        ActivityLog::record('dealer.sharers_store', $dealer, ['has_store' => $dealer->has_sharers_store]);

        return back()->with('status', $dealer->business_name.($dealer->has_sharers_store ? ' ora ha lo store Sharers.' : ' ora risulta senza store Sharers.'));
    }

    public function assignAreaHead(Request $request, Agent $agent)
    {
        $data = $request->validate(['area_head_id' => ['nullable', 'exists:area_heads,id']]);
        $agent->update(['area_head_id' => $data['area_head_id'] ?? null]);
        ActivityLog::record('agent.area_head_assigned', $agent, ['area_head_id' => $agent->area_head_id]);

        return back()->with('status', 'Capoarea di '.$agent->user->name.' aggiornato.');
    }

    /** Crea un accesso interno: il superadmin crea admin e capoarea, l'admin solo capoarea. */
    public function storeStaff(Request $request, AccountProvisioner $provisioner)
    {
        $allowed = $request->user()->creatableStaffRoles();
        abort_if($allowed === [], 403);
        $data = $request->validate([
            'role' => ['required', Rule::in($allowed)],
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email', 'max:190', 'unique:users,email'],
            'phone' => [Rule::requiredIf($request->input('role') === User::ROLE_AREA_HEAD), 'nullable', 'string', 'max:40'],
            'region' => ['nullable', 'string', 'max:60'],
            'billing_regime' => ['nullable', Rule::in(array_keys(AreaHead::BILLING_REGIMES))],
        ]);

        [$user, $password] = $provisioner->createStaff($data['role'], $data['name'], $data['email'], [
            'phone' => $data['phone'] ?? null,
            'region' => Region::clean($data['region'] ?? null),
            'billing_regime' => $data['billing_regime'] ?? null,
        ]);
        ActivityLog::record('user.staff_created', $user, ['role' => $user->role]);
        Mail::to($user->email)->send(new TemporaryPasswordMail($user, $password));

        return back()->with('status', $user->roleLabel().' creato: password provvisoria inviata a '.$user->email.'.');
    }

    /** Nuova password provvisoria, per chi l'ha persa o non ha mai fatto il primo accesso. */
    public function resendPassword(User $user, AccountProvisioner $provisioner)
    {
        abort_unless(request()->user()->canManageUser($user), 403);
        $password = $provisioner->resetTemporaryPassword($user);
        ActivityLog::record('user.temporary_password', $user);
        Mail::to($user->email)->send(new TemporaryPasswordMail($user, $password));

        return back()->with('status', 'Nuova password provvisoria inviata a '.$user->email.'.');
    }

    /** Crea l'accesso a un dealer che non ce l'ha ancora (anche prima dell'attivazione) e gli invia le credenziali. */
    public function createDealerAccess(Dealer $dealer, AccountProvisioner $provisioner)
    {
        abort_if($dealer->user_id !== null, 409, 'Il dealer ha già un accesso: usa "Invia nuova password provvisoria".');
        if (! $dealer->email) {
            return back()->withErrors(['access' => $dealer->business_name.' non ha un\'email: completa i dati prima.']);
        }
        if (User::query()->where('email', $dealer->email)->exists()) {
            return back()->withErrors(['access' => 'Esiste già un accesso con l\'email '.$dealer->email.': correggi i dati del dealer.']);
        }
        [$user, $password] = $provisioner->createForDealer($dealer);
        ActivityLog::record('user.dealer_access_created', $user);
        Mail::to($user->email)->send(new CredentialsMail($user, $password));

        return back()->with('status', 'Credenziali inviate a '.$user->email.' (nome utente: '.$user->username.').');
    }

    public function toggleActive(User $user)
    {
        abort_unless(request()->user()->canManageUser($user), 403);
        $user->update(['active' => ! $user->active]);
        ActivityLog::record($user->active ? 'user.enabled' : 'user.disabled', $user);

        return back()->with('status', 'Accesso di '.$user->name.' '.($user->active ? 'riattivato' : 'sospeso').'.');
    }
}
