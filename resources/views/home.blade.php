@extends('layouts.public')
@section('title', 'Master Dealer Optima per il Centro Sud')

{{-- Home "Executive navy" (30/12/2026): impostazione del concept blu 03 scelto da Laura, colori approvati dal cliente.
     Stili in public/css/sito-pubblico.css. --}}
@php
    $regions = config('effepi.regions');
    $hidden = (array) config('effepi.hidden_services', []);
    $showSharers = ! in_array('sharers', $hidden, true);
    $showRapicom = ! in_array('rapicom', $hidden, true);
    $callDealer = route('appointments.index', ['profilo' => 'dealer']);
    $callAgent = route('appointments.index', ['profilo' => 'agente']);
@endphp

@section('content')
<section class="ef-hero-band en-hero">
    <div class="en-wrap en-hero__grid">
        <div>
            <div class="en-eyebrow en-eyebrow--line">La rete Effepi · Centro Sud Italia</div>
            <h1>Più servizi per il tuo negozio. <em>Più valore per il territorio.</em></h1>
            <p class="en-hero__lead">Affianchiamo negozi di prossimità e agenti con soluzioni per energia, telefonia e servizi digitali. Tu conosci il territorio: noi ti aiutiamo a far crescere la tua attività.</p>
            <div class="ef-actions">
                <a class="ef-btn" href="{{ $callDealer }}">Prenota una call come dealer</a>
                <a class="ef-btn ef-btn--ghost" href="{{ $callAgent }}">Prenota una call come agente</a>
            </div>
            <a class="en-phone" href="tel:+390773273136">@include('partials.home-icon', ['i' => 'call'])<span>Preferisci chiamare? <b>0773 273136</b></span></a>
        </div>
        <div class="en-hero__photo">
            <img src="{{ asset('img/home-dealer.webp') }}" alt="Un negoziante sorridente davanti al suo negozio di telefonia" width="1320" height="880" fetchpriority="high">
            <div class="en-award"><span class="en-award__ico">@include('partials.home-icon', ['i' => 'trophy'])</span><span><b>Miglior Master Agent d'Italia</b><small>Premio Optima · agosto 2026</small></span></div>
        </div>
    </div>
</section>

<section class="en-proof" aria-label="La rete Effepi in numeri">
    <div class="en-wrap en-proof__grid">
        <p><b>La nostra rete negli ultimi 12 mesi</b>Un progetto nato sul territorio e premiato a livello nazionale.</p>
        @foreach (['dealer' => 'dealer', 'sim' => 'SIM', 'luce_gas' => 'contratti luce e gas', 'fibra' => 'contratti fibra'] as $key => $label)
            <div class="en-proof__item"><strong data-count="{{ $numbers[$key] }}">{{ number_format($numbers[$key], 0, ',', '.') }}</strong><span>{{ $label }}</span></div>
        @endforeach
    </div>
</section>

<section class="en-section" id="progetto">
    <div class="en-wrap en-split">
        <div class="en-visual">
            <svg viewBox="0 0 460 330" fill="none" role="img" aria-label="Illustrazione di un negozio collegato alla rete Effepi">
                <circle cx="230" cy="163" r="145" fill="#173b48"/><circle cx="230" cy="163" r="118" stroke="#43d9f5" stroke-opacity=".45" stroke-dasharray="4 7"/>
                <path d="M96 143l24-70h220l24 70z" fill="#0e1821"/><path d="M113 143h234v139H113z" fill="#d9e7ed"/><path d="M96 143h268v20H96z" fill="#43d9f5"/>
                <path d="M141 184h99v98h-99z" fill="#8fb4c0"/><path d="M190 184v98" stroke="#d9e7ed" stroke-width="4"/><path d="M253 184h72v61h-72z" fill="#fff"/><path d="M262 193h54v43h-54z" fill="#8fb4c0"/><path d="M254 258h70v24h-70z" fill="#b7ccd4"/>
                <path d="M145 95h48v32h-48zM206 95h48v32h-48zM267 95h48v32h-48z" fill="#1b3a47"/>
                <path d="M230 73V46M96 200H72M364 176h28" stroke="#43d9f5" stroke-width="2" stroke-dasharray="4 5"/>
                <circle cx="230" cy="36" r="21" fill="#43d9f5"/><path d="M221 36h18M230 27v18" stroke="#09202a" stroke-width="2.5" stroke-linecap="round"/>
                <g fill="#1b2b35" stroke="#43d9f5" stroke-width="2"><circle cx="54" cy="200" r="19"/><circle cx="410" cy="176" r="19"/></g>
                <g fill="#43d9f5"><circle cx="54" cy="195" r="5"/><path d="M44 209a10 10 0 0 1 20 0z"/><circle cx="410" cy="171" r="5"/><path d="M400 185a10 10 0 0 1 20 0z"/></g>
            </svg>
            <p class="en-visual__note">La relazione resta tua.<br>Il supporto lo mettiamo noi.</p>
        </div>
        <div>
            <div class="en-eyebrow">Il progetto Effepi</div>
            <h2>Un alleato per chi ogni giorno tiene vivo il commercio di prossimità</h2>
            <p class="en-lead">Il negozio conosce le persone, le loro abitudini e il quartiere. Effepi parte da qui.</p>
            <ul class="en-benefits">
                <li><h3>La prossimità è un valore</h3><p>Un rapporto diretto con il cliente, costruito ogni giorno e difficile da sostituire.</p></li>
                <li><h3>Più servizi, nella stessa relazione</h3><p>Energia, fibra, telefonia e servizi digitali arricchiscono l'offerta del punto vendita.</p></li>
                <li><h3>Una rete che accompagna</h3><p>Agenti e team Effepi ti seguono dal primo incontro all'avvio operativo.</p></li>
            </ul>
            <a class="ef-btn ef-btn--ghost" href="#percorso">Scopri come funziona</a>
        </div>
    </div>
