<?php

namespace App\Http\Controllers\Manager;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\OptimaDealerInvite;
use App\Services\OptimaDealerInviteImporter;
use App\Services\OptimaInviteComparison;
use App\Services\ProductionReport;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use RuntimeException;

/** Inviti a fatturare di Optima ai dealer: import (PDF, Excel, CSV) e confronto con i compensi calcolati dal portale. */
class OptimaInviteController extends Controller
{
    public function index(Request $request, OptimaInviteComparison $comparison)
    {
        $month = $this->month($request->query('mese'))
            ?? (($last = OptimaDealerInvite::query()->max('month')) ? Carbon::parse($last) : now()->subMonth()->startOfMonth());

        return view('manager.optima-invites', [
            'month' => $month,
            'rows' => $comparison->month($request->user(), $month),
            'months' => OptimaDealerInvite::query()->selectRaw('month, count(*) as n')->groupBy('month')->orderByDesc('month')->limit(24)->get(),
        ]);
    }

    public function show(OptimaDealerInvite $invite, OptimaInviteComparison $comparison)
    {
        $invite->load(['rows', 'dealer']);

        return view('manager.optima-invite', ['invite' => $invite] + $comparison->contracts($invite));
    }

    public function store(Request $request, OptimaDealerInviteImporter $importer)
    {
        $data = $request->validate([
            'files' => ['required', 'array', 'max:50'],
            'files.*' => ['file', 'max:15360', 'extensions:pdf,xls,xlsx,csv'],
            'month' => ['nullable', 'date_format:Y-m'],
        ], [
            'files.required' => 'Scegli almeno un file.',
            'files.*.extensions' => 'I file devono essere PDF, Excel o CSV.',
        ]);
        $month = ! empty($data['month']) ? Carbon::createFromFormat('Y-m-d', $data['month'].'-01')->startOfDay() : null;

        $done = [];
        $errors = [];
        foreach ($request->file('files') as $file) {
            try {
                foreach ($importer->import($file->getRealPath(), $file->getClientOriginalName(), $month, $request->user()) as $inv) {
                    $done[] = $inv;
                    ActivityLog::record('optima_invites.imported', $inv, ['file' => $inv->filename, 'dealer' => $inv->dealer_name, 'month' => $inv->month->format('Y-m'), 'total_cents' => $inv->total_cents]);
                }
            } catch (RuntimeException $e) {
                $errors[] = $file->getClientOriginalName().': '.$e->getMessage();
            }
        }

        $redirect = redirect()->route('manager.optima-invites', $done ? ['mese' => end($done)->month->format('Y-m')] : []);
        if ($done) {
            $unmatched = collect($done)->whereNull('dealer_id')->count();
            $redirect->with('status', sprintf('Importati %d inviti per %s.%s', count($done),
                ProductionReport::eur((int) collect($done)->sum('total_cents')),
                $unmatched ? " $unmatched non abbinati a un dealer del portale: controlla il nome." : ''));
        }

        return $errors ? $redirect->withErrors(['files' => implode(' · ', $errors)]) : $redirect;
    }

    public function destroy(OptimaDealerInvite $invite)
    {
        ActivityLog::record('optima_invites.deleted', $invite, ['file' => $invite->filename, 'dealer' => $invite->dealer_name]);
        $month = $invite->month->format('Y-m');
        $invite->delete();

        return redirect()->route('manager.optima-invites', ['mese' => $month])->with('status', 'Invito eliminato.');
    }

    private function month(?string $value): ?Carbon
    {
        return $value && preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $value) ? Carbon::createFromFormat('Y-m-d', $value.'-01')->startOfDay() : null;
    }
}
