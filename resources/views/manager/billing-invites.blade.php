@extends('layouts.area')
@section('title', 'Area manager: inviti a fatturare')
@section('nav')@include('partials.manager-nav')@endsection

@php
    $eur = fn (int $c) => \App\Services\ProductionReport::eur($c);
    $regimes = \App\Services\BillingCalculator::REGIMES;
    $k = $kinds[$kind];
    $toSend = collect($rows)->filter(fn ($r) => $r['sent'] ? $r['changed'] : $r['billing']['taxable'] > 0);
@endphp
@section('content')
<div class="cr-head">
<h1>Inviti a fatturare {{ $k['to'] }}</h1>
<x-page-help>Scegli il mese, controlla gli importi (apri l'anteprima del documento) e clicca <strong>Invia</strong>. Chi lo riceve trova l'invito nella sua area riservata e per email; poi con il pulsante <strong>WhatsApp</strong> si apre WhatsApp con il messaggio già scritto e il link all'invito. IVA e ritenuta seguono il regime fiscale dell'anagrafica. Gli storni dell'invito Optima di Effepi sono già tolti; se superano i compensi del mese, la differenza passa al mese dopo. Reinviare lo stesso mese sostituisce l'invito precedente.</x-page-help>
<nav class="ef-tabs" aria-label="A chi">
    @foreach ($kinds as $key => $info)<a class="ef-tab" href="{{ route('manager.billing-invites', ['mese' => $month->format('Y-m')] + ($key === 'dealer' ? [] : ['a' => $key])) }}" @if ($kind === $key) aria-current="page" @endif>{{ $info['label'] }}</a>@endforeach
</nav>
</div>

@if (session('problems'))
    <div class="ef-alert ef-alert--warn">Da sistemare: {{ implode(' · ', session('problems')) }}.</div>
@endif

<div class="ef-dash__head ef-block">
    <h3>Compensi di {{ $month->translatedFormat('F Y') }}</h3>
    <form method="get" action="{{ route('manager.billing-invites') }}">@if ($kind !== 'dealer')<input type="hidden" name="a" value="{{ $kind }}">@endif<input class="ef-input" type="month" name="mese" value="{{ $month->format('Y-m') }}" onchange="this.form.submit()" aria-label="Mese"></form>
</div>

@if (empty($rows))
    <div class="ef-empty">@if ($kind === 'dealer')Nessun dealer con contratti o rettifiche in {{ $month->translatedFormat('F Y') }}. Prima importa il ReportDealer del mese.@else Nessun compenso {{ $k['to'] }} in {{ $month->translatedFormat('F Y') }}. @endif</div>
@else
    @php($sent = collect($rows)->filter(fn ($r) => $r['sent']))
    <div class="ef-cols4 ef-block">
        <div class="ef-card"><div class="ef-label">{{ $k['label'] }} con compensi</div><p class="ef-kpi">{{ count($rows) }}</p></div>
        <div class="ef-card"><div class="ef-label">Imponibile totale</div><p class="ef-kpi">{{ $eur(collect($rows)->sum(fn ($r) => $r['billing']['taxable'])) }}</p></div>
        <div class="ef-card"><div class="ef-label">Inviati</div><p class="ef-kpi">{{ $sent->count() }}</p><div class="ef-muted">{{ $sent->filter(fn ($r) => $r['sent']->viewed_at)->count() }} già aperti</div></div>
        <div class="ef-card"><div class="ef-label">Da inviare</div><p class="ef-kpi {{ $toSend->isEmpty() ? 'ef-kpi--good' : '' }}">{{ $toSend->count() }}</p><div class="ef-muted">nuovi o con importi cambiati</div></div>
    </div>

    <form id="ef-send" method="post" action="{{ route('manager.billing-invites.send') }}" data-confirm="Inviare gli inviti selezionati {{ $k['to'] }}? Partiranno anche le email.">@csrf
        <input type="hidden" name="mese" value="{{ $month->format('Y-m') }}">
        <input type="hidden" name="a" value="{{ $kind }}">
    </form>
    <div class="ef-actions ef-block">
        <button class="ef-btn" type="submit" form="ef-send">Invia i selezionati</button>
        @if ($kind === 'dealer')<a class="ef-btn ef-btn--ghost" href="{{ route('invites.dealers-month', [$month->format('Y-m'), 'formato' => 'xlsx']) }}">Riepilogo Excel</a>@endif
    </div>
    @error($k['field'])<div class="ef-alert ef-alert--error">{{ $message }}</div>@enderror

    @include('partials.quick-filter', ['target' => '#qf-inviti', 'count' => count($rows), 'placeholder' => 'Cerca per nome o zona'])
    <div class="ef-table-wrap"><table class="ef-table ef-table--compact ef-table--cards ef-table--wrap" id="qf-inviti">
        <thead><tr><th><input type="checkbox" aria-label="Seleziona tutti quelli visibili" onclick="document.querySelectorAll('.ef-pick').forEach(c => { if (! c.closest('tr').hidden) c.checked = this.checked })"></th><th>{{ ['dealer' => 'Dealer', 'agenti' => 'Agente', 'capoarea' => 'Capoarea'][$kind] }}</th><th>Regime</th><th>Imponibile</th><th>Netto</th><th>Contatti</th><th>Stato</th><th></th></tr></thead>
        <tbody>
        @foreach ($rows as $r)
            @php($d = $r['party'])
            @php($s = $r['sent'])
            <tr>
                <td data-label="Invia"><input class="ef-pick" type="checkbox" form="ef-send" name="{{ $k['field'] }}[]" value="{{ $d->id }}" aria-label="Invia a {{ $r['name'] }}" @checked($toSend->contains(fn ($x) => $x['party']->id === $d->id))></td>
                <td data-label="Dealer"><strong>{{ $r['name'] }}</strong>@if ($r['sub'])<br><span class="ef-muted">{{ $r['sub'] }}</span>@endif</td>
                <td data-label="Regime">@if ($r['regime']){{ $regimes[$r['regime']] ?? $r['regime'] }}@else<span class="ef-badge ef-badge--warn">da indicare in anagrafica</span><br><span class="ef-muted">calcolato come ordinario</span>@endif</td>
                <td data-label="Imponibile">{{ $eur($r['billing']['taxable']) }}@if ($r['deferred'])<br><span class="ef-muted">{{ $eur($r['deferred']) }} di storni al mese dopo</span>@endif</td>
                <td data-label="Netto"><strong>{{ $eur($r['billing']['net']) }}</strong></td>
                <td data-label="Contatti">
                    @if ($r['email'])<span class="ef-muted">{{ $r['email'] }}</span>@else<span class="ef-badge ef-badge--warn">manca l'email</span>@endif<br>
                    @if ($r['whatsapp'])<span class="ef-muted">+{{ $r['whatsapp'] }}</span>@else<span class="ef-badge ef-badge--warn">manca il cellulare</span>@endif
                </td>
                <td data-label="Stato">
                    @if (! $s)
                        <span class="ef-badge">{{ $r['billing']['taxable'] > 0 ? 'da inviare' : 'niente da fatturare' }}</span>
                    @else
                        <span class="ef-badge ef-badge--ok">inviato il {{ $s->sent_at->format('d/m H:i') }}</span>@if ($s->version > 1) <span class="ef-muted">({{ $s->version }}° invio)</span>@endif
                        @if ($r['changed'])<br><span class="ef-badge ef-badge--warn">importi cambiati: reinvia</span>@endif
                        <br><span class="ef-muted">
                            Email: {{ $s->emailed_at ? 'partita' : ($s->email_error ? 'errore' : 'no') }} ·
                            WhatsApp: {{ $s->whatsapp_at ? 'aperto il '.$s->whatsapp_at->format('d/m') : 'no' }} ·
                            {{ $s->viewed_at ? 'letto il '.$s->viewed_at->format('d/m') : 'non ancora letto' }}
                        </span>
                    @endif
                </td>
                <td class="ef-actions">
                    <a class="ef-btn ef-btn--small ef-btn--ghost" href="{{ route($k['route'], [$d, $month->format('Y-m')]) }}" target="_blank" rel="noopener">Anteprima</a>
                    @if ($s && $r['whatsapp'])
                        <form method="post" action="{{ route('manager.billing-invites.whatsapp', $s) }}" target="_blank">@csrf<button class="ef-btn ef-btn--small ef-btn--whatsapp" type="submit">WhatsApp</button></form>
                    @endif
                </td>
            </tr>
        @endforeach
        </tbody>
    </table></div>
@endif
@endsection
