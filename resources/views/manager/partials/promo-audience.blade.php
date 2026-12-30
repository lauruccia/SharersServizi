{{--
    Chi vede la promo. Variabili: $audience (array salvato o null), $choices (Audience::choices), $lines (BusinessLine::options).
    Dopo un errore si riparte da quello che era stato scelto (old).
--}}
@php
    $A = \App\Support\PromoAudience::class;
    $in = old('audience');
    if ($in === null) {
        $in = ['roles' => ($audience['roles'] ?? []) ?: array_keys($A::ROLES), 'scope' => $A::limitsDealers($audience) ? 'some' : 'all',
            'store' => $audience['store'] ?? '', 'lines' => $audience['lines'] ?? [], 'assign' => []];
        foreach ($audience['rules'] ?? [] as $r) {
            $in['assign'][$r['scope']][] = (string) ($r['id'] ?? $r['value'] ?? '');
        }
    }
    $scope = $in['scope'] ?? 'all';
    $groups = ['region' => 'Regioni', 'area' => 'Aree', 'area_head' => 'Capoarea e la loro rete', 'agent' => 'Agenti e i loro dealer', 'dealer' => 'Singoli dealer'];
@endphp
<fieldset class="ef-aud" data-audience data-url="{{ route('manager.promos.reach') }}">
    <legend>Chi la vede</legend>
    <div class="ef-aud__chips">
        @foreach ($A::ROLES as $role => $label)
            <label class="ef-aud__chip"><input type="checkbox" name="audience[roles][]" value="{{ $role }}" @checked(in_array($role, (array) ($in['roles'] ?? []), true))> {{ $label }}</label>
        @endforeach
    </div>
    @error('audience.roles')<p class="ef-aud__error">{{ $message }}</p>@enderror

    <div class="ef-aud__title">Per quali dealer</div>
    <div class="ef-aud__chips">
        <label class="ef-aud__chip"><input type="radio" name="audience[scope]" value="all" data-aud-scope @checked($scope !== 'some')> Tutti</label>
        <label class="ef-aud__chip"><input type="radio" name="audience[scope]" value="some" data-aud-scope @checked($scope === 'some')> Solo alcuni</label>
    </div>
    @error('audience.scope')<p class="ef-aud__error">{{ $message }}</p>@enderror

    <div data-aud-some @if ($scope !== 'some') hidden @endif>
        <div class="ef-field"><label for="aud-store">Store Sharers</label>
            <select class="ef-input" id="aud-store" name="audience[store]"><option value="">Non importa</option>@foreach ($A::STORE as $k => $label)<option value="{{ $k }}" @selected(($in['store'] ?? '') === $k)>{{ $label }}</option>@endforeach</select></div>
        <div class="ef-aud__title">Linee di business <span class="ef-muted">(basta averne una)</span></div>
        <div class="ef-aud__chips">
            @foreach ($lines as $k => $label)
                <label class="ef-aud__chip"><input type="checkbox" name="audience[lines][]" value="{{ $k }}" @checked(in_array((string) $k, (array) ($in['lines'] ?? []), true))> {{ $label }}</label>
            @endforeach
        </div>
        <div class="ef-aud__title">Zona e persone <span class="ef-muted">(basta rientrare in una scelta)</span></div>
        @foreach ($groups as $key => $label)
            @php
                $picked = array_map('strval', (array) ($in['assign'][$key] ?? []));
                $options = $choices[$key] ?? [];
            @endphp
            @if ($options)
            <details class="ef-aud__group" data-aud-group @if ($picked) open @endif>
                <summary>{{ $label }} <span class="ef-mat-count" data-aud-count @unless ($picked) hidden @endunless>{{ count($picked) }}</span></summary>
                @if (count($options) > 8)<input class="ef-input" type="search" placeholder="Cerca tra {{ count($options) }}" aria-label="Cerca in {{ $label }}" data-aud-search>@endif
                <div class="ef-aud__list">
                    @foreach ($options as $value => $name)
                        <label><input type="checkbox" name="audience[assign][{{ $key }}][]" value="{{ $value }}" @checked(in_array((string) $value, $picked, true))> <span>{{ $name }}</span></label>
                    @endforeach
                </div>
            </details>
            @endif
        @endforeach
        <p class="ef-muted">Se usi più criteri insieme valgono tutti: per esempio «con store» e «Calabria» = i dealer calabresi con lo store. Agenti e capoarea la vedono se riguarda almeno un loro dealer.</p>
    </div>
    <div class="ef-aud__reach" role="status" data-aud-reach>La vedranno solo le persone scelte qui sopra.</div>
</fieldset>
