{{-- Target del mese, siti dei clienti e ordini dai siti: inserimento a mano. --}}
@php
    $goal = \App\Services\SharersSitesReport::target(now());
    $sites = \App\Models\SharersSite::query()->orderBy('customer_name')->get();
    $siteOrders = \App\Models\SharersSiteOrder::query()->whereNull('data_import_id')->latest('id')->limit(20)->get();
@endphp
<div class="ef-cols2 ef-block">
    <form class="ef-card" id="target-sharers" method="post" action="{{ route('manager.data.sharers-target') }}">@csrf
        <h2 class="ef-h2-small">Target Sharers del mese</h2>
        <div class="ef-field"><label for="t-month">Mese</label><input class="ef-input" id="t-month" type="month" name="month" value="{{ old('month', now()->format('Y-m')) }}" required></div>
        <div class="ef-cols2">
            <div class="ef-field"><label for="t-amount">Acquisti dei dealer (€)</label><input class="ef-input" id="t-amount" name="target_amount" inputmode="decimal" value="{{ old('target_amount', $goal['cents'] !== null ? number_format($goal['cents'] / 100, 2, ',', '') : '') }}"></div>
            <div class="ef-field"><label for="t-signups">Iscrizioni (nuovi clienti con sito)</label><input class="ef-input" id="t-signups" type="number" min="0" name="signups" value="{{ old('signups', $goal['signups']) }}"></div>
        </div>
        <button class="ef-btn ef-btn--small" type="submit">Salva il target</button>
    </form>
    <form class="ef-card" method="post" action="{{ route('manager.data.site') }}">@csrf
        <h2 class="ef-h2-small">Aggiungi o aggiorna un cliente con il suo sito</h2>
        <div class="ef-cols2">
            <div class="ef-field"><label for="s-name">Cliente</label><input class="ef-input" id="s-name" name="customer_name" maxlength="190" value="{{ old('customer_name') }}" required></div>
            <div class="ef-field"><label for="s-date">Data di adesione</label><input class="ef-input" id="s-date" type="date" name="joined_at" value="{{ old('joined_at', now()->toDateString()) }}" required></div>
            <div class="ef-field"><label for="s-site">Sito</label><input class="ef-input" id="s-site" name="site" maxlength="190" placeholder="negozio.sharers.it" value="{{ old('site') }}" required></div>
            <div class="ef-field"><label for="s-sub">Iscritti al sito</label><input class="ef-input" id="s-sub" type="number" min="0" name="subscribers" value="{{ old('subscribers', 0) }}" required></div>
        </div>
        <button class="ef-btn ef-btn--small" type="submit">Salva il sito</button>
    </form>
    <form class="ef-card" method="post" action="{{ route('manager.data.site-order') }}">@csrf
        <h2 class="ef-h2-small">Aggiungi un ordine arrivato da un sito</h2>
        <div class="ef-cols2">
            <div class="ef-field"><label for="o-site">Sito</label><input class="ef-input" id="o-site" name="order_site" maxlength="190" list="sharers-sites" value="{{ old('order_site') }}" required>
                <datalist id="sharers-sites">@foreach ($sites as $s)<option value="{{ $s->site }}">{{ $s->customer_name }}</option>@endforeach</datalist></div>
            <div class="ef-field"><label for="o-date">Data</label><input class="ef-input" id="o-date" type="date" name="ordered_at" value="{{ old('ordered_at', now()->toDateString()) }}" required></div>
            <div class="ef-field"><label for="o-number">Numero ordine</label><input class="ef-input" id="o-number" name="number" maxlength="80" value="{{ old('number') }}"></div>
            <div class="ef-field"><label for="o-amount">Importo (€)</label><input class="ef-input" id="o-amount" name="order_amount" inputmode="decimal" value="{{ old('order_amount') }}" required></div>
        </div>
        <button class="ef-btn ef-btn--small" type="submit">Registra l'ordine</button>
    </form>
    @if ($sites->isNotEmpty() || $siteOrders->isNotEmpty())
    <div class="ef-card">
        <h2 class="ef-h2-small">Siti e ordini inseriti</h2>
        <details class="ef-details"><summary>Siti ({{ $sites->count() }})</summary>
            @foreach ($sites as $s)
                <form class="ef-order-line ef-order-line--split" method="post" action="{{ route('manager.data.site.destroy', $s) }}" data-confirm="Eliminare il sito {{ $s->site }}? I suoi ordini restano.">@csrf
                    <span>{{ $s->customer_name }} <span class="ef-muted">· {{ $s->site }}</span></span><button class="ef-btn ef-btn--small ef-btn--ghost" type="submit">Elimina</button></form>
            @endforeach
        </details>
        <details class="ef-details"><summary>Ultimi ordini inseriti a mano ({{ $siteOrders->count() }})</summary>
            @foreach ($siteOrders as $o)
                <form class="ef-order-line ef-order-line--split" method="post" action="{{ route('manager.data.site-order.destroy', $o) }}" data-confirm="Eliminare questo ordine?">@csrf
                    <span>{{ $o->ordered_at->format('d/m/Y') }} · {{ $o->site }}@if ($o->number) · {{ $o->number }}@endif · {{ \App\Services\ProductionReport::eur($o->amount_cents) }}</span><button class="ef-btn ef-btn--small ef-btn--ghost" type="submit">Elimina</button></form>
            @endforeach
        </details>
    </div>
    @endif
</div>
