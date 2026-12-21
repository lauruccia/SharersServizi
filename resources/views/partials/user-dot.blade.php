{{-- Stato dell'accesso in poco spazio (tabella Dealer della pagina Rete, richiesta di Laura del 21/12/2026):
     spunta verde = può entrare, croce rossa = senza accesso o sospeso. Il dettaglio compare al passaggio del mouse. --}}
@php
    if (! $user) {
        [$ok, $text] = [false, 'Senza accesso'];
    } elseif (! $user->active) {
        [$ok, $text] = [false, 'Accesso sospeso · '.$user->username];
    } elseif ($user->must_change_password) {
        [$ok, $text] = [true, 'Attivo, primo accesso da fare · '.$user->username];
    } else {
        [$ok, $text] = [true, 'Attivo · '.$user->username];
    }
@endphp
<span class="cr-dot {{ $ok ? 'cr-dot--ok' : 'cr-dot--no' }}" title="{{ $text }}" role="img" aria-label="{{ $text }}">{{ $ok ? '✓' : '✕' }}</span>
