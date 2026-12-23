{{-- Produttività della rete (disegno "Area amministratore" del cliente): totali dall'apertura del codice e mese rispetto al target. --}}
@php
    $metrics = \App\Services\NetworkProductivity::METRICS;
    $num = fn ($v) => number_format((int) $v, 0, ',', '.');
    $keep = request()->except(['rete', 'page']);
@endphp
<div class="ef-dash__head" id="produttivita">
    <div>
        <h2 class="ef-dash__title">Produttività della rete</h2>
        <p class="ef-muted">Totali dall'apertura del codice{{ $productivity['since'] ? ' (dati da '.\Illuminate\Support\Carbon::parse($productivity['since'].'-01')->translatedFormat('F Y').')' : '' }} e avanzamento di {{ now()->translatedFormat('F') }} rispetto al target.</p>
    </div>
    <nav class="ef-actions" aria-label="Vedi la produttività per">
        @foreach (\App\Services\NetworkProductivity::VIEWS as $key => $label)
            <a class="ef-btn ef-btn--small @if ($networkView !== $key) ef-btn--ghost @endif" href="{{ route('manager.dashboard', ['rete' => $key] + $keep) }}#produttivita" @if ($networkView === $key) aria-current="true" @endif>{{ $label }}</a>
        @endforeach
    </nav>
</div>
@if ($networkRows->isEmpty())
    <div class="ef-empty">Ancora nessun contratto.</div>
@else
<div class="ef-table-wrap ef-table-wrap--cards" style="margin:12px 0"><table class="ef-table ef-table--compact ef-table--cards">
    <thead><tr><th>{{ $networkView === 'agenti' ? 'Agente' : \App\Services\NetworkProductivity::VIEWS[$networkView] }}</th>@if ($networkView !== 'dealer')<th>Dealer</th>@endif
        @foreach ($metrics as $label)<th>{{ $label }} totali</th>@endforeach
        @foreach ($metrics as $label)<th>{{ $label }} del mese</th>@endforeach</tr></thead><tbody>
    @foreach ($networkRows as $r)
        <tr><td data-label="Nome"><strong>@if ($r['dealer_id'])<a class="ef-link" href="{{ route('production.dealer', $r['dealer_id']) }}">{{ $r['label'] }}</a>@else{{ $r['label'] }}@endif</strong></td>
            @if ($networkView !== 'dealer')<td data-label="Dealer">{{ $r['dealers'] }}</td>@endif
            @foreach ($metrics as $m => $label)<td data-label="{{ $label }} totali">{{ $num($r['total'][$m]) }}</td>@endforeach
            @foreach ($metrics as $m => $label)
                @php
                    $goal = $r['target'][$m] ?? null;
                    $pct = $goal ? round($r['month'][$m] / $goal * 100) : null;
                @endphp
                <td data-label="{{ $label }} del mese">{{ $num($r['month'][$m]) }}@if ($goal) <span class="ef-muted">su {{ $num($goal) }}</span> <strong class="{{ $pct >= 100 ? 'ef-good' : '' }}">{{ $pct }}%</strong>@endif</td>
            @endforeach</tr>
    @endforeach
    </tbody></table></div>
{{ $networkRows->links('vendor.pagination.ef') }}
@if ($networkView === 'dealer')
    <p class="ef-muted">I dealer non hanno un target: quanto manca al prossimo scaglione è in <a class="ef-link" href="{{ route('progress.index') }}">Avanzamento scaglioni</a>.</p>
@else
    <p class="ef-muted">Senza percentuale il target del mese non è assegnato: si imposta in <a class="ef-link" href="{{ route('manager.targets') }}">Target</a>.</p>
@endif
@endif
