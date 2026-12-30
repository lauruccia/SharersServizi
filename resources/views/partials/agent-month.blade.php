{{-- Resoconto del mese di un agente: pezzi, target, fascia, compensi. Riceve $res (AgentEarnings::month), $agent facoltativo (regime e invito).
    Per un capoarea (AreaHeadEarnings::month): $areaHead = true, $head facoltativo (regime e invito) e $missingTargets = agenti senza target. --}}
@php
    $eur = fn (int $c) => \App\Services\ProductionReport::eur($c);
    $labels = \App\Models\Target::METRICS + \App\Models\PayPlanItem::AGENT_METRICS;
    $rowsShown = array_values(array_unique(array_merge(\App\Models\Target::AGENT_METRICS, array_keys($res['commissions']))));
@endphp
<div class="ef-table-wrap"><table class="ef-table ef-table--compact ef-table--cards">
    <thead><tr><th>Voce</th><th>Fatti</th><th>Target</th><th>Avanzamento</th><th>Fascia</th><th>Provvigioni</th></tr></thead>
    <tbody>
    @foreach ($rowsShown as $m)
        <tr>
            <td>{{ $labels[$m] }}</td>
            <td><strong>{{ $res['done'][$m] }}</strong></td>
            <td>{{ $res['target'][$m] ?? '—' }}</td>
            <td>
                @if ($res['percent'][$m] !== null)
                    <div class="ef-progress" aria-hidden="true"><span style="width:{{ min(100, $res['percent'][$m]) }}%"></span></div>
                    {{ number_format($res['percent'][$m], 0, ',', '.') }}%
                @else — @endif
            </td>
            <td>@if (isset($res['bands'][$m])) {{ $res['bands'][$m]['from'] > 0 ? 'da '.rtrim(rtrim(number_format($res['bands'][$m]['from'], 1, ',', ''), '0'), ',').(($res['bands'][$m]['basis'] ?? 'target') === 'qty' ? ' pz' : '%') : 'base' }} · {{ number_format($res['bands'][$m][$m], 2, ',', '.') }} € a pezzo @else — @endif</td>
            <td>{{ isset($res['commissions'][$m]) ? $eur($res['commissions'][$m]) : '—' }}</td>
        </tr>
    @endforeach
    </tbody>
</table></div>
@php($ft = $res['fixed_tier'] ?? null)
<div class="ef-order-line"><span>Fisso{{ $ft ? ' ('.($ft['percent'] === null ? 'target di luce e gas non assegnato: fascia più bassa' : 'luce e gas al '.number_format($ft['percent'], 0, ',', '.').'% del target').')' : '' }}</span><strong>{{ $eur($res['fixed']) }}</strong></div>
@if ($ft && $ft['next'] && $ft['missing'])
<p class="ef-muted">Con {{ $ft['missing'] === 1 ? 'un altro contratto' : 'altri '.$ft['missing'].' contratti' }} di luce o gas il fisso passa a {{ $eur((int) round($ft['next']['amount'] * 100)) }}.</p>
@endif
<div class="ef-order-line"><span>Bonus target del mese</span><strong>{{ $res['bonus'] ? $eur($res['bonus']) : 'non raggiunto' }}</strong></div>
@if ($res['month']->month % 3 === 0)
<div class="ef-order-line"><span>Premio produzione trimestrale</span><strong>{{ $res['quarterly'] ? $eur($res['quarterly']).' (pagato il mese dopo)' : 'non raggiunto' }}</strong></div>
@endif
@foreach ($res['extra_plans'] ?? [] as $x)
<div class="ef-order-line"><span>{{ $x['name'] }} (piano aggiuntivo)</span><strong>{{ $eur($x['cents']) }}</strong></div>
@endforeach
@empty($areaHead)
<div class="ef-order-line"><span>SIM altri operatori (ordini del mese)</span><strong>{{ $eur($res['other_operators'] ?? 0) }}</strong></div>
<div class="ef-order-line"><span>Acquisti Sharers dei tuoi dealer ({{ \App\Services\SharersReport::rateLabel() }} dell'imponibile)</span><strong>{{ $eur($res['sharers'] ?? 0) }}</strong></div>
@endempty
@if ($res['reversal'] ?? 0)
<div class="ef-order-line"><span>Storni di Optima ({{ $res['reversal_count'] }} {{ $res['reversal_count'] === 1 ? 'contratto' : 'contratti' }})</span><strong class="ef-kpi--risk">{{ $eur($res['reversal']) }}</strong></div>
@endif
<div class="ef-order-line"><span>Totale del mese (imponibile)</span><strong class="ef-kpi--good">{{ $eur($res['total']) }}</strong></div>
@isset($agent)
@include('partials.billing-lines', ['taxable' => $res['total'], 'regime' => $agent->billing_regime])
<p><a class="ef-btn ef-btn--small ef-btn--ghost" href="{{ route('invites.agent', [$agent, $res['month']->format('Y-m')]) }}">Invito a fatturare di {{ $res['month']->translatedFormat('F Y') }}</a></p>
@endisset
@isset($head)
@include('partials.billing-lines', ['taxable' => $res['total'], 'regime' => $head->billing_regime])
<p><a class="ef-btn ef-btn--small ef-btn--ghost" href="{{ route('invites.area-head', [$head, $res['month']->format('Y-m')]) }}">Invito a fatturare di {{ $res['month']->translatedFormat('F Y') }}</a></p>
@endisset
@if ($res['missed'] > 0)
<div class="ef-order-line"><span>Perdi se non raggiungi il target</span><strong class="ef-kpi--risk">{{ $eur($res['missed']) }}</strong></div>
@endif
@if (! empty($missingTargets))
<p class="ef-muted">Manca il target di {{ implode(', ', $missingTargets) }}: finché non c'è, il target del capoarea (somma dei suoi agenti) non si può calcolare e le voci senza target sono pagate alla fascia più bassa.</p>
@elseif (! $res['has_target'])
<p class="ef-muted">Target del mese non ancora assegnato: le provvigioni sono calcolate sulla fascia più bassa.</p>
@endif
