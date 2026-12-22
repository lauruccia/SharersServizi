<?php

namespace App\Http\Controllers\Manager;

use App\Http\Controllers\Controller;
use App\Models\AreaHead;
use App\Services\AreaHeadEarnings;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

/** Compensi capoarea: resoconto del mese per tutti i capoarea e andamento mese per mese del singolo. */
class AreaHeadPlanController extends Controller
{
    public function index(Request $request, AreaHeadEarnings $earnings)
    {
        $month = $this->month($request->query('mese'));
        $heads = AreaHead::query()->with('user')->withCount('agents')->get()->sortBy(fn ($h) => mb_strtolower($h->user->name))->values();

        return view('manager.area-head-plan', [
            'month' => $month,
            'rows' => $heads->map(fn (AreaHead $h) => ['head' => $h, 'res' => $earnings->month($h, $month),
                'missing' => AreaHeadEarnings::targetOf($h, $month)['missing']]),
        ]);
    }

    public function show(Request $request, AreaHead $areaHead, AreaHeadEarnings $earnings)
    {
        $until = $this->month($request->query('mese'));

        return view('manager.area-head-detail', [
            'head' => $areaHead->load('user'),
            'until' => $until,
            'ytd' => $earnings->yearToDate($areaHead, $until),
            'missing' => AreaHeadEarnings::targetOf($areaHead, $until)['missing'],
        ]);
    }

    private function month(?string $value): Carbon
    {
        return $value && preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $value)
            ? Carbon::createFromFormat('Y-m-d', $value.'-01')->startOfDay()
            : now()->startOfMonth()->startOfDay();
    }
}
