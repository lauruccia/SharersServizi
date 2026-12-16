{{-- Maggiorazione a pezzo su un campo del contratto. --}}
<tr>
    <td><select class="ef-input" name="items[{{ $i }}][extras][{{ $x }}][field]" aria-label="Campo">
        <option value="">—</option>
        @foreach (\App\Models\PayPlanItem::EXTRA_FIELDS as $k => $l)<option value="{{ $k }}" @selected(($extra['field'] ?? null) === $k)>{{ $l }}</option>@endforeach
    </select></td>
    <td><input class="ef-input" name="items[{{ $i }}][extras][{{ $x }}][value]" value="{{ $extra['value'] ?? '' }}" placeholder="Es. SDD, Email" aria-label="Valore"></td>
    <td><input class="ef-input ef-input--num" type="number" step="0.01" name="items[{{ $i }}][extras][{{ $x }}][amount]" value="{{ $extra['amount'] ?? '' }}" aria-label="Euro in più a pezzo"></td>
    <td><button class="ef-btn ef-btn--small ef-btn--ghost" type="button" data-pp-remove="tr" aria-label="Togli maggiorazione">✕</button></td>
</tr>
