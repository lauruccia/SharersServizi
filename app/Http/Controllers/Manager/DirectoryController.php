<?php

namespace App\Http\Controllers\Manager;

use App\Http\Controllers\Controller;
use App\Mail\TemporaryPasswordMail;
use App\Models\ActivityLog;
use App\Models\Agent;
use App\Models\Ambassador;
use App\Models\Area;
use App\Models\AreaHead;
use App\Models\Dealer;
use App\Models\User;
use App\Services\AccountProvisioner;
use App\Support\DealerProfile;
use App\Support\Region;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\Rule;

/** Inserimento, modifica ed eliminazione di dealer, aree, ambassador, agenti e capoarea. Le schede stanno nella pagina Rete (NetworkController). */
class DirectoryController extends Controller
{
    // --- Dealer ------------------------------------------------------------

    public function storeDealer(Request $request)
    {
        $dealer = DB::transaction(function () use ($request) {
            [$data, $lines] = $this->dealerData($request);
            $dealer = Dealer::query()->create($data);
            DealerProfile::syncLines($dealer, $lines);

            return $dealer;
        });
        ActivityLog::record('dealer.created', $dealer);

        return back()->with('status', 'Dealer "'.$dealer->business_name.'" inserito.');
    }

    public function updateDealer(Request $request, Dealer $dealer)
    {
        $before = $dealer->only(Dealer::AGENT_COLUMNS);
        DB::transaction(function () use ($request, $dealer) {
            [$data, $lines] = $this->dealerData($request, $dealer);
            $dealer->update($data);
            DealerProfile::syncLines($dealer, $lines);
        });
        $changes = $dealer->agentChanges($before);
        ActivityLog::record('dealer.updated', $dealer, $changes);

        return back()->with('status', 'Dealer "'.$dealer->business_name.'" aggiornato.'.($changes ? ' '.$dealer->agentsSummary().'.' : ''));
    }

    public function destroyDealer(Dealer $dealer)
    {
        if ($dealer->user_id || $dealer->orders()->exists()) {
            return back()->withErrors(['delete' => 'Questo dealer ha un accesso o degli ordini: non si elimina. Sospendi l\'accesso dalla pagina Rete.']);
        }
        ActivityLog::record('dealer.deleted', $dealer, ['name' => $dealer->business_name]);
        $dealer->delete();

        return back()->with('status', 'Dealer eliminato.');
    }

    /** @return array{0: array, 1: array} colonne del dealer e linee di business da salvare a parte */
    private function dealerData(Request $request, ?Dealer $dealer = null): array
    {
        $data = $request->validate([
            'business_name' => ['required', 'string', 'max:190'],
            'external_code' => ['nullable', 'string', 'max:60', Rule::unique('dealers', 'external_code')->ignore($dealer?->id)],
            'area_id' => ['nullable', 'exists:areas,id'],
            'ambassador_id' => ['nullable', 'exists:ambassadors,id'],
            'agent_id' => ['nullable', 'exists:agents,id'],
            'products_agent' => ['nullable', Rule::in(['same', 'none', ...Agent::query()->pluck('id')->map(fn ($id) => (string) $id)])],
            'region' => ['nullable', 'string', 'max:60'],
            'municipality' => ['nullable', 'string', 'max:120'],
            'email' => ['nullable', 'email', 'max:190'],
            'phone' => ['nullable', 'string', 'max:40'],
            ...DealerProfile::rules(false, true),
        ], DealerProfile::messages());
        $lines = array_intersect_key($data, array_flip(['business_lines_present', 'business_lines', 'new_business_line']));
        $data = DealerProfile::without($data) + DealerProfile::columns($data);

        if (array_key_exists('region', $data)) {
            $data['region'] = Region::clean($data['region']);
        }

        if (array_key_exists('products_agent', $data)) {
            $data += Dealer::productsAgentColumns($data['products_agent']);
            unset($data['products_agent']);
        }

        return [array_map(fn ($v) => $v === '' ? null : $v, $data), $lines];
    }

    // --- Aree e ambassador -------------------------------------------------

    public function storeArea(Request $request)
    {
        $data = $request->validate(['name' => ['required', 'string', 'max:190', 'unique:areas,name']]);
        $area = Area::query()->create($data);
        ActivityLog::record('area.created', $area);

        return back()->with('status', 'Area "'.$area->name.'" creata.');
    }

    public function updateArea(Request $request, Area $area)
    {
        $data = $request->validate(['name' => ['required', 'string', 'max:190', Rule::unique('areas', 'name')->ignore($area->id)]]);
        $area->update($data);

        return back()->with('status', 'Area aggiornata.');
    }

