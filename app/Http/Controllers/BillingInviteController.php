<?php

namespace App\Http\Controllers;

use App\Models\Agent;
use App\Models\AreaHead;
use App\Models\BillingInviteSend;
use App\Models\Dealer;
use App\Models\OperatorContract;
use App\Models\OptimaDealerInvite;
use App\Models\User;
use App\Services\BillingInvite;
use App\Services\DateRange;
use App\Services\ProductionReport;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

/**
 * Invito a fatturare del mese, in una pagina da stampare o salvare in PDF dal browser.
 * Ognuno vede solo gli inviti di chi sta sotto di lui (scope visibleTo), mai di chi sta sopra.
 */
class BillingInviteController extends Controller
{
    public function agent(Request $request, Agent $agent, string $month, BillingInvite $invites)
    {
        abort_unless(Agent::query()->visibleTo($request->user())->whereKey($agent->id)->exists(), 404);

        return $this->network($request, $agent->load('user'), self::parseMonth($month), $invites);
    }

    public function areaHead(Request $request, AreaHead $areaHead, string $month, BillingInvite $invites)
    {
        abort_unless(AreaHead::query()->visibleTo($request->user())->whereKey($areaHead->id)->exists(), 404);

        return $this->network($request, $areaHead->load('user'), self::parseMonth($month), $invites);
    }

    private function network(Request $request, Agent|AreaHead $party, Carbon $month, BillingInvite $invites)
    {
        return $this->respond($request, $invites->document($party, $month, $request->user()) + [
            'preview' => $request->user()->isBackOffice(),
            // Come per i dealer: il calcolo si vede anche prima dell'invio, segnato come provvisorio.
            'provisional' => $party->user_id === $request->user()->id,
            'sent' => BillingInviteSend::query()->where(BillingInviteSend::keyFor($party), $party->id)->whereDate('month', $month->toDateString())->first(),
        ]);
    }

    public function dealer(Request $request, Dealer $dealer, string $month, BillingInvite $invites)
    {
        abort_unless(Dealer::query()->visibleTo($request->user())->whereKey($dealer->id)->exists(), 404);
        $month = self::parseMonth($month);

        return $this->respond($request, $invites->dealerDocument($dealer, $month, $request->user()) + [
            // Se c'è l'invito Optima dello stesso mese, si mostra accanto per confronto.
            'optima' => OptimaDealerInvite::query()->where('dealer_id', $dealer->id)->where('month', $month->toDateString())->first(),
            'preview' => $request->user()->isBackOffice(),
            // Il dealer vede il calcolo anche prima dell'invio (decisione di Laura del 17/12/2026), segnato come provvisorio.
            'provisional' => $request->user()->role === 'dealer',
            'sent' => BillingInviteSend::query()->where('dealer_id', $dealer->id)->whereDate('month', $month->toDateString())->first(),
        ]);
    }

    /** Inviti a fatturare ricevuti (e, per chi sta sopra, quelli inviati a chi sta sotto di lui). */
    public function index(Request $request)
    {
        $user = $request->user();
        $sends = BillingInviteSend::query()->visibleTo($user)->with(['dealer', 'agent.user', 'areaHead.user'])->orderByDesc('month')->orderBy('area_head_id', 'desc')->orderBy('agent_id', 'desc')->orderBy('dealer_id')->paginate(30);

        return view('billing.sent-index', ['sends' => $sends, 'isDealer' => $user->role === 'dealer']);
    }

    /** L'invito come è stato inviato (copia salvata al momento dell'invio), da stampare o scaricare. */
    public function show(Request $request, BillingInviteSend $send)
    {
        abort_unless(BillingInviteSend::query()->visibleTo($request->user())->whereKey($send->id)->exists(), 404);
        if ($send->isFor($request->user()) && ! $send->viewed_at && ! session()->has('impersonator_id')) {
            $send->forceFill(['viewed_at' => now()])->save();
        }

        return $this->respond($request, $send->document() + ['sent' => $send]);
    }

    /** Pagina da stampare o salvare in PDF; con ?formato=xlsx o ?formato=csv lo stesso invito come file. */
    private function respond(Request $request, array $data)
    {
        $format = $request->query('formato');
        if (! in_array($format, ['xlsx', 'csv'], true)) {
            return view('billing.invite', $data);
        }
        $name = 'invito-a-fatturare-'.Str::slug($data['recipient']['name']).'-'.$data['month']->format('Y-m').'.'.$format;

        return $this->download(BillingInvite::table($data), $name, $format, 'Invito');
    }

