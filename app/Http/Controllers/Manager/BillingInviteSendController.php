<?php

namespace App\Http\Controllers\Manager;

use App\Http\Controllers\BillingInviteController;
use App\Http\Controllers\Controller;
use App\Mail\BillingInviteMail;
use App\Models\Agent;
use App\Models\AreaHead;
use App\Models\BillingInviteSend;
use App\Models\Dealer;
use App\Models\User;
use App\Services\BillingInvite;
use App\Services\ProductionReport;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Throwable;

/**
 * Invio degli inviti a fatturare a dealer (richiesta di Laura del 16/12/2026), agenti e capoarea (22/12/2026): l'admin sceglie il mese,
 * controlla gli importi (anteprima del documento) e clicca "Invia". Chi lo riceve lo trova nell'area riservata e per email,
 * e l'admin lo manda anche su WhatsApp con un clic (link wa.me già compilato).
 */
class BillingInviteSendController extends Controller
{
    /** Destinatari: chiave della pagina → etichette e campo del modulo. */
    public const KINDS = [
        'dealer' => ['label' => 'Dealer', 'to' => 'ai dealer', 'field' => 'dealers', 'route' => 'invites.dealer', 'choose' => 'Seleziona almeno un dealer.'],
        'agenti' => ['label' => 'Agenti', 'to' => 'agli agenti', 'field' => 'agents', 'route' => 'invites.agent', 'choose' => 'Seleziona almeno un agente.'],
        'capoarea' => ['label' => 'Capoarea', 'to' => 'ai capoarea', 'field' => 'area_heads', 'route' => 'invites.area-head', 'choose' => 'Seleziona almeno un capoarea.'],
    ];

    public function index(Request $request, BillingInvite $invites, ProductionReport $report)
    {
        $month = $this->month($request->query('mese'));
        $kind = self::kind($request->query('a'));
        $user = $request->user();
        $parties = $kind === 'dealer'
            ? BillingInviteController::dealersWithActivity($user, $month, $report)
            : $this->parties($kind, $user)->get()->sortBy(fn ($p) => mb_strtolower($p->user->name))->values();
        $rows = [];
        foreach ($parties as $party) {
            $doc = match ($kind) {
                'dealer' => $invites->forDealer($party, $month, $user),
                'agenti' => $invites->forAgent($party, $month),
                'capoarea' => $invites->forAreaHead($party, $month),
            };
            $s = BillingInviteSend::query()->where(BillingInviteSend::keyFor($party), $party->id)->whereDate('month', $month->toDateString())->first();
            if ($kind !== 'dealer' && ! $s && $doc['billing']['taxable'] === 0 && ! $doc['deferred']) {
                continue; // nessun compenso nel mese
            }
            $rows[] = [
                'party' => $party,
                'name' => BillingInviteSend::nameOf($party),
                'sub' => $kind === 'capoarea' ? null : ($kind === 'dealer' ? $party->agent?->user?->name : $party->areaHead?->user?->name),
                'billing' => $doc['billing'],
                'regime' => $doc['regime'],
                'deferred' => $doc['deferred'], // storni che passano al mese dopo
                'email' => BillingInviteSend::emailFor($party),
                'whatsapp' => BillingInviteSend::whatsappNumber($party),
                'sent' => $s,
                // Importi cambiati dopo l'invio (nuovo import, storno, rettifica, piano): va reinviato.
                'changed' => $s && ($s->taxable_cents !== $doc['billing']['taxable'] || $s->regime !== $doc['regime']),
            ];
        }

        return view('manager.billing-invites', [
            'month' => $month,
            'kind' => $kind,
            'kinds' => self::KINDS,
            'rows' => $rows,
        ]);
    }

    public function send(Request $request, BillingInvite $invites)
    {
        $kind = self::kind($request->input('a'));
        $field = self::KINDS[$kind]['field'];
        $data = $request->validate([
            'mese' => ['required', 'date_format:Y-m'],
            $field => ['required', 'array', 'min:1'],
            $field.'.*' => ['integer'],
        ], [$field.'.required' => self::KINDS[$kind]['choose']]);
        $month = $this->month($data['mese']);
        $user = $request->user();

        $done = 0;
        $emailed = 0;
        $problems = [];
        foreach ($this->parties($kind, $user)->whereIn('id', $data[$field])->get() as $party) {
            $doc = $invites->document($party, $month, $user);
            $b = $doc['billing'];
            $key = BillingInviteSend::keyFor($party);
            $send = BillingInviteSend::query()->where($key, $party->id)->whereDate('month', $month->toDateString())->first()
                ?? new BillingInviteSend([$key => $party->id, 'month' => $month]);
            $send->fill([
                'reference' => $doc['reference'], 'regime' => $doc['regime'],
                'taxable_cents' => $b['taxable'], 'vat_cents' => $b['vat'], 'withholding_cents' => $b['withholding'], 'net_cents' => $b['net'],
                'payload' => BillingInviteSend::payloadFrom($doc),
                'version' => $send->exists ? $send->version + 1 : 1,
                'sent_by' => $user->id, 'sent_at' => now(),
                'email_to' => BillingInviteSend::emailFor($party), 'emailed_at' => null, 'email_error' => null,
                'whatsapp_to' => BillingInviteSend::whatsappNumber($party), 'whatsapp_at' => null, 'viewed_at' => null,
            ])->save();
            $done++;

            $name = BillingInviteSend::nameOf($party);
            if (! $send->email_to) {
                $problems[] = $name.': manca l\'email';

                continue;
            }
            try {
                Mail::to($send->email_to)->send(new BillingInviteMail($send));
                $send->update(['emailed_at' => now()]);
                $emailed++;
            } catch (Throwable $e) {
                Log::warning('Invito a fatturare: email non partita', ['send' => $send->id, 'error' => $e->getMessage()]);
                $send->update(['email_error' => mb_substr($e->getMessage(), 0, 250)]);
                $problems[] = $name.': email non partita';
            }
        }

        $status = ($done === 1 ? '1 invito inviato' : $done.' inviti inviati').' nell\'area riservata, '
            .($emailed === 1 ? '1 email partita' : $emailed.' email partite').'. Ora puoi mandarli anche su WhatsApp con il pulsante verde.';

        return redirect()->route('manager.billing-invites', array_filter(['mese' => $month->format('Y-m'), 'a' => $kind === 'dealer' ? null : $kind]))
            ->with('status', $status)->with('problems', $problems);
    }

    /** Segna il WhatsApp come mandato e apre wa.me con il messaggio già scritto. */
    public function whatsapp(BillingInviteSend $send)
    {
        $url = $send->whatsappUrl();
        abort_unless($url, 404);
        $send->update(['whatsapp_at' => now()]);

        return redirect()->away($url);
    }

    private function parties(string $kind, User $user)
    {
        return match ($kind) {
            'dealer' => Dealer::query()->visibleTo($user)->with('user'),
            'agenti' => Agent::query()->visibleTo($user)->with(['user', 'areaHead.user']),
            'capoarea' => AreaHead::query()->visibleTo($user)->with('user'),
        };
    }

    private static function kind(mixed $value): string
    {
        return is_string($value) && isset(self::KINDS[$value]) ? $value : 'dealer';
    }

    private function month(?string $value): Carbon
    {
        return BillingInviteController::parseMonth($value && preg_match('/^\d{4}-\d{2}$/', $value) ? $value : now()->subMonth()->format('Y-m'));
    }
}
