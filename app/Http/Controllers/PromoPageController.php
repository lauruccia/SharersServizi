<?php

namespace App\Http\Controllers;

use App\Models\ShowcaseProduct;
use App\Services\PromoBoard;
use Illuminate\Http\Request;

/** Pagina Promo Dedicate di dealer, agenti e capoarea: ognuno vede solo quelle per tutti o riservate a lui. */
class PromoPageController extends Controller
{
    public function __invoke(Request $request)
    {
        return view('promos.index', PromoBoard::for($request->user())->page($request) + ['showcase' => ShowcaseProduct::visible()]);
    }
}
