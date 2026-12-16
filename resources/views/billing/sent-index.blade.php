@extends('layouts.area')
@section('title', 'Inviti a fatturare')

@php($eur = fn (int $c) => \App\Services\ProductionReport::eur($c))
@section('content')
<h1>Inviti a fatturare</h1>
<p class="ef-muted">
    @if ($isDealer)
        Qui trovi gli inviti a fatturare che ti manda il back office, mese per mese: apri l'invito per vedere il layout della fattura da emettere e il dettaglio dei contratti, e per stamparlo o salvarlo in PDF o Excel.
    @else
        Inviti a fatturare inviati dal back office ai dealer che segui.
    @endif
</p>
@if ($sends->isEmpty())
    <div class="ef-empty">Non hai ancora ricevuto inviti a fatturare.</div>
@else
    <div class="ef-table-wrap"><table class="ef-table ef-table--compact ef-table--cards">
        <thead><tr><th>Mese</th>@unless ($isDealer)<th>Dealer</th>@endunless<th>Imponibile</th><th>Netto da pagare</th><th>Inviato il</th><th></th></tr></thead>
        <tbody>
        @foreach ($sends as $s)
            <tr>
                <td data-label="Mese"><strong>{{ ucfirst($s->month->translatedFormat('F Y')) }}</strong>@if ($isDealer && ! $s->viewed_at) <span class="ef-badge ef-badge--warn">nuovo</span>@endif</td>
                @unless ($isDealer)<td data-label="Dealer">{{ $s->dealer->business_name }}</td>@endunless
                <td data-label="Imponibile">{{ $eur($s->taxable_cents) }}</td>
                <td data-label="Netto"><strong>{{ $eur($s->net_cents) }}</strong></td>
                <td data-label="Inviato il">{{ $s->sent_at->format('d/m/Y') }}</td>
                <td class="ef-actions"><a class="ef-btn ef-btn--small" href="{{ route('billing-invites.show', $s) }}">Apri</a>
                    <a class="ef-link" href="{{ route('billing-invites.show', [$s, 'formato' => 'xlsx']) }}">Excel</a></td>
            </tr>
        @endforeach
        </tbody>
    </table></div>
    {{ $sends->links() }}
@endif
@endsection
