<?php

namespace App\Http\Controllers\Manager;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\MasterInvoiceImport;
use App\Services\MasterInvoiceImporter;
use App\Services\MasterRevenue;
use App\Services\ProductionReport;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/** "Importa fatture": inviti a fatturare di Optima a Effepi, da cui si ricava il fatturato del Master. */
class MasterInvoiceController extends Controller
{
    public function index(MasterRevenue $revenue)
    {
        return view('manager.invoices', [
            'imports' => $imports = MasterInvoiceImport::query()->with('user')->orderByDesc('id')->limit(36)->get(),
            // Per ogni invito: in quali mesi di stipula sono finite le sue righe.
            'split' => DB::table('master_invoice_rows')->whereIn('master_invoice_import_id', $imports->pluck('id'))
                ->selectRaw('master_invoice_import_id, month, sum(amount_cents) as total')
                ->groupBy('master_invoice_import_id', 'month')->orderBy('month')->get()->groupBy('master_invoice_import_id'),
            'ytd' => $revenue->yearToDate(),
            'previous' => $revenue->byMonth(now()->year - 1),
        ]);
    }

    public function store(Request $request, MasterInvoiceImporter $importer)
    {
        $data = $request->validate([
            'file' => ['required', 'file', 'max:15360', 'extensions:xls,xlsx,csv'],
            'month' => ['nullable', 'date_format:Y-m'],
        ], [
            'file.required' => 'Scegli il file dell\'invito a fatturare.',
            'file.extensions' => 'Il file deve essere .xls, .xlsx o .csv.',
        ]);

        $file = $request->file('file');
        try {
            $import = $importer->import($file->getRealPath(), $file->getClientOriginalName(),
                ! empty($data['month']) ? Carbon::createFromFormat('Y-m-d', $data['month'].'-01') : null, $request->user());
        } catch (RuntimeException $e) {
            return back()->withErrors(['file' => $e->getMessage()])->withInput();
        }
        $split = $import->rows()->selectRaw('month, count(*) as n, sum(amount_cents) as total')->groupBy('month')->orderBy('month')->get()
            ->map(fn ($r) => Carbon::parse($r->month)->translatedFormat('F Y').' '.ProductionReport::eur((int) $r->total))->implode(', ');
        ActivityLog::record('invoices.imported', $import, ['file' => $import->filename, 'month' => $import->month->format('Y-m'),
            'total_cents' => $import->total_cents, 'skipped' => $import->skipped]);

        $message = sprintf('Invito importato: %d righe per %s, divise per mese di stipula (%s).',
            $import->rows_count, ProductionReport::eur($import->total_cents), $split);
        if ($import->skipped) {
            $message .= sprintf(' %d righe erano già caricate e sono state saltate.', $import->skipped);
        }
        if ($import->undated) {
            $message .= sprintf(' %d righe senza DataStipula sono andate in %s.', $import->undated, $import->month->translatedFormat('F Y'));
        }

        return redirect()->route('manager.invoices')->with('status', $message);
    }

    public function destroy(MasterInvoiceImport $import)
    {
        ActivityLog::record('invoices.deleted', $import, ['file' => $import->filename, 'month' => $import->month->format('Y-m')]);
        $import->delete();

        return back()->with('status', 'Invito eliminato: il fatturato dei mesi interessati è stato ricalcolato.');
    }
}
