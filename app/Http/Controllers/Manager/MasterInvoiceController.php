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
use RuntimeException;

/** "Importa fatture": inviti a fatturare di Optima a Effepi, da cui si ricava il fatturato del Master. */
class MasterInvoiceController extends Controller
{
    public function index(MasterRevenue $revenue)
    {
        return view('manager.invoices', [
            'imports' => MasterInvoiceImport::query()->with('user')->orderByDesc('month')->orderByDesc('id')->limit(36)->get(),
            'ytd' => $revenue->yearToDate(),
            'previous' => $revenue->byMonth(now()->year - 1),
        ]);
    }

    public function store(Request $request, MasterInvoiceImporter $importer)
    {
        $data = $request->validate([
            'file' => ['required', 'file', 'max:15360', 'extensions:xls,xlsx,csv'],
            'month' => ['required', 'date_format:Y-m'],
            'replace' => ['nullable', 'boolean'],
        ], [
            'file.required' => 'Scegli il file dell\'invito a fatturare.',
            'file.extensions' => 'Il file deve essere .xls, .xlsx o .csv.',
            'month.required' => 'Indica il mese a cui si riferisce l\'invito.',
        ]);

        $file = $request->file('file');
        try {
            $import = $importer->import($file->getRealPath(), $file->getClientOriginalName(),
                Carbon::createFromFormat('Y-m-d', $data['month'].'-01'), $request->user(), (bool) ($data['replace'] ?? false));
        } catch (RuntimeException $e) {
            return back()->withErrors(['file' => $e->getMessage()])->withInput();
        }
        ActivityLog::record('invoices.imported', $import, ['file' => $import->filename, 'month' => $data['month'], 'total_cents' => $import->total_cents]);

        return redirect()->route('manager.invoices')->with('status', sprintf('Invito di %s importato: %d righe per %s.',
            $import->month->translatedFormat('F Y'), $import->rows_count, ProductionReport::eur($import->total_cents)));
    }

    public function destroy(MasterInvoiceImport $import)
    {
        ActivityLog::record('invoices.deleted', $import, ['file' => $import->filename, 'month' => $import->month->format('Y-m')]);
        $import->delete();

        return back()->with('status', 'Invito eliminato: il fatturato del mese è stato ricalcolato.');
    }
}
