@extends('emails.layout')
@section('content')
@php
    $eur = fn (int $c) => \App\Services\ProductionReport::eur($c);
    $b = $doc['billing'];
    $company = config('effepi.company');
    $td = 'padding:6px 8px;border-bottom:1px solid #dfe2e8';
@endphp
<p>Spett.le <strong>{{ $doc['recipient']['name'] }}</strong>,</p>
<p>in calce il riepilogo dei compensi da Voi maturati nel mese di <strong>{{ $doc['month']->translatedFormat('F Y') }}</strong>, pari a <strong>{{ $eur($b['taxable']) }}</strong> di imponibile.
Di seguito il layout della fattura da emettere.</p>
<table style="width:100%;border-collapse:collapse;font-size:14px">
    <tr style="background:#f2f3f7"><td colspan="2" style="padding:8px"><strong>Fattura n. ___ del ___</strong> · ID invito a fatturare: <strong>{{ $doc['reference'] }}</strong></td></tr>
    <tr><td style="{{ $td }}">Descrizione</td><td align="right" style="{{ $td }}">Compensi {{ $doc['month']->translatedFormat('F Y') }}</td></tr>
    <tr><td style="{{ $td }}">Imponibile</td><td align="right" style="{{ $td }}">{{ $eur($b['taxable']) }}</td></tr>
    <tr><td style="{{ $td }}">IVA {{ \App\Services\BillingCalculator::VAT_PERCENT }}%</td><td align="right" style="{{ $td }}">{{ $doc['regime'] === 'forfettario' ? 'non dovuta' : $eur($b['vat']) }}</td></tr>
    <tr><td style="{{ $td }}">Totale documento</td><td align="right" style="{{ $td }}">{{ $eur($b['document_total']) }}</td></tr>
    @if ($b['withholding'])
        <tr><td style="{{ $td }}">A detrarre: {{ \App\Services\BillingCalculator::withholdingLabel($doc['regime']) }}</td><td align="right" style="{{ $td }}">− {{ $eur($b['withholding']) }}</td></tr>
    @endif
    <tr><td style="padding:8px"><strong>Netto da pagare</strong></td><td align="right" style="padding:8px"><strong>{{ $eur($b['net']) }}</strong></td></tr>
</table>
@foreach ($doc['notes'] ?? [] as $note)
    <p style="color:#6b7280;font-size:13px;margin:8px 0 0">{{ $note }}</p>
@endforeach
<p>Intestate la fattura a <strong>{{ implode(', ', array_filter([$company['name'], $company['address'], $company['vat'] ? 'P.IVA '.$company['vat'] : null])) }}</strong>.</p>
<p>Il dettaglio contratto per contratto è nella vostra area riservata, dove potete anche stampare l'invito o salvarlo in PDF ed Excel:</p>
<p><a href="{{ route('billing-invites.show', $send) }}" style="display:inline-block;background:#00a9ea;color:#ffffff;text-decoration:none;padding:10px 20px;border-radius:999px;font-weight:bold">Apri l'invito a fatturare</a></p>
<p>Restiamo in attesa del documento per provvedere al regolare saldo.</p>
@endsection