</section>

@include('partials.home-scenes')

<section class="en-section en-tone" id="per-i-negozi">
    <div class="en-wrap">
        <div class="en-head">
            <div class="en-eyebrow">Le opportunità per il punto vendita</div>
            <h2>I nostri brand, un solo obiettivo: più clienti in negozio</h2>
            <p class="en-lead">Optima ti dà i servizi da vendere.@if ($showSharers) Sharers ti dà il sito per farti trovare e restare in contatto con i tuoi clienti.@endif @if ($showRapicom)Rapicom aggiunge i servizi digitali di pagamento e ricarica che portano i clienti in negozio.@else Gli altri operatori mobile completano l'offerta di telefonia per i clienti del negozio.@endif</p>
        </div>
        <div class="en-services ef-stagger" data-reveal>
            <article class="en-service"><span class="en-service__ico">@include('partials.home-icon', ['i' => 'bolt'])</span><h3>Optima</h3><p>Offerta completa per famiglie, micro business e condomini.</p><ul><li>Luce e gas</li><li>Fibra</li><li>SIM</li></ul></article>
            @if ($showSharers)<article class="en-service"><span class="en-service__ico">@include('partials.home-icon', ['i' => 'globe'])</span><h3>Sharers</h3><p>Sito e-commerce chiavi in mano per presidiare il territorio online.</p><ul><li>Sito e dominio tuoi</li><li>Scegli tra 15.000 articoli</li><li>Ordini diretti a te</li><li>Clienti di zona in negozio</li></ul><a class="ef-link" href="{{ config('effepi.links.sharers') }}" target="_blank" rel="noopener">Vai su sharers.it</a></article>@endif
            @if ($showRapicom)<article class="en-service"><span class="en-service__ico">@include('partials.home-icon', ['i' => 'card'])</span><h3>Rapicom</h3><p>Servizi digitali per esercenti: nuovi motivi per entrare in negozio.</p><ul><li>Bollettini, MAV e RAV</li><li>Bollo auto</li><li>Ricariche telefoniche</li><li>Amazon e videogame</li></ul></article>@endif
            <article class="en-service"><span class="en-service__ico">@include('partials.home-icon', ['i' => 'phone'])</span><h3>Altri operatori mobile</h3><p>Altre proposte di telefonia mobile per i clienti del negozio.</p></article>
        </div>
    </div>
</section>

<section class="en-section en-territory" id="territorio">
    <div class="en-wrap en-split en-split--text">
        <div>
            <div class="en-eyebrow">La nostra presenza</div>
            <h2>Una rete del Centro Sud, vicina a chi vive il territorio</h2>
            <p class="en-lead">Dalla sede di Latina affianchiamo negozi e agenti in {{ count($regions) }} regioni.</p>
            <ul class="en-regions">@foreach ($regions as $region)<li>{{ $region }}</li>@endforeach</ul>
        </div>
        @include('partials.home-map', ['regions' => $regions])
    </div>
</section>

<section class="en-section">
    <div class="en-wrap">
        <div class="en-head">
            <div class="en-eyebrow">Lavora con noi</div>
            <h2>Due percorsi, la stessa rete</h2>
        </div>
        <div class="en-paths">
            <article class="en-path">
                <h3>Hai un negozio? Può offrire più di quanto immagini.</h3>
                <p>Scopri quali servizi sono adatti alla tua attività e valutiamo insieme il percorso.</p>
                <ul><li>Negozi di telefonia multibrand</li><li>Specialisti dell'energia</li><li>CAF e agenzie immobiliari</li></ul>
                <a class="ef-btn" href="{{ $callDealer }}">Prenota una call come dealer</a>
            </article>
            <article class="en-path en-path--agent" id="diventa-agente">
                <h3>Cerchiamo agenti nel Centro Sud</h3>
                <p>Conosci i negozi della tua zona? Costruisci con noi la rete sul tuo territorio.</p>
                <ul><li>Un portafoglio di dealer da seguire</li><li>Obiettivi e avanzamento nella tua area riservata</li><li>Materiali e assistenza per il lavoro quotidiano</li></ul>
                <a class="ef-btn ef-btn--ghost" href="{{ $callAgent }}">Prenota una call come agente</a>
            </article>
        </div>
    </div>
</section>

