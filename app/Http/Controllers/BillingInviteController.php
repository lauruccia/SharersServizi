<?php

namespace App\Http\Controllers;

use App\Models\Agent;
use App\Models\Dealer;
use App\Models\OperatorContract;
use App\Models\OptimaDealerInvite;
use App\Services\BillingInvite;
use App\Services\DateRange;
use App\Services\ProductionReport;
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
        $month = $this->month($month);

        return $this->respond($request, $invites->forAgent($agent->load('user'), $month) + [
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

        return $this->respond($request, $invites->forDealer($dealer, $month, $request->user()) + [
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
            // Se c'è l'invito Optima dello stesso mese, si mostra accanto per confronto.
            'optima' => OptimaDealerInvite::query()->where('dealer_id', $dealer->id)->where('month', $month->toDateString())->first(),
        ]);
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
        $month = $this->month($month);
        $format = $request->query('formato') === 'csv' ? 'csv' : 'xlsx';
        $range = new DateRange('month', $month->copy(), $month->copy()->endOfMonth()->startOfDay(), ['month' => $month->format('Y-m')]);
        $ids = $report->build($user, $range)->map(fn ($l) => $l['dealer']->id)
            ->merge(OperatorContract::query()->whereNotNull('dealer_id')->whereBetween('signed_at', [$month->toDateString(), $month->copy()->endOfMonth()->toDateString()])->pluck('dealer_id'))
            ->unique();
        $dealers = Dealer::query()->visibleTo($user)->whereIn('id', $ids)->with('agent.user')->orderBy('business_name')->get();
        $regimes = ['standard' => 'Ordinario', 'ritenuta_ridotta' => 'Ritenuta 23% sul 20%', 'forfettario' => 'Forfettario'];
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

    private function month(string $value): Carbon
    {
        abort_unless(preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $value) === 1, 404);

        return Carbon::createFromFormat('Y-m-d', $value.'-01')->startOfDay();
    }
}
