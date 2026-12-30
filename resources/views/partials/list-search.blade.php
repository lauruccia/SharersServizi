{{--
    Barra di ricerca per gli elenchi lunghi (30/12/2026).
    Variabili: $action, $q, $placeholder, $keep (parametri da mantenere), $selects (facoltativo:
    [['name' => .., 'label' => .., 'options' => [valore => etichetta], 'value' => .., 'all' => 'Tutti']]), $total (facoltativo).
--}}
@php
    $keep = array_filter($keep ?? [], fn ($v) => $v !== null && $v !== '');
    $selects = $selects ?? [];
    $active = ($q ?? '') !== '' || collect($selects)->contains(fn ($s) => ($s['value'] ?? null) !== null && ($s['value'] ?? '') !== '');
@endphp
<form class="ef-filter ef-filter--bare ef-listsearch" method="get" action="{{ $action }}" role="search">
    @foreach ($keep as $k => $v)<input type="hidden" name="{{ $k }}" value="{{ $v }}">@endforeach
    <div class="ef-filter__field ef-listsearch__q">
        <label for="ls-q">Cerca</label>
        <input class="ef-input" id="ls-q" type="search" name="q" value="{{ $q ?? '' }}" maxlength="100" placeholder="{{ $placeholder ?? 'Cerca' }}">
    </div>
    @foreach ($selects as $i => $s)
        <div class="ef-filter__field">
            <label for="ls-{{ $s['name'] }}">{{ $s['label'] }}</label>
            <select class="ef-input" id="ls-{{ $s['name'] }}" name="{{ $s['name'] }}" onchange="this.form.submit()">
                <option value="">{{ $s['all'] ?? 'Tutti' }}</option>
                @foreach ($s['options'] as $value => $label)<option value="{{ $value }}" @selected((string) ($s['value'] ?? '') === (string) $value)>{{ $label }}</option>@endforeach
            </select>
        </div>
    @endforeach
    <div class="ef-actions">
        <button class="ef-btn ef-btn--small" type="submit">Cerca</button>
        @if ($active)<a class="ef-link" href="{{ $action }}{{ $keep ? '?'.http_build_query($keep) : '' }}">Azzera</a>@endif
        @isset($total)<span class="ef-muted">{{ $total === 1 ? '1 risultato' : $total.' risultati' }}</span>@endisset
    </div>
</form>