<section class="en-band">
    <div class="en-wrap en-band__in">
        <div><h2>Si comincia con una conversazione</h2><p>Raccontaci chi sei e dove lavori: verifichiamo insieme la disponibilità nella tua zona.</p></div>
        <a class="ef-btn" href="{{ route('appointments.index') }}">Prenota una call</a>
    </div>
</section>

<section class="en-section" id="percorso">
    <div class="en-wrap">
        <div class="en-head">
            <div class="en-eyebrow">Come si entra</div>
            <h2>Dal primo contatto al primo ordine</h2>
        </div>
        <ol class="en-journey ef-stagger" data-reveal>
            @foreach ([
                ['Prenoti la call', 'Lasci i tuoi dati da dealer o da agente e scegli giorno e ora.'],
                ['Videocall con noi', 'Ci conosciamo e verifichiamo la disponibilità nella tua zona.'],
                ['Approvazione e accesso', 'Se ci siamo, ricevi via email le credenziali per l\'area riservata.'],
                ['Inizi a lavorare', 'Ordini, Promo Dedicate, materiali e assistenza: tutto dal portale.'],
            ] as $i => [$t, $d])
                <li><span class="en-journey__n">{{ $i + 1 }}</span><h3>{{ $t }}</h3><p>{{ $d }}</p></li>
            @endforeach
        </ol>
        <p class="en-note"><b>Videocall di presentazione:</b> lunedì, mercoledì e venerdì, dalle 14 alle 19, circa 30 minuti su Google Meet.</p>
    </div>
</section>

<section class="en-section en-story" id="chi-siamo">
    <div class="en-wrap en-split en-split--text">
        <div>
            <div class="en-eyebrow">Chi siamo</div>
            <h2>Una scommessa nata attorno a un tavolo, diventata il miglior Master Agent d'Italia</h2>
            <div class="en-story__text">
                <p>Effepi Telefonia entra nel canale retail nel 2020 con la vendita di servizi, come agenzia Fastweb per il Lazio.</p>
                <p>La svolta arriva nel dicembre 2022. Seduti al tavolo di un albergo, il direttore vendite Fabrizio Ghigo e l'area manager Elisa Bibi ci prospettano una nuova avventura con Optima Italia S.p.A.: creare una rete distributiva che permetta ai negozi di prossimità di affacciarsi alla vendita di servizi energetici integrati ai servizi telco.</p>
                <p>Partiamo in start-up da Sicilia e Lazio, con un po' di scetticismo. I risultati ci sorprendono: la visione di Optima era corretta. Scegliamo allora di indossare la maglia di Master Agent monomandatario e di investire nel progetto tutte le nostre forze e risorse.</p>
                <p>Il 28 agosto 2026, alla convention annuale, saliamo sul podio con il premio di miglior Master Agent d'Italia. È il riconoscimento che ci apre la possibilità di presidiare tutto il Centro Sud.</p>
            </div>
        </div>
        <ol class="en-timeline">
            <li><small>2020</small><strong>Effepi entra nel retail</strong><span>Agenzia Fastweb per il Lazio</span></li>
            <li><small>Dicembre 2022</small><strong>Nasce il progetto con Optima</strong><span>In start-up da Sicilia e Lazio</span></li>
            <li><small>28 agosto 2026</small><strong>Miglior Master Agent d'Italia</strong><span>Il premio alla convention annuale Optima</span></li>
            <li><small>Oggi</small><strong>Una rete da far crescere insieme</strong><span>La possibilità di presidiare tutto il Centro Sud</span></li>
        </ol>
    </div>
</section>

@include('partials.home-faq')

<section class="en-section en-contact" id="contatti">
    <div class="en-wrap en-split en-split--text">
        <div>
            <div class="en-eyebrow">Il prossimo passo</div>
            <h2>Entra nella rete Effepi</h2>
            <p class="en-lead">Prenota una call di conoscenza su Google Meet, oppure parlaci direttamente.</p>
            <div class="en-contacts">
                <a href="tel:+390773273136"><b>Telefono</b>0773 273136</a>
                <a href="tel:+393770467987"><b>Mobile</b>377 0467987</a>
                <a href="mailto:{{ config('effepi.mail.info') }}"><b>Email</b>{{ config('effepi.mail.info') }}</a>
                <div><b>Sede</b>Viale P.L. Nervi 164, 04100 Latina</div>
            </div>
        </div>
        <div class="en-start" id="registrati">
            <h3>Da dove vuoi partire?</h3>
            <p>Scegli il percorso: ti chiediamo solo le informazioni utili a organizzare l'incontro.</p>
            <a class="ef-btn" href="{{ $callDealer }}">Ho un negozio</a>
            <a class="ef-btn ef-btn--ghost" href="{{ $callAgent }}">Sono un agente</a>
        </div>
    </div>
</section>

<div class="ef-sticky-cta" data-sticky-cta>
    <a class="ef-btn" href="{{ route('appointments.index') }}">Prenota una call</a>
    <a class="ef-btn ef-btn--ghost ef-sticky-cta__call" href="tel:+390773273136" aria-label="Chiama Effepi">Chiama</a>
</div>
@endsection
