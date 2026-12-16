<!DOCTYPE html>
<html lang="it">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex">
<title>Invito a fatturare {{ $recipient['name'] }} · {{ $month->translatedFormat('F Y') }}</title>
<style>
    body{font-family:Poppins,Arial,sans-serif;color:#1d1d1f;margin:0;background:#f3f5f8}
    .inv{max-width:820px;margin:24px auto;background:#fff;padding:40px 48px;box-shadow:0 2px 16px rgba(0,0,0,.08)}
    .inv h1{font-size:22px;margin:0 0 4px;color:#009fe3}
    .muted{color:#666;font-size:13px}
    .parties{display:flex;gap:32px;margin:28px 0}
    .parties>div{flex:1}
    .label{font-size:11px;text-transform:uppercase;letter-spacing:.05em;color:#888;margin-bottom:4px}
    table{width:100%;border-collapse:collapse;margin-top:12px}
    th,td{padding:8px 6px;border-bottom:1px solid #e5e7eb;text-align:left;font-size:14px}
    td.num,th.num{text-align:right;white-space:nowrap}
    .totals td{border:0;padding:4px 6px}
    .totals tr.strong td{font-weight:700;font-size:16px;border-top:2px solid #1d1d1f;padding-top:8px}
    .note{margin-top:24px;font-size:12px;color:#555}
    .actions{max-width:820px;margin:16px auto;text-align:right}
    .actions button,.actions a{font:inherit;padding:10px 20px;border-radius:999px;border:2px solid #009fe3;background:#009fe3;color:#fff;cursor:pointer;text-decoration:none;margin-left:8px}
    .actions a{background:#fff;color:#009fe3}
    @media print{body{background:#fff}.inv{box-shadow:none;margin:0;padding:0}.actions{display:none}}
</style>
</head>
<body>
@php
    $eur = fn (int $c) => \App\Services\ProductionReport::eur($c);
    $b = $billing;
    $company = config('effepi.company');
@endphp
<div class="actions">
    <a href="{{ url()->previous() }}">← Indietro</a>
    <a href="{{ request()->fullUrlWithQuery(['formato' => 'xlsx']) }}">Scarica Excel</a>
    <a href="{{ request()->fullUrlWithQuery(['formato' => 'csv']) }}">Scarica CSV</a>
    <button type="button" onclick="window.print()">Stampa o salva in PDF</button>
</div>
<div class="inv">
    <h1>Invito a fatturare</h1>
    <div class="muted">Compensi di {{ $month->translatedFormat('F Y') }} · riferimento {{ $reference }} · generato il {{ now()->format('d/m/Y') }}</div>

    <div class="parties">
        <div>
            <div class="label">Da fatturare a</div>
            <strong>{{ $company['name'] }}</strong>
            @foreach (array_filter([$company['address'], $company['vat'] ? 'P.IVA '.$company['vat'] : null]) as $row)<div class="muted">{{ $row }}</div>@endforeach
        </div>
        <div>
            <div class="label">{{ $kind === 'agente' ? 'Agente' : 'Dealer' }}</div>
            <strong>{{ $recipient['name'] }}</strong>
            @foreach ($recipient['rows'] as $row)<div class="muted">{{ $row }}</div>@endforeach
            <div class="muted">Regime: {{ $regimes[$regime] ?? 'da indicare (calcolato come ordinario)' }}</div>
        </div>
    </div>

    <table>
        <thead><tr><th>Voce</th><th>Dettaglio</th><th class="num">Importo</th></tr></thead>
        <tbody>
        @foreach ($lines as $l)
            <tr><td>{{ $l['label'] }}</td><td class="muted">{{ $l['detail'] }}</td><td class="num">{{ $eur($l['cents']) }}</td></tr>
        @endforeach
        </tbody>
    </table>

    <table class="totals">
        <tr><td></td><td class="num">Imponibile</td><td class="num" style="width:140px">{{ $eur($b['taxable']) }}</td></tr>
        <tr><td></td><td class="num">IVA {{ \App\Services\BillingCalculator::VAT_PERCENT }}%</td><td class="num">{{ $regime === 'forfettario' ? 'non dovuta' : $eur($b['vat']) }}</td></tr>
        <tr><td></td><td class="num">Totale documento</td><td class="num">{{ $eur($b['document_total']) }}</td></tr>
        @if ($b['withholding'])
            <tr><td></td><td class="num">Ritenuta d'acconto 23% sul 20%</td><td class="num">− {{ $eur($b['withholding']) }}</td></tr>
        @endif
        <tr class="strong"><td></td><td class="num">Netto da pagare</td><td class="num">{{ $eur($b['net']) }}</td></tr>
    </table>

    @if (! empty($optima))
        <p class="note"><strong>Invito Optima dello stesso mese</strong> (ID {{ $optima->invite_number ?? '—' }}): {{ $eur($optima->total_cents) }} di imponibile, differenza con il calcolo del portale {{ $eur($optima->total_cents - $b['taxable']) }}.</p>
    @endif
    <p class="note">
        @if ($regime === 'forfettario')Operazione in franchigia da IVA (regime forfettario): in fattura indicare la dicitura prevista e l'eventuale marca da bollo.@endif
        @if ($regime === 'ritenuta_ridotta')Ritenuta d'acconto nella misura ridotta: aliquota 23% sul 20% dei compensi.@endif
        Importi calcolati dal portale sui dati importati (ReportDealer e ordini) e sul piano compensi in vigore nel mese. Per correzioni contatta il back office.
    </p>
</div>
</body>
</html>
