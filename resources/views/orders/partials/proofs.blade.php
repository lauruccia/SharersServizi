{{-- Contabili del bonifico già caricate. $proofs --}}
@if ($proofs->isNotEmpty())
    <ul class="ef-lines">
        @foreach ($proofs as $proof)
            <li>
                <span class="ef-lines__what"><a class="ef-link" href="{{ route('orders.proofs.show', $proof) }}" target="_blank" rel="noopener">{{ $proof->original_name }}</a>
                    <small>caricata il {{ $proof->created_at->format('d/m/Y H:i') }}@if ($proof->uploader) da {{ $proof->uploader->name }}@endif</small></span>
                @if ($proof->deletableBy(auth()->user()))
                    <form method="post" action="{{ route('orders.proofs.destroy', $proof) }}" data-confirm="Eliminare questo file?">@csrf<button class="ef-btn ef-btn--ghost ef-btn--small" type="submit">Elimina</button></form>
                @endif
            </li>
        @endforeach
    </ul>
@endif
