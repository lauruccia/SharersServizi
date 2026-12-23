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
    .inv h2{font-size:15px;margin:28px 0 0;color:#1d1d1f}
    .layout{margin:20px 0;padding:16px 20px;border:1px solid #e5e7eb;border-radius:10px;background:#fafbfc}
    .layout .totals td{border-bottom:1px solid #eef0f3;padding:6px}
    table.small th,table.small td{font-size:12px;padding:5px 4px}
    .banner{max-width:820px;margin:16px auto 0;padding:12px 16px;border-left:5px solid #c98a00;background:#fffaf0;font-size:14px}
    .banner a{color:#009fe3}
    @media print{.banner{display:none}body{background:#fff}.inv{box-shadow:none;margin:0;padding:0}.actions{display:none}}
</style>
</head>
<body>
@php
    $eur = fn (int $c) => \App\Services\ProductionReport::eur($c);
    $b = $billing;
    $company = config('effepi.company');
    $regimeLabel = \App\Services\BillingCalculator::REGIMES[$regime] ?? 'da indicare (calcolato come ordinario)';
    $sent = $sent ?? null;
    $issued = $issued_at ?? null;
    $contracts = $contracts ?? null;
@endphp
<div class="actions">
    <a href="{{ url()->previous() }}">← Indietro</a>
    <a href="{{ request()->fullUrlWithQuery(['formato' => 'xlsx']) }}">Scarica Excel</a>
    <a href="{{ request()->fullUrlWithQuery(['formato' => 'csv']) }}">Scarica CSV</a>
    <button type="button" onclick="window.print()">Stampa o salva in PDF</button>
</div>
@if (! empty($preview))
    <div class="banner">
        @if ($sent)
            Anteprima con i dati di oggi. {{ $recipient['name'] }} ha ricevuto l'invito il {{ $sent->sent_at->format('d/m/Y H:i') }} ({{ $eur($sent->taxable_cents) }} di imponibile)@if ($sent->taxable_cents !== $b['taxable']): <strong>gli importi sono cambiati, reinvialo</strong>@endif.
            <a href="{{ route('billing-invites.show', $sent) }}">Vedi la copia inviata</a>
        @else
            Anteprima: {{ $recipient['name'] }} non l'ha ancora ricevuto. Lo invii da <a href="{{ route('manager.billing-invites', array_filter(['mese' => $month->format('Y-m'), 'a' => ['agente' => 'agenti', 'capoarea' => 'capoarea'][$kind] ?? null])) }}">Inviti a fatturare</a>.
        @endif
    </div>
@endif
@if (! empty($provisional))
    <div class="banner">
        @if ($sent)
            Calcolo con i dati di oggi. L'invito ufficiale ti è stato inviato il {{ $sent->sent_at->format('d/m/Y') }}: <a href="{{ route('billing-invites.show', $sent) }}">apri l'invito inviato</a> ed emetti la fattura su quello.
        @else
            Calcolo provvisorio con i dati di oggi: può ancora cambiare. Emetti la fattura quando ricevi l'invito ufficiale dal back office (in area riservata, per email e su WhatsApp).
        @endif
    </div>
@endif
<div class="inv">
    <h1>Invito a fatturare · Proforma fattura</h1>
    <div class="muted">Compensi di {{ $month->translatedFormat('F Y') }} · ID invito a fatturare {{ $reference }} · {{ $issued ? 'inviato il '.$issued->format('d/m/Y') : 'generato il '.now()->format('d/m/Y') }}</div>

    <div class="parties">
        <div>
            <div class="label">Spett.le</div>
            <strong>{{ $recipient['name'] }}</strong>
            @foreach ($recipient['rows'] as $row)<div class="muted">{{ $row }}</div>@endforeach
            <div class="muted">Regime: {{ $regimeLabel }}</div>
        </div>
        <div>
            <div class="label">Fattura da intestare a</div>
            <strong>{{ $company['name'] }}</strong>
            @foreach (array_filter([$company['address'], $company['vat'] ? 'P.IVA '.$company['vat'] : null]) as $row)<div class="muted">{{ $row }}</div>@endforeach
        </div>
    </div>

    <p>{{ ['agente' => 'Gentile Agente', 'capoarea' => 'Gentile Capoarea'][$kind] ?? 'Gentile Partner' }},<br>
    in calce il riepilogo dettagliato dei compensi da Voi maturati nel mese di {{ $month->translatedFormat('F Y') }}, pari a <strong>{{ $eur($b['taxable']) }}</strong>.@if ($b['taxable'] > 0) Di seguito il layout della fattura da emettere.@else Questo mese non c'è niente da fatturare.@endif
    @if (! empty($deferred)) Gli storni di Optima superano i compensi del mese: {{ $eur(-$deferred) }} si toglieranno dal mese dopo.@endif</p>

    <div class="layout">
        <div class="label">Layout della fattura da emettere</div>
        <table class="totals">
            <tr><td>Fattura n. ______ del ____/____/________</td><td class="num">ID invito a fatturare: <strong>{{ $reference }}</strong></td></tr>
            <tr><td>Descrizione</td><td class="num">Compensi {{ $month->translatedFormat('F Y') }} come da invito {{ $reference }}</td></tr>
            <tr><td>Imponibile</td><td class="num" style="width:180px">{{ $eur($b['taxable']) }}</td></tr>
            <tr><td>IVA {{ \App\Services\BillingCalculator::VAT_PERCENT }}%</td><td class="num">{{ $regime === 'forfettario' ? 'non dovuta' : $eur($b['vat']) }}</td></tr>
            <tr><td>Totale documento</td><td class="num">{{ $eur($b['document_total']) }}</td></tr>
            @if ($b['withholding'])
                <tr><td>A detrarre: {{ \App\Services\BillingCalculator::withholdingLabel($regime) }}</td><td class="num">− {{ $eur($b['withholding']) }}</td></tr>
            @endif
            <tr class="strong"><td>Netto da pagare</td><td class="num">{{ $eur($b['net']) }}</td></tr>
        </table>
        @foreach ($notes ?? \App\Services\BillingCalculator::invoiceNotes($regime, $b['taxable']) as $note)
            <p class="note">{{ $note }}</p>
        @endforeach
    </div>

    <h2>Riepilogo compensi</h2>
    <table>
        <thead><tr><th>Voce</th><th>Dettaglio</th><th class="num">Importo</th></tr></thead>
        <tbody>
        @foreach ($lines as $l)
            <tr><td>{{ $l['label'] }}</td><td class="muted">{{ $l['detail'] }}</td><td class="num">{{ $eur($l['cents']) }}</td></tr>
        @endforeach
        </tbody>
    </table>

    @if ($contracts && (! empty($contracts['rows']) || $contracts['bonus']))
        <h2>Dettaglio contratti</h2>
        <table class="small">
            <thead><tr><th>Id Ctr</th><th>Data stipula</th><th>Cliente</th><th>Bus-Con</th><th>Tipo contratto</th><th class="num">Totale a Ctr</th><th>Note</th></tr></thead>
            <tbody>
            @foreach ($contracts['rows'] as $c)
                <tr><td>{{ $c['contract'] }}</td><td>{{ $c['date'] }}</td><td>{{ $c['customer'] }}</td><td>{{ $c['segment'] }}</td><td>{{ $c['type'] }}</td><td class="num">{{ $eur($c['cents']) }}</td><td class="muted">{{ $c['note'] }}</td></tr>
            @endforeach
            @if ($contracts['bonus'])
                <tr><td colspan="5">Bonus di scaglione (non legato a un singolo contratto)</td><td class="num">{{ $eur($contracts['bonus']) }}</td><td></td></tr>
            @endif
            </tbody>
        </table>
    @endif

    @if (! empty($optima) && ! empty($preview))
        <p class="note"><strong>Invito Optima dello stesso mese</strong> (ID {{ $optima->invite_number ?? '—' }}): {{ $eur($optima->total_cents) }} di imponibile, differenza con il calcolo del portale {{ $eur($optima->total_cents - $b['taxable']) }}.</p>
    @endif
    <p class="note">Dati per la fatturazione: {{ implode(', ', array_filter([$company['name'], $company['address'], $company['vat'] ? 'P.IVA '.$company['vat'] : null])) }}.
        Restiamo in attesa del documento per provvedere al regolare saldo. Importi calcolati dal portale sui dati importati (ReportDealer e ordini) e sul piano compensi in vigore nel mese: per correzioni contattate il back office.</p>
</div>
</body>
</html>
