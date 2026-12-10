<?php

namespace App\Http\Controllers\Manager;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Support\Maintenance;
use Illuminate\Http\Request;

/** Interruttore della modalità manutenzione (solo superadmin). */
class MaintenanceController extends Controller
{
    public function index()
    {
        return view('manager.maintenance', ['active' => Maintenance::active(), 'info' => Maintenance::data()]);
    }

    public function update(Request $request)
    {
        $data = $request->validate([
            'action' => ['required', 'in:on,off'],
            'message' => ['nullable', 'string', 'max:300'],
        ]);

        if ($data['action'] === 'on') {
            Maintenance::enable($data['message'] ?? null, $request->user()->name);
            ActivityLog::record('maintenance.on');

            return back()->with('status', 'Manutenzione attiva: il sito è chiuso a tutti tranne che a Roberto, Stefania e a te.');
        }

        Maintenance::disable();
        ActivityLog::record('maintenance.off');

        return back()->with('status', 'Manutenzione disattivata: il sito è di nuovo online.');
    }
}
