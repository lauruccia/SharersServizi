<?php

namespace App\Http\Controllers\Manager;

use App\Http\Controllers\Controller;
use App\Services\InviteReversals;
use App\Services\ReversalReport;
use App\Support\TableDownload;
use Illuminate\Http\Request;

/** Storni: tutte le righe negative che Optima ha tolto a Effepi o ai dealer, con filtri ed export. */
class ReversalController extends Controller
{
    public function index(Request $request, ReversalReport $report, InviteReversals $reversals)
    {
        $source = array_key_exists((string) $request->query('fonte'), ReversalReport::SOURCES) ? $request->query('fonte') : 'effepi';
        $all = $report->rows($source);
        $options = ReversalReport::options($all);
        $pick = fn (string $key, array $allowed) => in_array((string) $request->query($key), array_map('strval', $allowed), true) ? (string) $request->query($key) : null;
        $filters = [
            'mese' => $pick('mese', array_keys($options['mesi'])),
            'dealer' => ($d = $pick('dealer', array_keys($options['dealer']))) ? (int) $d : null,
            'agente' => ($a = $pick('agente', array_keys($options['agenti']))) ? (int) $a : null,
            'motivo' => $pick('motivo', $options['motivi']),
        ];
        $rows = array_filter($filters) ? $report->rows($source, $filters) : $all;

        // Conseguenza sui compensi: solo gli storni dell'invito di Effepi.
        $effects = $source === 'effepi' && $rows->isNotEmpty() ? $reversals->between($rows->min('month'), $rows->max('month')) : null;

        if (in_array($request->query('formato'), ['xlsx', 'csv'], true)) {
            return TableDownload::response(ReversalReport::table($rows, $effects), 'storni-'.$source.'-'.($filters['mese'] ?? now()->format('Y-m-d')), $request->query('formato'));
        }

        return view('manager.reversals', [
            'source' => $source,
            'filters' => $filters,
            'options' => $options,
            'rows' => $rows,
            'effects' => $effects,
            'takenFromDealers' => (int) $effects?->only($rows->pluck('id'))->sum('cents'),
            'total' => (int) $rows->sum('cents'),
            'yearTotal' => (int) $all->filter(fn ($r) => $r['month']->year === now()->year)->sum('cents'),
            'byReason' => ReversalReport::groupBy($rows, 'reason'),
            'byDealer' => ReversalReport::groupBy($rows, 'dealer')->take(10),
            'byMonth' => ReversalReport::groupBy($rows, 'month'),
        ]);
    }
}
