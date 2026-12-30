@extends('layouts.area')
@section('title', 'Area manager: prezzi degli ordini')
@section('nav')@include('partials.manager-nav')@endsection

@php
    // Campo con il prezzo di oggi già scritto all'italiana.
    $val = fn (string $key) => old(str_replace('.', '__', $key), \App\Services\OrderPrices::plain(data_get($prices, $key)));
@endphp

@section('content')
@include('manager.partials.plans-tabs')
<div class="cr-head">
    <h1>Prezzi degli ordini</h1>
    <x-page-help>Quello che salvi vale da subito nel catalogo e alla cassa di dealer e agenti, per gli ordini nuovi. Gli ordini già inviati non cambiano, nemmeno se il dealer passa da bonifico a carta.</x-page-help>
</div>
<p class="ef-muted">Vale per gli ordini nuovi: quelli già inviati non cambiano.@if ($updatedAt) Ultima modifica: {{ $updatedAt->format('d/m/Y H:i') }}.@endif</p>
@unless ($cardEnabled)
    <div class="ef-alert">Il pagamento con carta non è ancora attivo: i prezzi con carta si possono già impostare e i dealer li vedranno quando si attiva Stripe.</div>
@endunless
@if ($errors->any())
    <div class="ef-alert ef-alert--warn">@foreach ($errors->all() as $message)<div>{{ $message }}</div>@endforeach</div>
@endif

<form method="post" action="{{ route('manager.order-prices.update') }}" data-once>@csrf
    <section class="ef-card ef-block">
        <h2 class="ef-h2-small">Plafond ricariche Optima</h2>
        <div class="ef-cols3">
            @include('manager.partials.price-field', ['key' => 'plafond.threshold', 'label' => 'Soglia', 'unit' => '€', 'int' => true])
        </div>
        <div class="ef-table-wrap"><table class="ef-table">
            <thead><tr><th>Sconto (%)</th><th>Con bonifico</th><th>Con carta</th></tr></thead>
            <tbody>
                <tr><td>Fino alla soglia</td>
                    <td>@include('manager.partials.price-field', ['key' => 'plafond.discount_low', 'aria' => 'Sconto con bonifico fino alla soglia'])</td>
                    <td>@include('manager.partials.price-field', ['key' => 'card.plafond_discount_low', 'aria' => 'Sconto con carta fino alla soglia'])</td></tr>
                <tr><td>Oltre la soglia</td>
                    <td>@include('manager.partials.price-field', ['key' => 'plafond.discount_high', 'aria' => 'Sconto con bonifico oltre la soglia'])</td>
                    <td>@include('manager.partials.price-field', ['key' => 'card.plafond_discount_high', 'aria' => 'Sconto con carta oltre la soglia'])</td></tr>
            </tbody>
        </table></div>
    </section>

    <section class="ef-card ef-block">
        <h2 class="ef-h2-small">SIM altri operatori</h2>
        <p class="ef-muted">Il prezzo di ogni operatore si cambia nel <a class="ef-link" href="{{ route('manager.other-operators') }}">Listino altri operatori</a>.</p>
        <div class="ef-cols3">
            @include('manager.partials.price-field', ['key' => 'card.sim_altri_extra', 'label' => 'Aumento con carta', 'unit' => '€ a SIM'])
            @include('manager.partials.price-field', ['key' => 'sim_altri.shipping', 'label' => 'Trasporto', 'unit' => '€ a ordine'])
        </div>
    </section>

    <section class="ef-card ef-block">
        <h2 class="ef-h2-small">SIM Optima</h2>
        <p class="ef-muted">Stesso prezzo con bonifico e con carta. Superata la soglia, il prezzo più basso vale per tutte le SIM dell'ordine.</p>
        <div class="ef-cols3">
            @include('manager.partials.price-field', ['key' => 'sim_optima.threshold', 'label' => 'Soglia', 'unit' => 'SIM', 'int' => true])
            @include('manager.partials.price-field', ['key' => 'sim_optima.price_low_qty', 'label' => 'Prezzo fino alla soglia', 'unit' => '€ a SIM'])
            @include('manager.partials.price-field', ['key' => 'sim_optima.price_high_qty', 'label' => 'Prezzo oltre la soglia', 'unit' => '€ a SIM'])
            @include('manager.partials.price-field', ['key' => 'sim_optima.shipping', 'label' => 'Trasporto', 'unit' => '€ a ordine'])
        </div>
    </section>
    <button class="ef-btn" type="submit" style="margin-top:16px">Salva i prezzi</button>
</form>
@endsection
