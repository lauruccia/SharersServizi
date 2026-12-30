{{-- Spiegazione della pagina in una finestra: il titolo resta su una riga e i dati si vedono subito (30/12/2026). --}}
<button class="cr-help" type="button" data-page-help aria-haspopup="dialog">Come funziona</button>
<dialog class="ef-dialog cr-helpbox" aria-label="Come funziona">
    <div class="ef-dialog__head"><strong class="ef-dialog__title">Come funziona</strong><form method="dialog"><button class="ef-btn ef-btn--small ef-btn--ghost" type="submit">Chiudi</button></form></div>
    <div class="ef-dialog__body"><p>{{ $slot }}</p></div>
</dialog>
