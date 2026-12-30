@extends('layouts.area')
@section('title', 'Ordine '.$ref)

@php
    $euro = fn ($v) => number_format((float) $v, 2, ',', '.').' €';
    $u = auth()->user();
    $back = $u->isBackOffice();
    $live = $orders->reject->isCancelled();
    $allCancelled = $live->isEmpty();
    $paid = ! $allCancelled && $live->every->isPaid();
    // Avanzamento: il passo più indietro tra le parti del carrello (consegnato solo quando lo sono tutte).
    $rank = ['ricevuto' => 0, 'spedito' => 1, 'consegnato' => 2];
    $shipStep = $allCancelled ? -1 : $live->min(fn ($o) => $rank[$o->status ?? 'ricevuto'] ?? 0);
    $steps = [['Ricevuto', true], ['Pagato', $paid], ['Spedito', $shipStep >= 1], ['Consegnato', $shipStep >= 2]];
@endphp

@section('content')
<div class="ef-shop">
    <p><a class="ef-link" href="{{ $back ? route('manager.orders') : route('orders.index') }}">← Tutti gli ordini</a></p>

    @if (session('placed'))
        <div class="ef-card ef-done" role="status">
            <span class="ef-done__icon" aria-hidden="true">✓</span>
            <div><h2>Ordine inviato, grazie!</h2>
                <p>Numero <strong>{{ $ref }}</strong>. Una copia è partita a {{ $first->customer_email }}.@if ($unpaid && $first->payment_method === 'bonifico') Ora manca solo il bonifico: trovi i dati qui sotto.@endif</p></div>
        </div>
    @endif

    <div class="ef-co-sumhead">
        <h1>Ordine {{ $ref }}</h1>
        <a class="ef-btn ef-btn--ghost" href="{{ route('orders.print', $ref) }}" target="_blank" rel="noopener">Stampa l'ordine</a>
    </div>
    <p class="ef-muted">
        Del {{ $first->order_date->format('d/m/Y') }} · {{ $first->business_name }}
        @if ($first->user && $first->user->id !== $first->dealer?->user_id) · inserito da {{ $first->user->name }}@endif
        @if ($orders->count() > 1) · {{ $orders->count() }} parti @endif
    </p>

    @if ($otherParts > 0)
        <div class="ef-alert">Vedi solo i prodotti che segui tu: {{ $otherParts === 1 ? 'un\'altra parte' : 'altre '.$otherParts.' parti' }} di questo ordine {{ $otherParts === 1 ? 'è seguita' : 'sono seguite' }} da un altro agente. L'importo qui sotto è solo delle tue parti.</div>
    @endif
    @if ($allCancelled)
        <div class="ef-alert ef-alert--error">Ordine annullato{{ $first->cancel_reason ? ': '.$first->cancel_reason : '' }}.</div>
    @else
        <ol class="ef-co-steps ef-co-steps--track" aria-label="Stato dell'ordine">
            @foreach ($steps as [$label, $done])<li class="{{ $done ? 'is-done' : '' }}">{{ $label }}</li>@endforeach
        </ol>
    @endif

    <div class="ef-checkout">
        <div class="ef-checkout__main">
            @if ($unpaid)
                <section class="ef-card ef-co-box ef-paybox">
                    <h2>Da pagare: {{ $euro($total) }}@if ($unknownShipping) <span class="ef-muted ef-small">+ trasporto da comunicare</span>@endif</h2>
                    @if (request('pagamento') === 'annullato')<p class="ef-alert ef-alert--warn">Il pagamento con carta non è stato completato.</p>@endif
                    @if ($first->payment_method === 'bonifico' || ! $canPayByCard)
                        @if (config('effepi.bank.iban'))
                            <dl class="ef-paybox__data">
                                <div><dt>Intestatario</dt><dd>{{ config('effepi.bank.holder') }}</dd></div>
                                <div><dt>IBAN</dt><dd><code>{{ config('effepi.bank.iban') }}</code> <button class="ef-btn ef-btn--ghost ef-btn--small" type="button" data-copy="{{ preg_replace('/\s+/', '', config('effepi.bank.iban')) }}" hidden>Copia</button></dd></div>
                                <div><dt>Causale</dt><dd><code>{{ $ref }}</code> <button class="ef-btn ef-btn--ghost ef-btn--small" type="button" data-copy="{{ $ref }}" hidden>Copia</button></dd></div>
                                <div><dt>Importo</dt><dd>{{ $euro($total) }}</dd></div>
                            </dl>
                        @else
                            <p>Le coordinate per il bonifico te le manda il back office. Causale: <strong>{{ $ref }}</strong>.</p>
                        @endif
                        <p class="ef-muted ef-small">La merce viene evasa alla ricezione del pagamento.</p>
                    @endif
                    @if ($canPayByCard && ! $unknownShipping && $canReorder)
                        <form method="post" action="{{ route('orders.pay', $ref) }}" data-once>@csrf
                            <button class="ef-btn" type="submit">{{ $first->payment_method === 'carta' ? 'Paga con carta' : 'Preferisci la carta? Paga ora' }}{{ abs($cardTotal - $transferTotal) >= 0.01 ? ' '.$euro($cardTotal) : '' }}</button>
                        </form>
                        @if ($first->payment_method === 'carta')
                            <form method="post" action="{{ route('orders.transfer', $ref) }}" style="margin-top:8px" data-once>@csrf
                                <button class="ef-btn ef-btn--ghost ef-btn--small" type="submit">Preferisci il bonifico? Paghi {{ $euro($transferTotal) }}</button>
                            </form>
                        @endif
                    @endif
                </section>
                @if ($first->payment_method === 'bonifico' || ! $canPayByCard)
                    <section class="ef-card ef-co-box" id="contabile">
                        <h2>{{ $back ? 'Contabile del bonifico' : 'Hai fatto il bonifico?' }}</h2>
                        <p class="ef-muted">{{ $back ? 'Il file caricato dal dealer o dal suo agente. Dopo il controllo clicca «Segna pagato».' : 'Carica qui la contabile, in PDF o come foto: il back office la vede subito e prepara la spedizione appena riceve il pagamento.' }}</p>
                        @include('orders.partials.proofs')
                        @error('proof')<p class="ef-error">{{ $message }}</p>@enderror
                        @if ($proofs->count() < \App\Models\OrderPaymentProof::MAX_FILES)
                            <form method="post" action="{{ route('orders.proofs.store', $ref) }}" enctype="multipart/form-data" data-once>@csrf
                                <div class="ef-field"><label for="proof">File della contabile (al massimo {{ intdiv((int) config('effepi.upload_max_kb'), 1024) }} MB)</label>
                                    <input class="ef-input" id="proof" type="file" name="proof" accept=".pdf,.jpg,.jpeg,.png,.webp,application/pdf,image/jpeg,image/png,image/webp" required></div>
                                <button class="ef-btn" type="submit">Carica la contabile</button>
                            </form>
                        @endif
                    </section>
                @endif
            @elseif ($paid)
                <div class="ef-alert" role="status">Pagato il {{ $live->max('paid_at')?->format('d/m/Y') }}.</div>
                @if ($proofs->isNotEmpty())<section class="ef-card ef-co-box"><h2>Contabile del bonifico</h2>@include('orders.partials.proofs')</section>@endif
            @endif

            @foreach ($orders as $order)
                <section class="ef-card ef-co-box" id="ord-{{ $order->id }}">
                    <div class="ef-co-sumhead">
                        <h2>{{ $order->typeLabel() }} <span class="ef-muted ef-small">{{ $order->number }}</span></h2>
                        <span class="ef-badge {{ $order->isCancelled() ? 'ef-badge--warn' : ($order->status === 'ricevuto' ? '' : 'ef-badge--ok') }}">{{ $order->statusLabel() }}</span>
                    </div>
                    @if ($order->status === 'spedito' || $order->status === 'consegnato')
                        <p class="ef-small">Spedito il {{ $order->shipped_at?->format('d/m/Y') }}@if ($order->carrier) con {{ $order->carrier }} @endif @if ($order->tracking_number) · tracking <code>{{ $order->tracking_number }}</code> @endif
                            @if ($order->delivered_at) · consegnato il {{ $order->delivered_at->format('d/m/Y') }}@endif</p>
                    @endif
                    @if ($order->isCancelled() && $order->cancel_reason)<p class="ef-small">Annullato: {{ $order->cancel_reason }}</p>@endif
                    @if ($order->goods_type && $order->type === 'generico')<p class="ef-muted ef-small">Tipo di merce: {{ $order->goods_type }}</p>@endif
                    @include('orders.partials.lines', ['items' => $order->items, 'shipping' => $order->shipping_cost, 'total' => $order->total])
                    @if ($order->vat_note)<p class="ef-muted ef-small">{{ $order->vat_note }}</p>@endif

                    @if ($back)
                        <details class="ef-manage">
                            <summary>Gestisci questa parte</summary>
                            <form class="ef-manage__form" method="post" action="{{ route('manager.orders.status', $order) }}">@csrf
                                <div class="ef-co-grid">
                                    <div class="ef-field"><label for="st-{{ $order->id }}">Stato</label>
                                        <select class="ef-input" id="st-{{ $order->id }}" name="status">
                                            @foreach (config('effepi.order_statuses') as $key => $label)<option value="{{ $key }}" @selected(($order->status ?? 'ricevuto') === $key)>{{ $label }}</option>@endforeach
                                        </select></div>
                                    <div class="ef-field"><label for="ca-{{ $order->id }}">Corriere</label><input class="ef-input" id="ca-{{ $order->id }}" name="carrier" maxlength="60" value="{{ $order->carrier }}"></div>
                                    <div class="ef-field"><label for="tr-{{ $order->id }}">Tracking</label><input class="ef-input" id="tr-{{ $order->id }}" name="tracking_number" maxlength="100" value="{{ $order->tracking_number }}"></div>
                                </div>
                                <div class="ef-field"><label for="cr-{{ $order->id }}">Motivo (solo se annulli)</label><input class="ef-input" id="cr-{{ $order->id }}" name="cancel_reason" maxlength="255" value="{{ $order->cancel_reason }}"></div>
                                <button class="ef-btn ef-btn--small" type="submit">Salva lo stato</button>
                            </form>
                            <p class="ef-muted ef-small">
                                Inserito da {{ $order->user?->name ?? '—' }} · email {{ $order->emailed_at ? 'inviata il '.$order->emailed_at->format('d/m H:i') : 'non inviata' }}
                                · fatturazione: {{ $order->isInvoiceExported() ? 'esportato il '.$order->invoice_exported_at->format('d/m') : 'da esportare' }}
                                @if ($order->statusChanger) · stato cambiato da {{ $order->statusChanger->name }}@endif
                            </p>
                        </details>
                    @endif
                </section>
            @endforeach
        </div>

        <aside class="ef-checkout__side">
            <section class="ef-card ef-co-box">
                <h2>Consegna</h2>
                <p>@if ($first->delivery_contact){{ $first->delivery_contact }}<br>@endif{{ $first->fullAddress() }}@if ($first->delivery_phone)<br>Tel. {{ $first->delivery_phone }}@endif</p>
                <p class="ef-muted ef-small">Pagamento: {{ $first->paymentLabel() }} · agente {{ $orders->pluck('agent_name')->filter()->unique()->implode(', ') ?: '—' }}</p>
                @if ($first->notes)<p class="ef-small"><span class="ef-label">Note</span><br>{{ $first->notes }}</p>@endif
            </section>
            @if ($back)
                <section class="ef-card ef-co-box">
                    <h2>Back office</h2>
                    @if ($unpaid)
                        <form method="post" action="{{ route('manager.orders.paid', $first) }}" data-confirm="Segnare pagato l'ordine {{ $ref }} di {{ $euro($total) }}?">@csrf
                            <button class="ef-btn ef-btn--block" type="submit">Segna pagato</button></form>
                    @endif
                    @if ($orders->contains(fn ($o) => ! $o->emailed_at))
                        <form method="post" action="{{ route('manager.orders.email', $first) }}">@csrf
                            <button class="ef-btn ef-btn--ghost ef-btn--block" type="submit">Reinvia l'email dell'ordine</button></form>
                    @endif
                </section>
            @endif
            @if ($canReorder)
                <form method="post" action="{{ route('orders.reorder', $ref) }}">@csrf
                    <button class="ef-btn ef-btn--ghost ef-btn--block" type="submit">Riordina gli stessi prodotti</button>
                </form>
            @endif
        </aside>
    </div>
</div>
@endsection
