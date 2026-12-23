<?php

namespace App\Services;

use App\Models\Resource;
use App\Models\Setting;
use App\Models\SharersPurchase;
use App\Models\SharersSite;
use App\Models\SharersSiteOrder;
use Illuminate\Support\Carbon;

/**
 * Scheda Sharers della Panoramica (disegno "Area amministratore" del cliente): target del mese, clienti che hanno aderito
 * con un proprio sito, iscritti ai siti, ordini arrivati dai siti e materiali Sharers.
 */
class SharersSitesReport
{
    /** Chiave in settings: {"2026-12": {"cents": 500000, "signups": 10}}. Separata dai target Optima per non cambiarne i calcoli. */
    public const TARGETS = 'sharers_targets';

    public function build(Carbon $month): array
    {
        $between = [$month->copy()->startOfMonth()->toDateString(), $month->copy()->endOfMonth()->toDateString()];
        $orders = SharersSiteOrder::query()->selectRaw('site, count(*) as n, sum(amount_cents) as cents')->groupBy('site')->get()->keyBy('site');

        return [
            'sharersTarget' => self::target($month),
            'sharersMonth' => [
                'cents' => (int) SharersPurchase::query()->whereBetween('purchased_at', $between)->sum('taxable_cents'),
                'signups' => SharersSite::query()->whereBetween('joined_at', $between)->count(),
                'site_orders' => (int) SharersSiteOrder::query()->whereBetween('ordered_at', $between)->sum('amount_cents'),
            ],
            'sites' => SharersSite::query()->with('dealer')->orderByDesc('joined_at')->orderByDesc('id')->paginate(15, ['*'], 'siti')->withQueryString()->fragment('siti-sharers'),
            'siteTotals' => $orders,
            'subscribers' => (int) SharersSite::query()->sum('subscribers'),
            'siteOrders' => SharersSiteOrder::query()->orderByDesc('ordered_at')->orderByDesc('id')->paginate(15, ['*'], 'ordini')->withQueryString()->fragment('ordini-siti'),
            'siteOrdersTotal' => (int) $orders->sum('cents'),
            'sharersMaterials' => Resource::query()->where('active', true)->where('operator', 'sharers')->latest('id')->limit(6)->get(),
        ];
    }

    /** @return array{cents: ?int, signups: ?int} */
    public static function target(Carbon $month): array
    {
        $all = json_decode((string) Setting::get(self::TARGETS), true) ?: [];

        return ($all[$month->format('Y-m')] ?? []) + ['cents' => null, 'signups' => null];
    }

    public static function saveTarget(Carbon $month, ?int $cents, ?int $signups): void
    {
        $all = json_decode((string) Setting::get(self::TARGETS), true) ?: [];
        $all[$month->format('Y-m')] = ['cents' => $cents, 'signups' => $signups];
        ksort($all);
        Setting::put(self::TARGETS, json_encode($all));
    }
}
