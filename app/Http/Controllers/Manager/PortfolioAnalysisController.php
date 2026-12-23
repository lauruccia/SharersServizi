<?php

namespace App\Http\Controllers\Manager;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\Dealer;
use App\Models\HistoryShop;
use App\Services\PortfolioAnalysis;
use App\Services\PortfolioHistory;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/** Analisi portafoglio (dashboard del cliente, 23/12/2026) e abbinamento dei negozi dello storico ai dealer del portale. */
class PortfolioAnalysisController extends Controller
{
    public function index(Request $request, PortfolioAnalysis $analysis)
    {
        return view('manager.analysis', [
            'data' => $analysis->portfolio($request->user()),
            'unlinked' => HistoryShop::query()->whereNull('dealer_id')->count(),
        ]);
    }

    public function shops(Request $request, PortfolioHistory $history)
    {
        $history->linkByName();
        $q = trim((string) $request->query('q'));
        $all = (bool) $request->query('tutti');

        return view('manager.analysis-shops', [
            'shops' => HistoryShop::query()->with('dealer.agent.user')->when(! $all, fn ($x) => $x->whereNull('dealer_id'))
                ->when($q !== '', fn ($x) => $x->where(fn ($w) => $w->where('name', 'like', '%'.$q.'%')->orWhere('city', 'like', '%'.$q.'%')))
                ->orderBy('name')->paginate(30)->withQueryString(),
            'dealers' => Dealer::query()->whereNotIn('id', HistoryShop::query()->whereNotNull('dealer_id')->select('dealer_id'))->orderBy('business_name')->get(['id', 'business_name']),
            'total' => HistoryShop::query()->count(),
            'unlinked' => HistoryShop::query()->whereNull('dealer_id')->count(),
            'q' => $q,
            'all' => $all,
        ]);
    }

    /** Abbina (o stacca) un negozio dello storico e corregge l'agente, che vale solo se il dealer nel portale non ne ha uno. */
    public function link(Request $request, HistoryShop $shop)
    {
        $data = $request->validate([
            'dealer_id' => ['nullable', 'integer', 'exists:dealers,id', Rule::unique('history_shops', 'dealer_id')->ignore($shop->id)],
            'agent_name' => ['nullable', 'string', 'max:120'],
        ], ['dealer_id.unique' => 'Questo dealer è già abbinato a un altro negozio dello storico.']);
        $dealerId = isset($data['dealer_id']) ? (int) $data['dealer_id'] : null;
        $shop->update(['agent_name' => Str::squish((string) ($data['agent_name'] ?? '')) ?: null]
            + ($dealerId !== $shop->dealer_id ? ['dealer_id' => $dealerId, 'link_locked' => true] : []));
        ActivityLog::record('history.shop_linked', $shop, ['dealer_id' => $dealerId, 'agent' => $shop->agent_name]);

        return back()->with('status', $shop->name.($dealerId ? ' abbinato a '.$shop->dealer()->first()->business_name.'.' : ' salvato senza abbinamento.'));
    }
}
