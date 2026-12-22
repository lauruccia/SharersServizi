{{-- Fasce di agenti o capoarea. $rows = [agent, res], $who = titolo della colonna del nome, $hideName = una persona sola (se stessa). --}}
<div class="ef-table-wrap ef-table-wrap--cards ef-block"><table class="ef-table ef-table--wrap ef-table--cards ef-progress-table">
    <thead><tr>@if (! $hideName)<th>{{ $who }}</th>@endif<th>Voce</th><th>Fatti</th><th>Target</th><th>Fascia attuale</th><th>Prossima fascia</th><th>Mancano</th><th>In più</th></tr></thead>
    <tbody>
    @foreach ($rows as $r)
        @forelse ($r['res']['progress'] as $p)
            <tr>
                @if (! $hideName)<td>@if ($loop->first)<strong>{{ $r['agent']->user->name }}</strong>@endif</td>@endif
                <td>{{ $p['label'] }}</td>
                <td><strong>{{ $p['done'] }}</strong></td>
                <td>{{ $p['basis'] === 'target' ? ($p['target'] ?? '—') : '—' }}@if ($p['percent'] !== null) <span class="ef-muted">({{ $num($p['percent']) }}%)</span>@endif</td>
                <td>@if ($p['current']) {{ $p['basis'] === 'target' ? 'da '.$num($p['current']['from']).'%' : 'da '.$num($p['current']['from']).' pz' }} · {{ $money($p['current']['amount']) }} @else — @endif</td>
                <td>@if ($p['next']) {{ $p['basis'] === 'target' ? 'da '.$num($p['next']['from']).'%' : 'da '.$num($p['next']['from']).' pz' }} · {{ $money($p['next']['amount']) }} @else <span class="ef-badge ef-badge--ok">massima</span> @endif</td>
                <td>@if ($p['next']) {{ $p['missing'] === null ? 'target non assegnato' : $p['missing'].' pz' }} @else — @endif</td>
                <td>{{ $p['extra'] ? '+'.$eur($p['extra']) : '—' }}</td>
            </tr>
        @empty
            <tr>@if (! $hideName)<td><strong>{{ $r['agent']->user->name }}</strong></td>@endif<td colspan="7" class="ef-muted">Nessun piano compensi per questo mese.</td></tr>
        @endforelse
    @endforeach
    </tbody>
</table></div>
