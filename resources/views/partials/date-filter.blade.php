{{-- Filtro periodo: mese, trimestre, anno o intervallo personalizzato. Variabili: $range, $action, $extra (parametri da mantenere). --}}
@php($extra = $extra ?? [])
@php($bare = $bare ?? false)
<form class="ef-filter @if (! $bare) ef-card @else ef-filter--bare @endif" method="get" action="{{ $action }}" data-date-filter>
    @foreach ($extra as $k => $v)<input type="hidden" name="{{ $k }}" value="{{ $v }}">@endforeach
    <div class="ef-filter__field">
        <label for="period">Periodo</label>
        <select class="ef-input" id="period" name="period">
            @foreach (\App\Services\DateRange::PERIODS as $key => $label)<option value="{{ $key }}" @selected($range->period === $key)>{{ $label }}</option>@endforeach
        </select>
    </div>
    <div class="ef-filter__field" data-for="month">
        <label for="month">Mese</label>
        <input class="ef-input" id="month" type="month" name="month" value="{{ $range->input['month'] ?? $range->from->format('Y-m') }}">
    </div>
    <div class="ef-filter__field" data-for="quarter">
        <label for="quarter">Trimestre</label>
        <select class="ef-input" id="quarter" name="quarter">
            @foreach ([1, 2, 3, 4] as $q)<option value="{{ $q }}" @selected(($range->input['quarter'] ?? $range->from->quarter) === $q)>{{ $q }}° trimestre</option>@endforeach
        </select>
    </div>
    <div class="ef-filter__field ef-filter__field--narrow" data-for="quarter year">
        <label for="year">Anno</label>
        <input class="ef-input" id="year" type="number" name="year" min="2000" max="2100" value="{{ $range->input['year'] ?? $range->from->year }}">
    </div>
    <div class="ef-filter__field" data-for="custom">
        <label for="from">Dal</label>
        <input class="ef-input" id="from" type="date" name="from" value="{{ $range->from->toDateString() }}">
    </div>
    <div class="ef-filter__field" data-for="custom">
        <label for="to">Al</label>
        <input class="ef-input" id="to" type="date" name="to" value="{{ $range->to->toDateString() }}">
    </div>
    <button class="ef-btn ef-btn--small" type="submit">Applica</button>
    <span class="ef-filter__note">Contratti per data di stipula · <strong>{{ $range->label() }}</strong></span>
</form>
<script>
(function () {
    var f = document.querySelector('[data-date-filter]'); if (!f) return;
    var sel = f.querySelector('#period');
    function sync() { f.querySelectorAll('[data-for]').forEach(function (el) { el.style.display = el.getAttribute('data-for').split(' ').indexOf(sel.value) >= 0 ? '' : 'none'; }); }
    sel.addEventListener('change', sync); sync();
})();
</script>
