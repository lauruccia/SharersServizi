<?php

namespace App\Http\Controllers;

use App\Services\PortfolioAnalysis;
use Illuminate\Http\Request;

/** Analisi punto vendita (dashboard del cliente, 23/12/2026): back office, capoarea e agenti, ognuno per i dealer sotto di lui. */
class ShopAnalysisController extends Controller
{
    public function __invoke(Request $request, PortfolioAnalysis $analysis)
    {
        return view('shop-analysis', ['data' => $analysis->shops($request->user()), 'staff' => $request->user()->isBackOffice()]);
    }
}
