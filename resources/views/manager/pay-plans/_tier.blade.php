{{-- Riga di uno scaglione. $i = indice voce, $t = indice scaglione, $tier = valori, $agent = piano agenti o capoarea. --}}
<tr>
    <td><input class="ef-input ef-input--num" type="number" step="0.01" min="0" name="items[{{ $i }}][tiers][{{ $t }}][min_qty]" value="{{ $tier['min_qty'] ?? '' }}" aria-label="Da"></td>
    <td><input class="ef-input ef-input--num" type="number" step="0.01" min="0" name="items[{{ $i }}][tiers][{{ $t }}][max_qty]" value="{{ $tier['max_qty'] ?? '' }}" aria-label="A (vuoto = senza limite)"></td>
    <td><input class="ef-input ef-input--num" type="number" step="0.01" min="0" name="items[{{ $i }}][tiers][{{ $t }}][amount]" value="{{ $tier['amount'] ?? '' }}" aria-label="Importo a pezzo"></td>
    @unless ($agent)
    <td><input class="ef-input ef-input--num" type="number" step="0.01" min="0" name="items[{{ $i }}][tiers][{{ $t }}][mnp_amount]" value="{{ $tier['mnp_amount'] ?? '' }}" aria-label="Aggiunta MNP a pezzo"></td>
    <td><input class="ef-input ef-input--num" type="number" step="0.01" min="0" name="items[{{ $i }}][tiers][{{ $t }}][bonus]" value="{{ $tier['bonus'] ?? '' }}" aria-label="Premio una tantum"></td>
    @endunless
    <td><button class="ef-btn ef-btn--small ef-btn--ghost" type="button" data-pp-remove="tr" aria-label="Togli scaglione">✕</button></td>
</tr>
