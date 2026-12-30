<div class="ef-cols3">
    <div class="ef-field"><label>Ragione sociale</label><input class="ef-input" name="business_name" value="{{ $dealer?->business_name }}" required></div>
    <div class="ef-field"><label>Codice nel report (Id Dealer)</label><input class="ef-input" name="external_code" value="{{ $dealer?->external_code }}"></div>
    <div class="ef-field"><label>Agente Optima</label><select class="ef-input" name="agent_id"@if ($dealer) data-optima-agent="{{ $dealer->business_name }}"@endif><option value="">—</option>@foreach ($agents as $a)<option value="{{ $a->id }}" @selected($dealer?->agent_id === $a->id)>{{ $a->user->name }}</option>@endforeach</select></div>
    <div class="ef-field"><label>Agente Sharers e altri operatori</label>@include('manager.partials.products-agent-select', ['dealer' => $dealer, 'class' => ''])</div>
    <div class="ef-field"><label>Area</label><select class="ef-input" name="area_id"><option value="">—</option>@foreach ($areas as $a)<option value="{{ $a->id }}" @selected($dealer?->area_id === $a->id)>{{ $a->name }}</option>@endforeach</select></div>
    <div class="ef-field"><label>Ambassador</label><select class="ef-input" name="ambassador_id"><option value="">—</option>@foreach ($ambassadors as $a)<option value="{{ $a->id }}" @selected($dealer?->ambassador_id === $a->id)>{{ $a->name }}</option>@endforeach</select></div>
    <div class="ef-field"><label>Regione</label>@include('manager.partials.region-select', ['id' => null, 'value' => $dealer?->region])</div>
    <div class="ef-field"><label>Comune</label><input class="ef-input" name="municipality" value="{{ $dealer?->municipality }}"></div>
    <div class="ef-field"><label>Email</label><input class="ef-input" type="email" name="email" value="{{ $dealer?->email }}"></div>
    <div class="ef-field"><label>Telefono</label><input class="ef-input" name="phone" value="{{ $dealer?->phone }}"></div>
</div>
@include('partials.dealer-profile-fields', ['v' => fn (string $name) => $dealer?->{$name}, 'lines' => array_keys($dealer?->businessLines() ?? []), 'required' => false, 'uid' => $dealer?->id ?? 'new'])
