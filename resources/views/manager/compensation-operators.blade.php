@extends('layouts.area')
@section('title', 'Area manager: compensi dealer per operatore')
@section('nav')@include('partials.manager-nav')@endsection

@section('content')
@include('manager.partials.plans-tabs')
<h1>Compensi dealer per operatore</h1>
<p class="ef-muted">Optima ha il suo piano (scheda "Dealer Optima"). Per gli altri operatori crei qui l'operatore, inserisci a mano gli scaglioni per prodotto (SIM, luce, gas, fibra) e importi i loro file dei contratti scegliendo le colonne. Lo scaglione si conta sui contratti del dealer nel mese e vale per tutti i contratti del mese. I compensi entrano nell'invito a fatturare del dealer.</p>

<form class="ef-card ef-block" method="post" action="{{ route('manager.compensation-operators.store') }}">@csrf
    <div class="ef-cols3">
        <div class="ef-field"><label for="name">Nuovo operatore</label><input class="ef-input" id="name" name="name" value="{{ old('name') }}" required maxlength="80" placeholder="Es. Edison, Enel, Iliad">
            @error('name')<div class="ef-muted" style="color:var(--red)">{{ $message }}</div>@enderror</div>
    </div>
    <button class="ef-btn" type="submit">Crea operatore</button>
</form>

<div class="ef-card ef-block">
    <div class="ef-table-wrap"><table class="ef-table ef-table--compact ef-table--cards">
        <thead><tr><th>Operatore</th><th>Scaglioni</th><th>Contratti importati</th><th>Stato</th><th></th></tr></thead>
        <tbody>
        <tr><td><strong>Optima</strong></td><td>SIM, fibra, energia, bonus SDD ed email</td><td>dal ReportDealer</td><td><span class="ef-badge ef-badge--ok">Attivo</span></td>
            <td><a class="ef-btn ef-btn--small ef-btn--ghost" href="{{ route('manager.plan') }}">Apri</a></td></tr>
        @foreach ($operators as $op)
            <tr>
                <td><strong>{{ $op->name }}</strong></td>
                <td>@forelse ($op->tiers->groupBy('product') as $product => $tiers){{ \App\Models\CompensationOperator::PRODUCTS[$product] }} ({{ $tiers->count() }})@if (! $loop->last) · @endif @empty <span class="ef-muted">da inserire</span> @endforelse</td>
                <td>{{ $op->contracts_count }}</td>
                <td>@if ($op->active)<span class="ef-badge ef-badge--ok">Attivo</span>@else<span class="ef-badge">Disattivato</span>@endif</td>
                <td><a class="ef-btn ef-btn--small ef-btn--ghost" href="{{ route('manager.compensation-operators.show', $op) }}">Apri</a></td>
            </tr>
        @endforeach
        </tbody>
    </table></div>
</div>
@endsection
