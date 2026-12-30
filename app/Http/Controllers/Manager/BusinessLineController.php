<?php

namespace App\Http\Controllers\Manager;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\BusinessLine;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/** Linee di business aggiunte dal back office: si gestiscono dalla pagina Rete, scheda Dealer. */
class BusinessLineController extends Controller
{
    public function store(Request $request)
    {
        $line = BusinessLine::query()->create(['name' => $this->name($request)]);
        ActivityLog::record('business_line.created', $line, ['name' => $line->name]);

        return back()->with('status', 'Linea "'.$line->name.'" aggiunta: ora puoi spuntarla sui dealer da «Gestisci».');
    }

    public function update(Request $request, BusinessLine $line)
    {
        $before = $line->name;
        $line->update(['name' => $this->name($request, $line)]);
        ActivityLog::record('business_line.updated', $line, ['before' => $before, 'name' => $line->name]);

        return back()->with('status', 'Linea rinominata in "'.$line->name.'".');
    }

    public function destroy(BusinessLine $line)
    {
        ActivityLog::record('business_line.deleted', $line, ['name' => $line->name, 'dealers' => $line->dealers()->pluck('dealers.id')->all()]);
        $line->delete();

        return redirect()->route('manager.network', 'dealer')->with('status', 'Linea "'.$line->name.'" eliminata: tolta anche dai dealer che l\'avevano.');
    }

    private function name(Request $request, ?BusinessLine $line = null): string
    {
        $name = $request->validate(['line_name' => ['required', 'string', 'max:60']], ['line_name.required' => 'Scrivi il nome della linea.'])['line_name'];
        $name = trim(preg_replace('/\s+/u', ' ', $name));
        $existing = BusinessLine::findKey($name);
        if ($existing !== null && $existing !== $line?->key()) {
            throw ValidationException::withMessages(['line_name' => 'La linea "'.$name.'" esiste già.']);
        }

        return $name;
    }
}
