@extends('layouts.area')
@section('title', 'Area manager: compensi dealer per operatore')
@section('nav')@include('partials.manager-nav')@endsection

@section('content')
@include('manager.partials.plans-tabs')
<div class="cr-head">
    <h1>Contratti altri operatori</h1>
    <x-page-help>Optima usa il ReportDealer. Per gli altri operatori crei qui l'operatore e importi i loro file dei contratti scegliendo le colonne; il piano compensi (voci, scaglioni, a chi si applica) si compone in <a class="ef-link" href="{{ route('manager.pay-plans') }}">Piani compensi</a>. I compensi entrano nell'invito a fatturare del dealer.</x-page-help>
</div>

<form class="ef-card ef-block" method="post" action="{{ route('manager.compensation-operators.store') }}">@csrf
    <div class="ef-cols3">
        <div class="ef-field"><label for="name">Nuovo operatore</label><input class="ef-input" id="name" name="name" value="{{ old('name') }}" required maxlength="80" placeholder="Es. Edison, Enel, Iliad">
            @error('name')<div class="ef-muted" style="color:var(--red)">{{ $message }}</div>@enderror</div>
    </div>
    <button class="ef-btn" type="submit">Crea operatore</button>
</form>

<div class="ef-card ef-block">
    <div class="ef-table-wrap"><table class="ef-table ef-table--compact ef-table--cards">
        <thead><tr><th>Operatore</th><th>Piani compensi</th><th>Contratti importati</th><th>Stato</th><th></th></tr></thead>
        <tbody>
        <tr><td><strong>Optima</strong></td><td><a class="ef-link" href="{{ route('manager.pay-plans') }}">Piani Optima</a></td><td>dal ReportDealer</td><td><span class="ef-badge ef-badge--ok">Attivo</span></td>
            <td><a class="ef-btn ef-btn--small ef-btn--ghost" href="{{ route('manager.pay-plans') }}">Apri</a></td></tr>
        @foreach ($operators as $op)
            <tr>
                <td><strong>{{ $op->name }}</strong></td>
                <td>@forelse ($plans->get($op->id, collect()) as $pp){{ $pp->name }}@unless ($pp->active) (disabilitato) @endunless @if (! $loop->last) · @endif @empty <a class="ef-link" href="{{ route('manager.pay-plans.create', ['operatore' => $op->id]) }}">da creare</a> @endforelse</td>
                <td>{{ $op->contracts_count }}</td>
                <td>@if ($op->active)<span class="ef-badge ef-badge--ok">Attivo</span>@else<span class="ef-badge">Disattivato</span>@endif</td>
                <td><a class="ef-btn ef-btn--small ef-btn--ghost" href="{{ route('manager.compensation-operators.show', $op) }}">Apri</a></td>
            </tr>
        @endforeach
        </tbody>
    </table></div>
</div>
@endsection
