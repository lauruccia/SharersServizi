<?php

namespace App\Services;

use App\Models\Dealer;
use App\Models\MasterInvoiceRow;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Storni di Optima (richiesta del cliente, 21/12/2026): le righe negative delle fatture Optima → Effepi e quelle degli
 * inviti Optima ai dealer. Sono due conti diversi e non si sommano: lo stesso contratto può essere stornato a entrambi.
 */
class ReversalReport
{
    public const SOURCES = ['effepi' => 'Fatti a Effepi', 'dealer' => 'Fatti ai dealer'];

    public const NO_REASON = 'Senza motivo indicato';

    /**
     * @param  array{mese?: ?string, dealer?: ?int, agente?: ?int, motivo?: ?string}  $filters
     * @return Collection<int, array{id: int, month: Carbon, signed_at: ?Carbon, dealer_id: ?int, dealer: string, agent: string, contract: ?string, customer: ?string, type: string, reason: string, cents: int}>
     */
    public function rows(string $source, array $filters = []): Collection
    {
        $rows = $source === 'dealer'
            ? DB::table('optima_dealer_invite_rows as r')->join('optima_dealer_invites as i', 'i.id', '=', 'r.optima_dealer_invite_id')
                ->where('r.amount_cents', '<', 0)
                ->get(['r.id', 'i.month', 'i.dealer_id', 'i.dealer_name', 'r.signed_at', 'r.contract_id', 'r.customer_name', 'r.contract_type', 'r.note', 'r.amount_cents'])
            // Il mese è quello dell'invito a fatturare che contiene lo storno, non quello di stipula del contratto (precisazione del cliente, 22/12/2026).
            : MasterInvoiceRow::query()->from('master_invoice_rows as r')->join('master_invoice_imports as i', 'i.id', '=', 'r.master_invoice_import_id')
                ->where('r.amount_cents', '<', 0)->toBase()
                ->get(['r.id', 'i.month', 'r.dealer_id', 'r.dealer_name', 'r.signed_at', 'r.contract_id', 'r.customer_name', 'r.contract_type', 'r.note', 'r.amount_cents']);

        $dealers = Dealer::query()->with('agent.user')->whereIn('id', $rows->pluck('dealer_id')->filter()->unique())->get()->keyBy('id');

        return $rows->map(function ($r) use ($dealers) {
            $dealer = $dealers->get($r->dealer_id);

            return [
                'id' => (int) $r->id,
                'month' => Carbon::parse($r->month)->startOfMonth(),
                'signed_at' => $r->signed_at ? Carbon::parse($r->signed_at) : null,
                'dealer_id' => $dealer?->id,
                'dealer' => $dealer?->business_name ?? $r->dealer_name,
                'agent_id' => $dealer?->agent_id,
                'agent' => $dealer?->agent?->user?->name ?? 'Senza agente',
                'contract' => $r->contract_id,
                'customer' => $r->customer_name,
                'type' => (string) $r->contract_type,
                'reason' => trim((string) $r->note) !== '' ? trim((string) $r->note) : self::NO_REASON,
                'cents' => (int) $r->amount_cents,
            ];
        })
            ->when($filters['mese'] ?? null, fn ($c, $m) => $c->filter(fn ($r) => $r['month']->format('Y-m') === $m))
            ->when($filters['dealer'] ?? null, fn ($c, $id) => $c->where('dealer_id', $id))
            ->when($filters['agente'] ?? null, fn ($c, $id) => $c->where('agent_id', $id))
            ->when($filters['motivo'] ?? null, fn ($c, $m) => $c->filter(fn ($r) => mb_strtolower($r['reason']) === mb_strtolower($m)))
            ->sortBy([['month', 'desc'], ['dealer', 'asc'], ['cents', 'asc']])->values();
    }

    /** @return Collection<int, array{label: string, count: int, cents: int}> dal più pesante */
    public static function groupBy(Collection $rows, string $field): Collection
    {
        return $rows->groupBy(fn ($r) => $field === 'month' ? $r['month']->format('Y-m') : mb_strtolower($r[$field]))
            ->map(fn ($g) => ['label' => $field === 'month' ? ucfirst($g->first()['month']->translatedFormat('F Y')) : $g->first()[$field],
                'count' => $g->count(), 'cents' => $g->sum('cents')])
            ->sortBy('cents')->values();
    }

    /** Scelte dei filtri: solo mesi, dealer, agenti e motivi che hanno degli storni. */
    public static function options(Collection $rows): array
    {
        return [
            'mesi' => $rows->map(fn ($r) => $r['month'])->unique(fn ($m) => $m->format('Y-m'))->sortDesc()
                ->mapWithKeys(fn ($m) => [$m->format('Y-m') => ucfirst($m->translatedFormat('F Y'))])->all(),
            'dealer' => $rows->whereNotNull('dealer_id')->pluck('dealer', 'dealer_id')->sort()->all(),
            'agenti' => $rows->whereNotNull('agent_id')->pluck('agent', 'agent_id')->sort()->all(),
            'motivi' => $rows->pluck('reason')->unique(fn ($r) => mb_strtolower($r))->sort()->values()->all(),
        ];
    }

    /** Perché al dealer non è stato tolto niente (vuoto se il compenso è stato tolto). */
    public static function effectNote(?array $effect): string
    {
        return match ($effect['state'] ?? InviteReversals::UNKNOWN) {
            InviteReversals::APPLIED => '',
            InviteReversals::UNPAID => 'mai pagato al dealer',
            default => 'contratto non trovato nel ReportDealer',
        };
    }

    /** Righe per Excel e CSV. Con $effects (InviteReversals, per id della riga) anche quanto si toglie al dealer. */
    public static function table(Collection $rows, ?Collection $effects = null): array
    {
        $out = [array_merge(['Invito', 'Data stipula', 'Dealer', 'Agente', 'Contratto', 'Cliente', 'Tipo', 'Motivo', 'Importo'],
            $effects ? ['Tolto al dealer', 'Nota'] : [])];
        foreach ($rows as $r) {
            $fx = $effects?->get($r['id']);
            $out[] = array_merge([$r['month']->format('m/Y'), $r['signed_at']?->format('d/m/Y') ?? '', $r['dealer'], $r['agent'], (string) $r['contract'],
                (string) $r['customer'], $r['type'], $r['reason'], round($r['cents'] / 100, 2)],
                $effects ? [round(($fx['cents'] ?? 0) / 100, 2), self::effectNote($fx)] : []);
        }

        return $out;
    }
}
