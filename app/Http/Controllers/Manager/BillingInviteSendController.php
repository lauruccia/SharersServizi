<?php

namespace App\Http\Controllers\Manager;

use App\Http\Controllers\BillingInviteController;
use App\Http\Controllers\Controller;
use App\Mail\BillingInviteMail;
use App\Models\BillingInviteSend;
use App\Models\Dealer;
use App\Services\BillingInvite;
use App\Services\ProductionReport;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Throwable;

/**
 * Invio degli inviti a fatturare ai dealer (richiesta di Laura del 16/12/2026): l'admin sceglie il mese,
 * controlla gli importi (anteprima del documento) e clicca "Invia". Il dealer lo trova nell'area riservata,
 * lo riceve per email e l'admin lo manda anche su WhatsApp con un clic (link wa.me già compilato).
 */
class BillingInviteSendController extends Controller
{
    public function index(Request $request, BillingInvite $invites, ProductionReport $report)
    {
        $month = $this->month($request->query('mese'));
        $sent = BillingInviteSend::query()->whereDate('month', $month->toDateString())->get()->keyBy('dealer_id');
        $rows = [];
        foreach (BillingInviteController::dealersWithActivity($request->user(), $month, $report) as $dealer) {
            $doc = $invites->forDealer($dealer, $month, $request->user());
            $s = $sent->get($dealer->id);
            $rows[] = [
                'dealer' => $dealer,
                'billing' => $doc['billing'],
                'regime' => $doc['regime'],
                'email' => BillingInviteSend::emailFor($dealer),
                'whatsapp' => BillingInviteSend::whatsappNumber($dealer),
                'sent' => $s?->setRelation('dealer', $dealer),
                // Importi cambiati dopo l'invio (nuovo import, rettifica, piano): va reinviato.
                'changed' => $s && ($s->taxable_cents !== $doc['billing']['taxable'] || $s->regime !== $doc['regime']),
            ];
        }

        return view('manager.billing-invites', [
            'month' => $month,
            'rows' => $rows,
            'months' => collect(range(0, 11))->map(fn ($i) => now()->startOfMonth()->subMonths($i)),
        ]);
    }

    public function send(Request $request, BillingInvite $invites)
    {
        $data = $request->validate([
            'mese' => ['required', 'date_format:Y-m'],
            'dealers' => ['required', 'array', 'min:1'],
            'dealers.*' => ['integer'],
        ], ['dealers.required' => 'Seleziona almeno un dealer.']);
        $month = $this->month($data['mese']);
        $user = $request->user();

        $done = 0;
        $emailed = 0;
        $problems = [];
        foreach (Dealer::query()->visibleTo($user)->with('user')->whereIn('id', $data['dealers'])->get() as $dealer) {
            $doc = $invites->dealerDocument($dealer, $month, $user);
            $b = $doc['billing'];
            $send = BillingInviteSend::query()->where('dealer_id', $dealer->id)->whereDate('month', $month->toDateString())->first()
                ?? new BillingInviteSend(['dealer_id' => $dealer->id, 'month' => $month]);
            $send->fill([
                'reference' => $doc['reference'], 'regime' => $doc['regime'],
                'taxable_cents' => $b['taxable'], 'vat_cents' => $b['vat'], 'withholding_cents' => $b['withholding'], 'net_cents' => $b['net'],
                'payload' => BillingInviteSend::payloadFrom($doc),
                'version' => $send->exists ? $send->version + 1 : 1,
                'sent_by' => $user->id, 'sent_at' => now(),
                'email_to' => BillingInviteSend::emailFor($dealer), 'emailed_at' => null, 'email_error' => null,
                'whatsapp_to' => BillingInviteSend::whatsappNumber($dealer), 'whatsapp_at' => null, 'viewed_at' => null,
            ])->save();
            $send->setRelation('dealer', $dealer);
            $done++;

            if (! $send->email_to) {
                $problems[] = $dealer->business_name.': manca l\'email';

                continue;
            }
            try {
                Mail::to($send->email_to)->send(new BillingInviteMail($send));
                $send->update(['emailed_at' => now()]);
                $emailed++;
            } catch (Throwable $e) {
                Log::warning('Invito a fatturare: email non partita', ['send' => $send->id, 'error' => $e->getMessage()]);
                $send->update(['email_error' => mb_substr($e->getMessage(), 0, 250)]);
                $problems[] = $dealer->business_name.': email non partita';
            }
        }

        $status = ($done === 1 ? '1 invito inviato' : $done.' inviti inviati').' nell\'area riservata, '
            .($emailed === 1 ? '1 email partita' : $emailed.' email partite').'. Ora puoi mandarli anche su WhatsApp con il pulsante verde.';

        return redirect()->route('manager.billing-invites', ['mese' => $month->format('Y-m')])
            ->with('status', $status)->with('problems', $problems);
    }

    /** Segna il WhatsApp come mandato e apre wa.me con il messaggio già scritto. */
    public function whatsapp(BillingInviteSend $send)
    {
        $url = $send->load('dealer')->whatsappUrl();
        abort_unless($url, 404);
        $send->update(['whatsapp_at' => now()]);

        return redirect()->away($url);
    }

    private function month(?string $value)
    {
        return BillingInviteController::parseMonth($value && preg_match('/^\d{4}-\d{2}$/', $value) ? $value : now()->subMonth()->format('Y-m'));
    }
}
