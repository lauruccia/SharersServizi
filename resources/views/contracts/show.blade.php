@extends('layouts.area')
@section('title', 'Pratica #'.$contract->id)
@section('nav')@if ($back)@include('partials.manager-nav')@else@include('partials.role-nav')@endif
@endsection

@php
    $C = \App\Models\ContractRequest::class;
@endphp

@section('content')
<p><a class="ef-link" href="{{ $back ? route('manager.contracts') : route('contracts.index') }}">← Tutte le pratiche</a></p>
<h1>{{ $contract->customer_name }}</h1>
<p class="ef-muted">Pratica #{{ $contract->id }} · {{ $contract->dealer->business_name }} · inviata il {{ $contract->created_at->format('d/m/Y') }} alle {{ $contract->created_at->format('H:i') }}
    · <span class="ef-badge {{ $contract->statusClass() }}">{{ $contract->statusLabel() }}</span></p>

@if ($contract->staff_note)
    <div class="ef-alert ef-alert--warn"><strong>Messaggio del back office:</strong> {{ $contract->staff_note }}</div>
@endif

<div class="ef-cols2 ef-block">
    <section class="ef-card">
        <h2 class="ef-h2-small">Dati della pratica</h2>
        @foreach ([
            'Contratto' => $contract->is_business ? 'Business' : 'Consumer',
            'Codice SDI' => $contract->sdi_code,
            'Telefono' => $contract->phone,
            'Email' => $contract->email,
            'Servizi' => $contract->servicesLabel(),
            'Pagamento' => $C::PAYMENTS[$contract->payment] ?? $contract->payment,
            'IBAN' => $contract->iban ? trim(chunk_split($contract->iban, 4, ' ')) : null,
            'Documento' => $C::IDENTITY[$contract->identity_document] ?? $contract->identity_document,
            'Chiamata QCC' => $contract->call_at->translatedFormat('l j F Y').' alle '.$contract->call_at->format('H:i'),
            'Autorizzazione Optimaster' => $contract->authorized_at ? 'data dal dealer il '.$contract->authorized_at->format('d/m/Y H:i') : null,
            'Note' => $contract->notes,
        ] as $label => $value)
            @if ($value)<div class="ef-order-line ef-order-line--split"><span>{{ $label }}</span><strong>{{ $value }}</strong></div>@endif
        @endforeach
    </section>
    <section class="ef-card">
        <h2 class="ef-h2-small">Documenti</h2>
        @if ($contract->documents_deleted_at)
            <p class="ef-muted">Documenti e IBAN cancellati il {{ $contract->documents_deleted_at->format('d/m/Y') }}.</p>
        @endif
        @foreach ($contract->files->groupBy('type') as $files)
            <p><strong>{{ $files->first()->label() }}</strong><br>
            @foreach ($files as $file)<a class="ef-link" href="{{ route('contracts.file', $file) }}" target="_blank" rel="noopener">{{ $file->original_name }}</a>@if (! $loop->last)<br>@endif
            @endforeach</p>
        @endforeach
        @if (! $back && $contract->isOpen())
            <form method="post" action="{{ route('contracts.files', $contract) }}" enctype="multipart/form-data" data-once>@csrf
                <div class="ef-field"><label for="type">Aggiungi un documento</label><select class="ef-input" id="type" name="type">
                    @foreach ($C::DOCUMENTS as $type => [$label])<option value="{{ $type }}">{{ $label }}</option>@endforeach</select></div>
                <div class="ef-field"><input class="ef-input" type="file" name="files[]" accept=".pdf,.jpg,.jpeg,.png" multiple required aria-label="File da aggiungere"></div>
                <button class="ef-btn ef-btn--small" type="submit">Aggiungi</button>
            </form>
        @endif
    </section>
</div>

@if ($back)
    <section class="ef-card ef-block">
        <h2 class="ef-h2-small">Lavora la pratica</h2>
        <form method="post" action="{{ route('manager.contracts.update', $contract) }}">@csrf
            <div class="ef-field"><label for="status">Stato</label><select class="ef-input" id="status" name="status">
                @foreach ($C::STATUSES as $k => $label)<option value="{{ $k }}" @selected(old('status', $contract->status) === $k)>{{ $label }}</option>@endforeach</select></div>
            <div class="ef-field"><label for="staff_note">Messaggio per il dealer (obbligatorio se mancano documenti)</label><textarea class="ef-input" id="staff_note" name="staff_note" maxlength="1000">{{ old('staff_note', $contract->staff_note) }}</textarea></div>
            <button class="ef-btn" type="submit">Salva e avvisa il dealer</button>
            @if ($contract->handler)<span class="ef-muted">Ultima modifica di {{ $contract->handler->name }}.</span>@endif
        </form>
        @if (! in_array($contract->status, $C::OPEN, true) && ! $contract->documents_deleted_at)
            <form method="post" action="{{ route('manager.contracts.purge', $contract) }}" style="margin-top:16px" data-confirm="Cancellare per sempre i documenti e l'IBAN di questo cliente? La pratica resta come storico.">@csrf
                <button class="ef-btn ef-btn--small ef-btn--danger" type="submit">Cancella documenti e IBAN</button>
                <p class="ef-muted">Pratica chiusa: se i documenti sono già su Optimaster conviene cancellarli da qui.</p>
            </form>
        @endif
    </section>
@endif
@endsection
