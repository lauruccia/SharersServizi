<?php

namespace App\Http\Controllers;

use App\Services\PortfolioAnalysis;
use Illuminate\Http\Request;

/** Analisi punto vendita (dashboard del cliente, 23/12/2026): ognuno per i dealer sotto di lui; il dealer vede solo il suo negozio. */
class ShopAnalysisController extends Controller
{
    public function __invoke(Request $request, PortfolioAnalysis $analysis)
    {
        return view('shop-analysis', ['data' => $analysis->shops($request->user()) + ['owner' => $request->user()->role === 'dealer'], 'staff' => $request->user()->isBackOffice()]);
    }
}