    public function destroyArea(Area $area)
    {
        ActivityLog::record('area.deleted', $area, ['name' => $area->name]);
        $area->delete(); // dealer e ambassador restano, senza area

        return back()->with('status', 'Area eliminata: i dealer collegati restano senza area.');
    }

    public function storeAmbassador(Request $request)
    {
        $data = $request->validate(['name' => ['required', 'string', 'max:190', 'unique:ambassadors,name'], 'area_id' => ['nullable', 'exists:areas,id']]);
        $ambassador = Ambassador::query()->create($data);
        ActivityLog::record('ambassador.created', $ambassador);

        return back()->with('status', 'Ambassador "'.$ambassador->name.'" creato.');
    }

    public function updateAmbassador(Request $request, Ambassador $ambassador)
    {
        $data = $request->validate(['name' => ['required', 'string', 'max:190', Rule::unique('ambassadors', 'name')->ignore($ambassador->id)], 'area_id' => ['nullable', 'exists:areas,id']]);
        $ambassador->update(['name' => $data['name'], 'area_id' => $data['area_id'] ?? null]);

        return back()->with('status', 'Ambassador aggiornato.');
    }

    public function destroyAmbassador(Ambassador $ambassador)
    {
        ActivityLog::record('ambassador.deleted', $ambassador, ['name' => $ambassador->name]);
        $ambassador->delete();

        return back()->with('status', 'Ambassador eliminato: i dealer collegati restano senza ambassador.');
    }

    // --- Agenti e capoarea (hanno un accesso: si creano con password provvisoria) -----

    public function storeAgent(Request $request, AccountProvisioner $provisioner)
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email', 'max:190', 'unique:users,email'],
            'phone' => ['nullable', 'string', 'max:40'],
            'region' => ['nullable', 'string', 'max:60'],
            'area_head_id' => ['nullable', 'exists:area_heads,id'],
            'billing_regime' => ['nullable', Rule::in(array_keys(Agent::BILLING_REGIMES))],
        ]);

        [$user, $password] = DB::transaction(function () use ($provisioner, $data) {
            [$user, $password] = $provisioner->createStaff(User::ROLE_AGENT, $data['name'], $data['email']);
            Agent::query()->create(['user_id' => $user->id, 'phone' => $data['phone'] ?? null, 'region' => Region::clean($data['region'] ?? null),
                'area_head_id' => $data['area_head_id'] ?? null, 'billing_regime' => $data['billing_regime'] ?? null]);

            return [$user, $password];
        });
        ActivityLog::record('user.agent_created', $user);
        Mail::to($user->email)->send(new TemporaryPasswordMail($user, $password));

        return back()->with('status', 'Agente creato: password provvisoria inviata a '.$user->email.'.');
    }

    public function updateAgent(Request $request, Agent $agent)
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email', 'max:190', Rule::unique('users', 'email')->ignore($agent->user_id)],
            'phone' => ['nullable', 'string', 'max:40'],
            'region' => ['nullable', 'string', 'max:60'],
            'area_head_id' => ['nullable', 'exists:area_heads,id'],
            'billing_regime' => ['nullable', Rule::in(array_keys(Agent::BILLING_REGIMES))],
        ]);
        DB::transaction(function () use ($agent, $data) {
            $agent->user->update(['name' => $data['name'], 'email' => $data['email']]);
            $agent->update(['phone' => $data['phone'] ?? null, 'region' => Region::clean($data['region'] ?? null),
                'area_head_id' => $data['area_head_id'] ?? null, 'billing_regime' => $data['billing_regime'] ?? null]);
        });
        ActivityLog::record('agent.updated', $agent);

        return back()->with('status', 'Agente aggiornato.');
    }

    public function updateAreaHead(Request $request, AreaHead $areaHead)
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email', 'max:190', Rule::unique('users', 'email')->ignore($areaHead->user_id)],
            'phone' => ['nullable', 'string', 'max:40'],
            'region' => ['nullable', 'string', 'max:60'],
            'billing_regime' => ['nullable', Rule::in(array_keys(AreaHead::BILLING_REGIMES))],
        ]);
        DB::transaction(function () use ($areaHead, $data) {
            $areaHead->user->update(['name' => $data['name'], 'email' => $data['email']]);
            $areaHead->update(['phone' => $data['phone'] ?? null, 'region' => Region::clean($data['region'] ?? null), 'billing_regime' => $data['billing_regime'] ?? null]);
        });
        ActivityLog::record('area_head.updated', $areaHead);

        return back()->with('status', 'Capoarea aggiornato.');
    }
}
