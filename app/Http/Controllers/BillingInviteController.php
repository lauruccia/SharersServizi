<?php

namespace App\Http\Controllers;

use App\Models\Agent;
use App\Models\Dealer;
use App\Services\BillingInvite;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

/**
 * Invito a fatturare del mese, in una pagina da stampare o salvare in PDF dal browser.
 * Ognuno vede solo gli inviti di chi sta sotto di lui (scope visibleTo), mai di chi sta sopra.
 */
class BillingInviteController extends Controller
{
    public function agent(Request $request, Agent $agent, string $month, BillingInvite $invites)
    {
        abort_unless(Agent::query()->visibleTo($request->user())->whereKey($agent->id)->exists(), 404);
        $month = $this->month($month);

        return view('billing.invite', $invites->forAgent($agent->load('user'), $month) + [
            'month' => $month,
            'kind' => 'agente',
            'recipient' => ['name' => $agent->user->name, 'rows' => array_filter([$agent->user->email, $agent->phone, $agent->region])],
            'regimes' => Agent::BILLING_REGIMES,
            'reference' => 'AG'.$agent->id.'-'.$month->format('Ym'),
        ]);
    }

    public function dealer(Request $request, Dealer $dealer, string $month, BillingInvite $invites)
    {
        abort_unless(Dealer::query()->visibleTo($request->user())->whereKey($dealer->id)->exists(), 404);
        $month = $this->month($month);

        return view('billing.invite', $invites->forDealer($dealer, $month, $request->user()) + [
            'month' => $month,
            'kind' => 'dealer',
            'recipient' => ['name' => $dealer->business_name, 'rows' => array_filter([
                $dealer->legal_address ?: $dealer->operating_address,
                $dealer->vat_number ? 'P.IVA '.$dealer->vat_number : null,
                $dealer->sdi_code ? 'Codice SDI '.$dealer->sdi_code : null,
                $dealer->pec ? 'PEC '.$dealer->pec : null,
            ])],
            'regimes' => [
                'standard' => 'Ordinario (imponibile + IVA)',
                'ritenuta_ridotta' => 'Ritenuta d\'acconto 23% sul 20%',
                'forfettario' => 'Forfettario (solo imponibile)',
            ],
            'reference' => 'DL'.$dealer->id.'-'.$month->format('Ym'),
        ]);
    }

    private function month(string $value): Carbon
    {
        abort_unless(preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $value) === 1, 404);

        return Carbon::createFromFormat('Y-m-d', $value.'-01')->startOfDay();
    }
}
