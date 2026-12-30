<!DOCTYPE html>
<html lang="it">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex">
<title>Confronto bollette · {{ $c->title() }}</title>
<style>
    body{font-family:Poppins,Arial,sans-serif;color:#1d1d1f;margin:0;background:#f3f5f8;font-size:14px}
    .doc{max-width:820px;margin:24px auto;background:#fff;padding:40px 48px;box-shadow:0 2px 16px rgba(0,0,0,.08)}
    .head{display:flex;justify-content:space-between;gap:24px;align-items:flex-start}
    .head img{height:72px;width:auto}
    h1{font-size:22px;margin:0 0 4px}
    h2{font-size:15px;margin:28px 0 0}
    .muted{color:#666;font-size:13px}
    .parties{display:flex;flex-wrap:wrap;gap:24px 32px;margin:24px 0}
    .parties>div{flex:1 1 220px}
    .label{font-size:11px;text-transform:uppercase;letter-spacing:.05em;color:#777;margin-bottom:4px}
    table{width:100%;border-collapse:collapse;margin-top:10px}
    th,td{padding:7px 6px;border-bottom:1px solid #e5e7eb;text-align:left;font-size:13px;vertical-align:top}
    td.num,th.num{text-align:right;white-space:nowrap}
    tr.strong td{font-weight:700;border-top:2px solid #1d1d1f;border-bottom:0}
    .grand{display:flex;justify-content:space-between;margin-top:22px;padding:12px 6px;border-top:2px solid #1d1d1f;border-bottom:2px solid #1d1d1f;font-size:17px;font-weight:700}
    .part{break-inside:avoid}
    .wrap{overflow-x:auto}
    .actions{max-width:820px;margin:16px auto;text-align:right}
    .actions button,.actions a{font:inherit;padding:10px 20px;border-radius:999px;border:2px solid #0086c8;background:#0086c8;color:#fff;cursor:pointer;text-decoration:none;margin-left:8px;display:inline-block}
    .actions a{background:#fff;color:#0086c8}
    @media (max-width:640px){.doc{margin:12px;padding:20px 16px}.actions{margin:12px}}
    @media print{body{background:#fff}.doc{box-shadow:none;margin:0;padding:0;max-width:none}.actions{display:none}.wrap{overflow:visible}@page{margin:14mm}}
    .save{margin:20px 0;padding:16px 20px;border:2px solid #1f8a3b;border-radius:10px;break-inside:avoid}
    .save b{display:block;font-size:30px;line-height:1.2;color:#1a7331}
    .save.neg{border-color:#b42318}.save.neg b{color:#b42318}
</style>
</head>
<body>
@php
    $r = $c->result;
    $euro = fn ($v) => \App\Models\BillComparison::euro($v);
    $contact = $c->dealer?->phone ?: ($c->user?->bookingPhone());
@endphp
<div class="actions">
    <a href="{{ route('comparator.show', $c) }}">← Torna al confronto</a>
    <button type="button" onclick="window.print()">Stampa o salva in PDF</button>
</div>
<div class="doc">
    <div class="head">
        <div>
            <h1>Confronto bollette</h1>
            <div class="muted">Del {{ $c->created_at->format('d/m/Y') }}@if ($c->customer_name) · per {{ $c->customer_name }}@endif</div>
            <div class="muted">Preparato da {{ $c->sender() }}@if ($contact), tel. {{ $contact }}@endif</div>
        </div>
        <img src="{{ asset('img/logo-effepi-telefonia.png') }}" alt="Effepi Telefonia">
    </div>

    @if ($r['month'] !== null)
        <div class="save @if ($r['month'] < 0) neg @endif">{{ $r['month'] >= 0 ? 'Risparmio stimato' : 'Maggiore spesa stimata' }}
            <b>{{ $euro(abs($r['year'])) }} all'anno</b>{{ $euro(abs($r['month'])) }} al mese @if ($r['percent'] > 0) · −{{ $r['percent'] }}% sulla spesa attuale @endif</div>
    @endif

    <div class="wrap"><table>
        <thead><tr><th>Servizio</th><th class="num">Oggi al mese</th><th class="num">Con noi al mese</th><th class="num">Risparmio al mese</th></tr></thead>
        <tbody>
        @foreach ($r['rows'] as $row)
            <tr><td><strong>{{ $row['title'] }}@if ($row['label']) · {{ $row['label'] }}@endif</strong>@if ($row['offer'])<div class="muted">Offerta {{ $row['offer'] }}</div>@endif @if ($row['note'])<div class="muted">{{ $row['note'] }}</div>@endif</td>
                <td class="num">{{ $euro($row['current']) }}</td><td class="num">{{ $euro($row['new']) }}</td><td class="num">{{ $euro($row['save']) }}</td></tr>
        @endforeach
        </tbody>
    </table></div>

    @foreach ($r['rows'] as $row)
        @continue(! $row['detail'])
        @php
            $d = $row['detail'];
            $per = $d['months'] === 2 ? 'nel bimestre' : 'nel mese';
        @endphp
        <section class="part">
            <h2>{{ $row['title'] }}@if ($row['label']) · {{ $row['label'] }}@endif: come è calcolato</h2>
            <div class="muted">{{ $d['period'] }} · {{ \App\Services\ComparatorRates::plain($d['consumption']) }} {{ $d['unit'] }} · {{ $d['index'] }}{{ $d['months'] === 2 ? ' medio' : '' }} {{ number_format($d['index_value'], 6, ',', '.') }} €/{{ $d['unit'] }}</div>
            <table><tbody>
                @foreach ($d['lines'] as [$label, $amount])<tr><td>{{ $label }}</td><td class="num">{{ $euro($amount) }}</td></tr>@endforeach
                <tr class="strong"><td>{{ $row['offer'] }}, totale {{ $per }}</td><td class="num">{{ $euro($d['total']) }}</td></tr>
                @if ($d['current_total'] !== null)<tr><td>Bolletta attuale {{ $per }} (consumi {{ $euro($d['current_use']) }}, quota fissa {{ $euro($d['current_fixed']) }})</td><td class="num">{{ $euro($d['current_total']) }}</td></tr>@endif
            </tbody></table>
        </section>
    @endforeach

    <p class="muted">Importi IVA esclusa. Per luce e gas il confronto riguarda la materia energia e la quota fissa: trasporto, oneri di sistema e imposte restano esclusi, quindi non è il totale della bolletta. La stima annua ripete per 12 mesi i consumi e i prezzi del periodo scelto. È una simulazione basata sui dati forniti, non un preventivo né una proposta contrattuale.</p>
</div>
</body>
</html>
