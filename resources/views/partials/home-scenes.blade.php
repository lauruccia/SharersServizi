{{-- Il senso del progetto in tre scene animate (solo HTML/CSS); ogni scena ha il pulsante di pausa. --}}
@php
    $hidden = (array) config('effepi.hidden_services', []);
    $services = ['luce', 'gas', 'fibra', 'mobile'];
    if (! in_array('sharers', $hidden, true)) { $services[] = 'web'; }
    if (! in_array('rapicom', $hidden, true)) { $services[] = 'pagamenti digitali'; }
    $servicesText = implode(', ', array_slice($services, 0, -1)).' e '.end($services);
    $brands = collect(['optima' => 'Optima', 'sharers' => 'Sharers', 'rapicom' => 'Rapicom', 'altri' => 'altri operatori mobile'])->except($hidden)->values();
    $brandsText = $brands->count() > 1 ? $brands->slice(0, -1)->implode(', ').' e '.$brands->last() : $brands->first();
@endphp
<section class="en-section" id="senso" aria-labelledby="scene-title">
    <div class="en-wrap">
        <div class="en-head en-head--split">
            <div>
                <div class="en-eyebrow">Il senso del progetto</div>
                <h2 id="scene-title">Il negozio resta il protagonista. Effepi porta nuove opportunità.</h2>
            </div>
            <p class="en-lead">Tu presidi il territorio. Effepi ti guida nelle scelte giuste e ti porta in negozio i servizi di {{ $servicesText }}: più motivi per entrare, più clienti che tornano.</p>
        </div>
        <div class="en-scenes ef-stagger" data-reveal>
            <article class="en-scene">
                <div class="en-stage">
                    <span class="en-stage__label" aria-hidden="true">La relazione</span>
                    <button class="en-stage__toggle" type="button" data-scene-toggle aria-label="Metti in pausa l'animazione">Pausa</button>
                    <div aria-hidden="true">
                        <div class="en-shop"><i class="en-shop__window"></i><i class="en-shop__door"></i></div>
                        <i class="en-person"></i>
                        <span class="en-bubble">Cerco una soluzione…</span>
                    </div>
                </div>
                <div class="en-scene__copy"><h3>Una persona entra con un bisogno</h3><p>Tu conosci il cliente, lo ascolti e capisci cosa può essergli utile.</p></div>
            </article>
            <article class="en-scene">
                <div class="en-stage">
                    <span class="en-stage__label" aria-hidden="true">La rete</span>
                    <button class="en-stage__toggle" type="button" data-scene-toggle aria-label="Metti in pausa l'animazione">Pausa</button>
                    <div aria-hidden="true">
                        <i class="en-orbit"></i>
                        <span class="en-core">Effepi</span>
                        <span class="en-node en-node--1">Optima</span><span class="en-node en-node--2">Agente</span><span class="en-node en-node--3">Negozio</span><span class="en-node en-node--4">Supporto</span>
                    </div>
                </div>
                <div class="en-scene__copy"><h3>Effepi collega le competenze</h3><p>{{ $brandsText }}: scegliamo le offerte, formiamo la rete e gli agenti ti seguono da vicino.</p></div>
            </article>
            <article class="en-scene">
                <div class="en-stage">
                    <span class="en-stage__label" aria-hidden="true">Le opportunità</span>
                    <button class="en-stage__toggle" type="button" data-scene-toggle aria-label="Metti in pausa l'animazione">Pausa</button>
                    <div class="en-offers" aria-hidden="true">
                        @foreach ([['bolt', 'Energia'], ['wifi', 'Fibra'], ['sim', 'Telefonia']] as [$k, $t])
                            <span class="en-offer">@include('partials.home-icon', ['i' => $k]){{ $t }}</span>
                        @endforeach
                    </div>
                </div>
                <div class="en-scene__copy"><h3>La relazione continua</h3><p>Più soluzioni nello stesso luogo di fiducia: il negozio cresce insieme al quartiere.</p></div>
            </article>
        </div>
    </div>
</section>
