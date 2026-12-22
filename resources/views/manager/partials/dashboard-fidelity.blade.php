@php
    $n = fn ($v) => number_format((int) $v, 0, ',', '.');
    $pct = fn ($v) => $v === null ? '—' : number_format($v, 1, ',', '.').'%';
    $day = fn ($v) => $v ? \Illuminate\Support\Carbon::parse($v)->format('d/m/Y') : '—';
    $label = $month->translatedFormat('F Y');
@endphp
<div class="ef-dash__head">
    <h2 class="ef-dash__title">Punti Fidelity Card</h2>
    <form class="ef-actions" method="get" action="{{ route('manager.dashboard') }}"><input type="hidden" name="scheda" value="fidelity">
        <input class="ef-input" type="month" name="mese" value="{{ $month->format('Y-m') }}" aria-label="Mese" style="width:auto"><button class="ef-btn ef-btn--small ef-btn--ghost" type="submit">Vedi il mese</button>
        <a class="ef-btn ef-btn--small" href="{{ route('manager.data', 'fidelity') }}">Carica e modifica i dati</a></form>
</div>
@if (! $fidelity['cards'])
    <div class="ef-empty">Ancora nessuna carta. <a class="ef-link" href="{{ route('manager.data', 'fidelity') }}">Carica il file delle carte</a> o inseriscine una a mano.</div>
@else
<div class="cr-kpis">
    <div class="cr-kpi"><small>Negozi con Fidelity Card</small><strong>{{ $n($shops->count()) }}</strong><em>&nbsp;</em></div>
    <div class="cr-kpi"><small>Carte vendute</small><strong>{{ $n($fidelity['cards']) }}</strong><em>{{ $n($fidelity['physical']) }} fisiche · {{ $n($fidelity['digital']) }} digitali</em></div>
    <div class="cr-kpi"><small>Clienti con carta attiva</small><strong>{{ $n($fidelity['active']) }}</strong><em>{{ $n($fidelity['active_physical']) }} fisiche · {{ $n($fidelity['active_digital']) }} digitali</em></div>
    <div class="cr-kpi cr-kpi--accent"><small>Punti emessi in totale</small><strong>{{ $n($fidelity['issued']) }}</strong><em>saldo {{ $n($fidelity['balance']) }}</em></div>
    <div class="cr-kpi"><small>Punti emessi a {{ $label }}</small><strong>{{ $n($fidelity['month_issued']) }}</strong><em>&nbsp;</em></div>
    <div class="cr-kpi"><small>Punti riscattati a {{ $label }}</small><strong>{{ $n($fidelity['month_redeemed']) }}</strong><em>{{ $pct($fidelity['rate']) }} riscattato da sempre</em></div>
</div>
<div class="ef-cols2 ef-block">
    @foreach (['Per capoarea' => $byHead, 'Per agente' => $byAgent] as $title => $groups)
        <div class="ef-card"><h3>{{ $title }}</h3><table class="ef-table"><thead><tr><th>Nome</th><th>Negozi</th><th>Carte attive</th><th>Saldo punti</th></tr></thead><tbody>
            @foreach ($groups as $g)<tr><td>{{ $g['label'] }}</td><td>{{ $n($g['shops']) }}</td><td>{{ $n($g['active']) }}</td><td>{{ $n($g['balance']) }}</td></tr>@endforeach
        </tbody></table></div>
    @endforeach
</div>
<h2 class="ef-dash__title">Analisi per negozio</h2>
<div class="ef-table-wrap ef-table-wrap--cards"><table class="ef-table ef-table--compact ef-table--cards">
    <thead><tr><th>Negozio</th><th>Agente</th><th>Clienti con carta</th><th>Nuove nel mese</th><th>Punti emessi</th><th>Saldo</th><th>Emessi nel mese</th><th>Riscattati nel mese</th><th>% riscatto</th><th>Ultimo movimento</th></tr></thead><tbody>
    @foreach ($shops as $s)
        <tr><td data-label="Negozio"><strong>{{ $s['label'] }}</strong></td><td data-label="Agente">{{ $s['agent'] }}</td><td data-label="Clienti con carta">{{ $n($s['active']) }}</td><td data-label="Nuove nel mese">{{ $n($s['new']) }}</td>
            <td data-label="Punti emessi">{{ $n($s['issued']) }}</td><td data-label="Saldo">{{ $n($s['balance']) }}</td><td data-label="Emessi nel mese">{{ $n($s['month_issued']) }}</td><td data-label="Riscattati nel mese">{{ $n($s['month_redeemed']) }}</td>
            <td data-label="% riscatto">{{ $pct($s['rate']) }}</td><td data-label="Ultimo movimento">{{ $day($s['last']) }}</td></tr>
    @endforeach
    </tbody></table></div>

<h2 class="ef-dash__title" id="clienti">Analisi per cliente</h2>
<form class="ef-actions ef-block" method="get" action="{{ route('manager.dashboard') }}#clienti"><input type="hidden" name="scheda" value="fidelity"><input type="hidden" name="mese" value="{{ $month->format('Y-m') }}">
    <input class="ef-input" type="search" name="q" value="{{ $q }}" placeholder="Cliente, numero carta o negozio" aria-label="Cerca cliente, carta o negozio" style="width:auto;min-width:260px"><button class="ef-btn ef-btn--small ef-btn--ghost" type="submit">Cerca</button></form>
@if ($customers->isEmpty())
    <div class="ef-empty">Nessuna carta trovata.</div>
@else
<div class="ef-table-wrap ef-table-wrap--cards"><table class="ef-table ef-table--compact ef-table--cards">
    <thead><tr><th>Cliente</th><th>Carta</th><th>Tipo</th><th>Negozio</th><th>Attivata il</th><th>Emessi</th><th>Riscattati</th><th>Saldo</th><th>Emessi nel mese</th><th>Ultimo movimento</th></tr></thead><tbody>
    @foreach ($customers as $c)
        <tr><td data-label="Cliente"><strong>{{ $c['card']->customer_name ?: '—' }}</strong>@unless ($c['card']->active) <span class="ef-badge">non attiva</span>@endunless</td><td data-label="Carta">{{ $c['card']->number }}</td>
            <td data-label="Tipo">{{ \App\Models\FidelityCard::TYPES[$c['card']->type] ?? $c['card']->type }}</td><td data-label="Negozio">{{ $c['dealer'] }}</td><td data-label="Attivata il">{{ $day($c['card']->activated_at) }}</td>
            <td data-label="Emessi">{{ $n($c['issued']) }}</td><td data-label="Riscattati">{{ $n($c['redeemed']) }}</td><td data-label="Saldo">{{ $n($c['issued'] - $c['redeemed']) }}</td><td data-label="Emessi nel mese">{{ $n($c['month_issued']) }}</td><td data-label="Ultimo movimento">{{ $day($c['last']) }}</td></tr>
    @endforeach
    </tbody></table></div>
{{ $customers->links('vendor.pagination.ef') }}
@endif
@endif
