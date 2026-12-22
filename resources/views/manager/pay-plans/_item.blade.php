{{-- Una voce del piano. $i = indice, $item = valori (array), $agent = piano agenti o capoarea. --}}
@php
    $services = (array) ($item['services'] ?? []);
    $tiers = array_values((array) ($item['tiers'] ?? [])) ?: [[]];
    $extras = array_values((array) ($item['extras'] ?? []));
@endphp
<fieldset class="ef-card ef-block pp-item" data-pp-index="{{ $i }}">
    <div class="ef-dash__head">
        <h3 style="margin:0">Voce</h3>
        <button class="ef-btn ef-btn--small ef-btn--ghost" type="button" data-pp-remove=".pp-item">Togli questa voce</button>
    </div>
    <div class="ef-cols3">
        <div class="ef-field"><label>Nome della voce</label><input class="ef-input" name="items[{{ $i }}][label]" value="{{ $item['label'] ?? '' }}" required maxlength="120" placeholder="{{ $agent ? 'Es. Provvigione SIM' : 'Es. SIM 4,95, Energy consumer, Bonus MNP' }}"></div>
        @if ($agent)
            <div class="ef-field"><label>Cosa si conta</label><select class="ef-input" name="items[{{ $i }}][category]">
                @foreach (\App\Models\PayPlanItem::AGENT_METRICS as $k => $l)<option value="{{ $k }}" @selected(($item['category'] ?? 'sim') === $k)>{{ $l }} dei suoi dealer</option>@endforeach
            </select></div>
            <div class="ef-field"><label>Lo scaglione si sceglie su</label><select class="ef-input" name="items[{{ $i }}][tier_basis]">
                <option value="target" @selected(($item['tier_basis'] ?? 'target') === 'target')>% del target del mese (es. da 80, da 100, da 135)</option>
                <option value="qty" @selected(($item['tier_basis'] ?? 'target') === 'qty')>Numero di pezzi nel mese</option>
            </select><div class="ef-muted">Sul target: senza target assegnato si paga il primo scaglione.</div></div>
        @else
            <div class="ef-field"><label>Nei conteggi va nella colonna</label><select class="ef-input" name="items[{{ $i }}][category]">
                @foreach (\App\Models\PayPlanItem::CATEGORIES as $k => $l)<option value="{{ $k }}" @selected(($item['category'] ?? 'sim') === $k)>{{ $l }}</option>@endforeach
            </select></div>
            <div class="ef-field"><label>Si paga</label><select class="ef-input" name="items[{{ $i }}][unit]">
                <option value="contract" @selected(($item['unit'] ?? 'contract') === 'contract')>A contratto (una riga = un pezzo)</option>
                <option value="sim" @selected(($item['unit'] ?? 'contract') === 'sim')>A SIM / a quantità (conta le SIM o la quantità della riga)</option>
            </select></div>
        @endif
    </div>

    @unless ($agent)
    <div class="ef-field"><label>Servizi che rientrano</label>
        <div style="display:flex;flex-wrap:wrap;gap:6px 18px">
            @foreach (\App\Models\PayPlanItem::SERVICES as $k => $l)
                <label><input type="checkbox" name="items[{{ $i }}][services][]" value="{{ $k }}" @checked(in_array($k, $services, true))> {{ $l }}</label>
            @endforeach
        </div>
        <div class="ef-muted">Nessuna spunta = tutti i servizi.</div>
    </div>
    <div class="ef-cols3">
        <div class="ef-field"><label>Clienti</label><select class="ef-input" name="items[{{ $i }}][customer]">
            <option value="all" @selected(($item['customer'] ?? 'all') === 'all')>Tutti</option>
            <option value="consumer" @selected(($item['customer'] ?? 'all') === 'consumer')>Solo consumer</option>
            <option value="business" @selected(($item['customer'] ?? 'all') === 'business')>Solo business</option>
        </select></div>
        <div class="ef-field"><label>Portabilità (MNP)</label><select class="ef-input" name="items[{{ $i }}][portability]">
            <option value="any" @selected(($item['portability'] ?? 'any') === 'any')>Tutte (l'aggiunta MNP si somma a quelle in portabilità)</option>
            <option value="only" @selected(($item['portability'] ?? 'any') === 'only')>Solo quelle in portabilità</option>
            <option value="none" @selected(($item['portability'] ?? 'any') === 'none')>Solo senza portabilità</option>
        </select></div>
        <div class="ef-field"><label>Codici offerta</label><select class="ef-input" name="items[{{ $i }}][offer_mode]">
            <option value="all" @selected(($item['offer_mode'] ?? 'all') === 'all')>Tutti i codici</option>
            <option value="only" @selected(($item['offer_mode'] ?? 'all') === 'only')>Solo i codici qui sotto</option>
            <option value="except" @selected(($item['offer_mode'] ?? 'all') === 'except')>Tutti tranne i codici qui sotto</option>
        </select>
        <textarea class="ef-input" name="items[{{ $i }}][offer_codes]" rows="1" placeholder="Es. SMOB_5G_DE_0926" aria-label="Codici offerta">{{ is_array($item['offer_codes'] ?? null) ? implode(', ', $item['offer_codes']) : ($item['offer_codes'] ?? '') }}</textarea></div>
    </div>
    <div class="ef-cols3">
        <div class="ef-field"><label>Gruppo di conteggio dello scaglione</label><input class="ef-input" name="items[{{ $i }}][tier_group]" value="{{ $item['tier_group'] ?? '' }}" maxlength="40" placeholder="Vuoto = la voce conta da sola">
            <div class="ef-muted">Voci con lo stesso gruppo contano insieme (es. "sim" su SIM 4,95 e 6,95 = scaglione sul totale SIM).</div></div>
        <div class="ef-field"><label>Tipo di scaglione</label><select class="ef-input" name="items[{{ $i }}][tier_mode]">
            <option value="retroactive" @selected(($item['tier_mode'] ?? 'retroactive') === 'retroactive')>Retroattivo: raggiunto lo scaglione, vale per tutti i pezzi del mese</option>
            <option value="progressive" @selected(($item['tier_mode'] ?? 'retroactive') === 'progressive')>Progressivo: ogni pezzo prende l'importo dello scaglione in cui cade</option>
        </select></div>
    </div>
    @endunless

    <h4>Scaglioni</h4>
    <div class="ef-table-wrap"><table class="ef-table ef-table--compact">
        <thead><tr>
            <th>Da {{ $agent ? '(% o pezzi)' : '(pezzi nel mese)' }}</th><th>A (vuoto = senza limite)</th><th>€ a pezzo</th>
            @unless ($agent)<th>+ € MNP a pezzo</th><th>Premio una tantum €</th>@endunless<th></th>
        </tr></thead>
        <tbody data-pp-tiers>
        @foreach ($tiers as $t => $tier)
            @include('manager.pay-plans._tier', ['i' => $i, 't' => $t, 'tier' => $tier, 'agent' => $agent])
        @endforeach
        </tbody>
    </table></div>
    <button class="ef-btn ef-btn--small ef-btn--ghost" type="button" data-pp-add="tier">+ Scaglione</button>

    @unless ($agent)
    <h4>Maggiorazioni a pezzo (bonus)</h4>
    <p class="ef-muted">Es. Metodo di pagamento = SDD: +15 €; Invio fattura = Email: +5 €. Si sommano per ogni pezzo che ha quel valore.</p>
    <div class="ef-table-wrap"><table class="ef-table ef-table--compact">
        <thead><tr><th>Campo</th><th>Valore</th><th>€ in più a pezzo</th><th></th></tr></thead>
        <tbody data-pp-extras>
        @foreach ($extras as $x => $extra)
            @include('manager.pay-plans._extra', ['i' => $i, 'x' => $x, 'extra' => $extra])
        @endforeach
        </tbody>
    </table></div>
    <button class="ef-btn ef-btn--small ef-btn--ghost" type="button" data-pp-add="extra">+ Maggiorazione</button>
    @endunless
</fieldset>