    /**
     * Riepilogo degli inviti a fatturare di tutti i dealer visibili nel mese, in Excel o CSV:
     * una riga per dealer con compensi (Optima e altri operatori), regime, IVA, ritenuta e netto.
     */
    public function dealersMonth(Request $request, string $month, BillingInvite $invites, ProductionReport $report)
    {
        $user = $request->user();
        $month = self::parseMonth($month);
        $format = $request->query('formato') === 'csv' ? 'csv' : 'xlsx';
        $dealers = self::dealersWithActivity($user, $month, $report);
        $regimes = ['standard' => 'Ordinario', 'ritenuta_ridotta' => 'Ritenuta 23% sul 20%', 'ritenuta_ordinaria' => 'Ritenuta 23% sul 50%', 'forfettario' => 'Forfettario'];
        $eur = fn (int $c) => round($c / 100, 2);

        $rows = [['Inviti a fatturare dealer', 'Compensi di '.$month->translatedFormat('F Y'), null, null, null, null, null, null, null],
            ['Riferimento', 'Dealer', 'P.IVA', 'Agente', 'Regime', 'Imponibile (€)', 'IVA (€)', 'Ritenuta (€)', 'Netto da pagare (€)']];
        foreach ($dealers as $d) {
            $inv = $invites->forDealer($d, $month, $user);
            $b = $inv['billing'];
            if ($b['taxable'] === 0) {
                continue;
            }
            $rows[] = ['DL'.$d->id.'-'.$month->format('Ym'), $d->business_name, $d->vat_number, $d->agent?->user?->name,
                $regimes[$inv['regime']] ?? 'da indicare', $eur($b['taxable']), $eur($b['vat']), $eur($b['withholding']), $eur($b['net'])];
        }

        return $this->download($rows, 'inviti-a-fatturare-dealer-'.$month->format('Y-m').'.'.$format, $format, 'Inviti', ['F', 'G', 'H', 'I']);
    }

    /**
     * Dealer visibili con contratti Optima, rettifiche o contratti di altri operatori nel mese: quelli che hanno un invito.
     *
     * @return Collection<int, Dealer>
     */
    public static function dealersWithActivity(User $user, Carbon $month, ProductionReport $report)
    {
        $range = new DateRange('month', $month->copy(), $month->copy()->endOfMonth()->startOfDay(), ['month' => $month->format('Y-m')]);
        $ids = $report->build($user, $range)->map(fn ($l) => $l['dealer']->id)
            ->merge(OperatorContract::query()->whereNotNull('dealer_id')->whereBetween('signed_at', [$month->toDateString(), $month->copy()->endOfMonth()->toDateString()])->pluck('dealer_id'))
            ->unique();

        return Dealer::query()->visibleTo($user)->whereIn('id', $ids)->with(['agent.user', 'user'])->orderBy('business_name')->get();
    }

    /** File Excel o CSV dalle righe date (colonne di importi formattate in euro nell'Excel). */
    private function download(array $rows, string $name, string $format, string $title, array $moneyCols = ['C'])
    {

        if ($format === 'csv') {
            return response()->streamDownload(function () use ($rows) {
                $out = fopen('php://output', 'w');
                fwrite($out, "\xEF\xBB\xBF"); // BOM: Excel apre gli accenti correttamente
                foreach ($rows as $row) {
                    // Excel in italiano: separatore ";" e decimali con la virgola.
                    fputcsv($out, array_map(fn ($v) => is_float($v) || is_int($v) ? number_format($v, 2, ',', '') : $v, $row), ';');
                }
                fclose($out);
            }, $name, ['Content-Type' => 'text/csv; charset=UTF-8']);
        }

        $sheet = new Spreadsheet;
        $ws = $sheet->getActiveSheet()->setTitle($title);
        $ws->fromArray($rows, null, 'A1', true);
        $ws->getStyle('A1')->getFont()->setBold(true)->setSize(14);
        foreach (['A' => 34, 'B' => 40, 'C' => 16] as $col => $width) {
            $ws->getColumnDimension($col)->setWidth($width);
        }
        foreach ($moneyCols as $col) {
            $ws->getColumnDimension($col)->setWidth(max(16, $ws->getColumnDimension($col)->getWidth()));
            $ws->getStyle($col.'1:'.$col.count($rows))->getNumberFormat()->setFormatCode('#,##0.00 [$€-410]');
        }

        return response()->streamDownload(fn () => (new Xlsx($sheet))->save('php://output'), $name,
            ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet']);
    }

    public static function parseMonth(string $value): Carbon
    {
        abort_unless(preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $value) === 1, 404);

        return Carbon::createFromFormat('Y-m-d', $value.'-01')->startOfDay();
    }
}
