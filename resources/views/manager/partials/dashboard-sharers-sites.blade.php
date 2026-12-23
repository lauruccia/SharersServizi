{{-- Seconda parte della scheda Sharers (disegno "Area amministratore" del cliente). --}}
@php
    $eur = fn ($c) => \App\Services\ProductionReport::eur((int) $c);
    $goals = [
        ['Target mensile', $sharersMonth['cents'], $sharersTarget['cents'], $eur, 'acquisti dei dealer nel mese'],
        ['Target iscrizioni', $sharersMonth['signups'], $sharersTarget['signups'], fn ($v) => (string) $v, 'clienti che hanno aderito nel mese'],
    ];
@endphp
<div class="cr-cols ef-block">
    <section class="cr-panel">
        <div class="cr-panel__head"><h2>Target Sharers · {{ now()->translatedFormat('F Y') }}</h2><a href="{{ route('manager.data', 'sharers') }}#target-sharers">Modifica →</a></div>
        @foreach ($goals as [$label, $done, $goal, $fmt, $sub])
            @php
                $pct = $goal ? round($done / $goal * 100) : 0;
            @endphp
            <div class="cr-row"><b>{{ $label }}<small>{{ $goal ? $pct.'% · '.$sub : 'target da assegnare' }}</small></b>
                <div class="cr-track @if ($pct >= 100) is-done @endif @unless ($goal) cr-track--none @endunless"><i style="--w:{{ max(0, min(100, $pct)) }}%"></i></div>
                <b>{{ $fmt($done) }} / {{ $goal ? $fmt($goal) : '—' }}</b></div>
        @endforeach
        <div class="ef-actions" style="margin-top:14px">
            <a class="ef-btn ef-btn--small" href="{{ config('effepi.links.sharers') }}" target="_blank" rel="noopener">Ordina adesso</a>
            <a class="ef-btn ef-btn--small ef-btn--ghost" href="{{ config('effepi.links.sharers') }}" target="_blank" rel="noopener">Vai su sharers.it</a>
        </div>
    </section>
    <section class="cr-panel">
        <div class="cr-panel__head"><h2>Materiali Sharers</h2><a href="{{ route('manager.content') }}">Gestisci →</a></div>
        @forelse ($sharersMaterials as $m)
            <p><a class="ef-link" href="{{ route('materials.download', $m) }}">{{ $m->title }}</a></p>
        @empty
            <p class="ef-muted">Ancora nessun materiale: si carica da Materiali e FAQ, operatore Sharers.</p>
        @endforelse
    </section>
</div>

<h2 class="ef-dash__title" id="siti-sharers">Clienti che hanno aderito</h2>
@if ($sites->isEmpty())
    <div class="ef-empty">Ancora nessun cliente con un proprio sito. <a class="ef-link" href="{{ route('manager.data', 'sharers') }}">Carica il file o inseriscilo a mano</a>.</div>
@else
<p class="ef-muted">{{ $sites->total() }} {{ $sites->total() === 1 ? 'sito' : 'siti' }}, {{ number_format($subscribers, 0, ',', '.') }} iscritti in totale.</p>
<div class="ef-table-wrap ef-table-wrap--cards"><table class="ef-table ef-table--compact ef-table--cards">
    <thead><tr><th>Cliente</th><th>Data di adesione</th><th>Sito</th><th>Iscritti al sito</th><th>Ordini dal sito</th></tr></thead><tbody>
    @foreach ($sites as $s)
        <tr><td data-label="Cliente"><strong>{{ $s->customer_name }}</strong></td><td data-label="Data di adesione">{{ $s->joined_at?->format('d/m/Y') ?? '—' }}</td>
            <td data-label="Sito"><a class="ef-link" href="https://{{ $s->site }}" target="_blank" rel="noopener noreferrer">{{ $s->site }}</a></td>
            <td data-label="Iscritti al sito">{{ number_format($s->subscribers, 0, ',', '.') }}</td>
            <td data-label="Ordini dal sito">{{ $siteTotals->get($s->site)?->n ?? 0 }} · {{ $eur($siteTotals->get($s->site)?->cents ?? 0) }}</td></tr>
    @endforeach
    </tbody></table></div>
{{ $sites->links('vendor.pagination.ef') }}
@endif

<h2 class="ef-dash__title" id="ordini-siti">Ordini prodotti dai siti</h2>
@if ($siteOrders->isEmpty())
    <div class="ef-empty">Ancora nessun ordine dai siti.</div>
@else
<p class="ef-muted">{{ $eur($siteOrdersTotal) }} in totale, {{ $eur($sharersMonth['site_orders']) }} questo mese.</p>
<div class="ef-table-wrap ef-table-wrap--cards"><table class="ef-table ef-table--compact ef-table--cards">
    <thead><tr><th>Data</th><th>Sito</th><th>Ordine</th><th>Importo</th></tr></thead><tbody>
    @foreach ($siteOrders as $o)
        <tr><td data-label="Data">{{ $o->ordered_at->format('d/m/Y') }}</td><td data-label="Sito">{{ $o->site }}</td><td data-label="Ordine">{{ $o->number ?? '—' }}</td><td data-label="Importo"><strong>{{ $eur($o->amount_cents) }}</strong></td></tr>
    @endforeach
    </tbody></table></div>
{{ $siteOrders->links('vendor.pagination.ef') }}
@endif
