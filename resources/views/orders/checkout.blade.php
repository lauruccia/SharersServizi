@extends('layouts.area')
@section('title', 'Cassa')

@php
    $euro = fn ($v) => number_format((float) $v, 2, ',', '.').' €';
    $labels = \App\Models\Order::TYPES;
    $selected = array_key_exists(old('payment_method', ''), $methods) ? old('payment_method') : array_key_first($methods);
    $v = fn (string $key) => old($key, $delivery[$key] ?? '');
@endphp

@section('content')
<div class="ef-shop">
    <p><a class="ef-link" href="{{ route('orders.shop') }}">← Modifica il carrello</a></p>
    <h1>Consegna e pagamento</h1>
    <ol class="ef-co-steps" aria-label="Passaggi dell'ordine">
        <li class="is-done">Prodotti</li>
        <li class="is-on" aria-current="step">Consegna e pagamento</li>
        <li>Conferma</li>
    </ol>

    <div class="ef-checkout ef-checkout--cassa">
        <form class="ef-checkout__main" id="cassa" method="post" action="{{ route('orders.place') }}" data-once>
            @csrf
            <input type="hidden" name="token" value="{{ $token }}">
            @foreach ($quotes as $method => $quote)<input type="hidden" name="quoted[{{ $method }}]" value="{{ $quote['summary']['total'] }}">@endforeach

            <section class="ef-card ef-co-box">
                <h2>Per chi</h2>
                <p><strong>{{ $dealer->business_name }}</strong>@if ($dealer->vat_number) · P. IVA {{ $dealer->vat_number }}@endif<br>
                    <span class="ef-muted">Agente: {{ $dealer->agent?->user?->name ?? '—' }} · copia dell'ordine a {{ $copyEmail }}</span></p>
            </section>

            <section class="ef-card ef-co-box">
                <h2>Dove consegniamo</h2>
                <div class="ef-field">
                    <label for="delivery_contact">Presso (negozio o persona di riferimento)</label>
                    <input class="ef-input" id="delivery_contact" name="delivery_contact" maxlength="120" value="{{ $v('delivery_contact') }}" autocomplete="name">
                </div>
                <div class="ef-field">
                    <label for="delivery_address">Via e numero civico</label>
                    <input class="ef-input" id="delivery_address" name="delivery_address" maxlength="255" value="{{ $v('delivery_address') }}" autocomplete="address-line1" required>
                </div>
                <div class="ef-co-grid">
                    <div class="ef-field">
                        <label for="delivery_zip">CAP</label>
                        <input class="ef-input" id="delivery_zip" name="delivery_zip" inputmode="numeric" pattern="[0-9]{5}" maxlength="5" value="{{ $v('delivery_zip') }}" autocomplete="postal-code" required>
                    </div>
                    <div class="ef-field">
                        <label for="delivery_city">Città</label>
                        <input class="ef-input" id="delivery_city" name="delivery_city" maxlength="120" value="{{ $v('delivery_city') }}" autocomplete="address-level2" required>
                    </div>
                    <div class="ef-field">
                        <label for="delivery_province">Prov.</label>
                        <input class="ef-input" id="delivery_province" name="delivery_province" maxlength="2" pattern="[A-Za-z]{2}" value="{{ $v('delivery_province') }}" autocomplete="address-level1" style="text-transform:uppercase" required>
                    </div>
                </div>
                <div class="ef-field">
                    <label for="delivery_phone">Telefono per il corriere</label>
                    <input class="ef-input" id="delivery_phone" name="delivery_phone" type="tel" inputmode="tel" maxlength="40" value="{{ $v('delivery_phone') }}" autocomplete="tel" required>
                </div>
            </section>

            <section class="ef-card ef-co-box">
                <h2>Come paghi</h2>
                <div class="ef-pay">
                    @foreach ($methods as $method => $label)
                        <label class="ef-pay__opt">
                            <input type="radio" name="payment_method" value="{{ $method }}" @checked($selected === $method) required>
                            <span><strong>{{ $label }} · {{ $euro($quotes[$method]['summary']['total']) }}</strong>
                                <small>{{ $method === 'carta' ? 'Paghi subito sulla pagina sicura di Stripe: l\'ordine risulta pagato appena finisci.' : 'Dopo la conferma vedi IBAN e causale da copiare. La merce parte quando arriva il bonifico.' }}</small></span>
                        </label>
                    @endforeach
                </div>
                @if ($cardBlocked)
                    <p class="ef-muted ef-small">In questo carrello c'è merce con il trasporto da calcolare: per questo ordine si paga con bonifico.</p>
                @endif
            </section>

            <section class="ef-card ef-co-box">
                <h2>Note <span class="ef-muted ef-small">(facoltative)</span></h2>
                <textarea class="ef-input" id="notes" name="notes" maxlength="2000" rows="3" aria-label="Note per il back office" placeholder="Orari di consegna, richieste particolari…">{{ old('notes') }}</textarea>
            </section>
        </form>

        <aside class="ef-checkout__side">
            <section class="ef-card ef-co-box">
                <div class="ef-co-sumhead"><h2>Il tuo ordine</h2><a class="ef-link" href="{{ route('orders.shop') }}">Modifica</a></div>
                @foreach ($quotes as $method => ['parts' => $parts, 'summary' => $summary])
                <div data-pay-view="{{ $method }}" @if ($method !== $selected) hidden @endif>
                @if (count($quotes) > 1)<p class="ef-muted ef-small">Prezzi con {{ mb_strtolower($methods[$method]) }}</p>@endif
                @foreach ($parts as $type => $part)
                    <h3 class="ef-co-part">{{ $labels[$type] }}</h3>
                    @include('orders.partials.lines', ['items' => $part['items'], 'shipping' => $part['shipping'], 'total' => $part['total']])
                    <p class="ef-muted ef-small">{{ $part['vat_note'] }}</p>
                @endforeach
                <div class="ef-co-total"><span>Totale{{ $summary['unknown_shipping'] ? ' (trasporto da comunicare escluso)' : '' }}</span><strong>{{ $euro($summary['total']) }}</strong></div>
                @if (count($parts) > 1)
                    <p class="ef-muted ef-small">Arriva come un ordine solo, diviso in {{ count($parts) }} parti per la fatturazione (IVA e trasporto diversi per tipo).</p>
                @endif
                </div>
                @endforeach
                <button class="ef-btn ef-btn--block ef-co-desk" type="submit" form="cassa">Conferma e invia l'ordine</button>
                <p class="ef-muted ef-small">I prezzi li ricalcola il portale all'invio. La merce viene evasa alla ricezione del pagamento.</p>
            </section>
            <form method="post" action="{{ route('orders.cart.clear') }}" data-confirm="Svuotare il carrello?">@csrf
                <button class="ef-btn ef-btn--ghost ef-btn--small" type="submit">Svuota il carrello</button>
            </form>
        </aside>
    </div>

    <div class="ef-cartbar ef-cartbar--checkout">
        <div class="ef-cartbar__sum"><span>Totale</span>@foreach ($quotes as $method => $quote)<strong data-pay-view="{{ $method }}" @if ($method !== $selected) hidden @endif>{{ $euro($quote['summary']['total']) }}</strong>@endforeach</div>
        <button class="ef-btn" type="submit" form="cassa">Conferma ordine</button>
    </div>
</div>
@endsection
