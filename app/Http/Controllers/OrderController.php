<?php

namespace App\Http\Controllers;

use App\Mail\OrderPlacedMail;
use App\Models\ActivityLog;
use App\Models\Dealer;
use App\Models\Order;
use App\Models\OrderPaymentProof;
use App\Models\OtherOperator;
use App\Models\User;
use App\Services\OrderCart;
use App\Services\OrderInvoiceExport;
use App\Services\OrderPrices;
use App\Services\OrderRepricer;
use App\Services\PromoBoard;
use App\Services\StripeCheckout;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\Rule;
use InvalidArgumentException;
use Throwable;

/**
 * Ordini come un negozio online (21/12/2026): catalogo unico → carrello → cassa (consegna, pagamento,
 * riepilogo) → conferma. Il carrello sta in sessione e contiene solo le scelte: i prezzi li calcola
 * sempre il server (OrderCart → OrderBuilder → OrderPricing).
 */
class OrderController extends Controller
{
    /** Vecchi indirizzi dei quattro moduli → sezione del catalogo. */
    public const SLUGS = ['optima' => 'optima', 'sim' => 'altri_operatori', 'promo' => 'promo', 'altro' => 'generico'];

    public function __construct(private OrderCart $cart) {}

    public function index(Request $request)
    {
        $user = $request->user();
        $filter = in_array($request->query('vista'), ['da-pagare', 'in-viaggio'], true) ? $request->query('vista') : null;
        $term = trim((string) $request->query('q', ''));
        $base = Order::query()->visibleTo($user)
            ->when($filter === 'da-pagare', fn ($q) => $q->where('payment_status', '!=', 'pagato')->notCancelled())
            ->when($filter === 'in-viaggio', fn ($q) => $q->where('status', 'spedito'))
            ->when($term !== '', fn ($q) => $q->where(fn ($w) => $w->where('number', 'like', "%{$term}%")->orWhere('cart_ref', 'like', "%{$term}%")->orWhere('business_name', 'like', "%{$term}%")));

        // Un carrello inviato insieme è un ordine solo per chi lo guarda: le pagine (20 ordini) contano i carrelli.
        $pages = (clone $base)->selectRaw('coalesce(cart_ref, number) as gref, max(id) as last_id')
            ->groupBy('gref')->orderByDesc('last_id')->paginate(20)->withQueryString();
        $refs = $pages->getCollection()->pluck('gref')->map(fn ($r) => (string) $r)->all();
        $orders = (clone $base)->with(['items', 'user'])
            ->where(fn ($q) => $q->whereIn('cart_ref', $refs)->orWhere(fn ($w) => $w->whereNull('cart_ref')->whereIn('number', $refs)))
            ->orderBy('id')->get()->groupBy(fn (Order $o) => $o->groupRef());
        $groups = collect($refs)->mapWithKeys(fn ($r) => [$r => $orders->get($r, collect())])->filter->isNotEmpty();

        return view('orders.index', ['groups' => $groups, 'pages' => $pages, 'q' => $term, 'filter' => $filter, 'canOrder' => $this->canOrder($user),
            'newRefs' => $user->role === User::ROLE_DEALER ? Order::query()->newForDealer($user)->get(['id', 'number', 'cart_ref'])->map->groupRef()->unique() : collect()]);
    }

    /** "Cosa vuoi ordinare?": tutti i prodotti in una pagina, con il carrello già compilato. */
    public function shop(Request $request)
    {
        $user = $request->user();
        $dealers = $this->orderableDealers($user);
        if ($dealers->isEmpty()) {
            return redirect()->route($user->homeRoute())->withErrors([
                'order' => $user->role === User::ROLE_DEALER
                    ? 'Potrai ordinare appena la tua anagrafica sarà completa: se ne occupa il tuo agente di riferimento.'
                    : 'Non hai ancora dealer con anagrafica completa per cui ordinare.',
            ]);
        }
        $cart = $this->cart->get($request->session());
        $wanted = (int) $request->query('dealer', $cart['dealer_id'] ?? 0);
        $dealer = $dealers->firstWhere('id', $wanted) ?? $dealers->first();

        $board = PromoBoard::for($user);
        $promos = $board->orderable($dealer);

        return view('orders.shop', [
            'dealers' => $dealers,
            'dealer' => $dealer,
            'cart' => $cart ?? $this->cart->normalize([], $dealer->id, false),
            'isAgent' => $user->role !== User::ROLE_DEALER,
            'withGeneric' => $user->isBackOffice(),
            'pricing' => $prices = OrderPrices::current(),
            'operators' => OtherOperator::forBrowser(),
            'promos' => $promos,
            // Promo che l'agente vede ma che valgono per altri suoi dealer: glielo diciamo, così cambia dealer.
            'otherPromos' => $user->role === User::ROLE_DEALER ? 0 : $board->visible()->whereNotIn('id', $promos->modelKeys())->count(),
            'cardPrices' => app(StripeCheckout::class)->enabled() ? $prices['card'] : null,
        ]);
    }

    /** I vecchi link (/ordini/nuovo/optima, /sim, /promo, /altro) portano alla sezione giusta del catalogo. */
    public function create(Request $request, string $slug)
    {
        $query = $request->query('dealer') ? ['dealer' => (int) $request->query('dealer')] : [];

        return redirect()->to(route('orders.shop', $query).'#'.$slug);
    }

    /** "Continua": il carrello si salva in sessione solo se i prezzi del server tornano. */
    public function updateCart(Request $request)
    {
        $user = $request->user();
        $dealers = $this->orderableDealers($user);
        $request->validate([
            'dealer_id' => ['required', Rule::in($dealers->pluck('id')->all())],
            'plafond' => ['nullable', 'integer', 'min:0'],
            'sim_quantity' => ['nullable', 'integer', 'min:0', 'max:100000'],
            'packages' => ['nullable', 'array', 'max:50'],
            'packages.*' => ['nullable', 'integer', 'min:0'],
            'promos' => ['nullable', 'array', 'max:100'],
            'promos.*' => ['nullable', 'integer', 'min:0'],
            'rows' => ['nullable', 'array', 'max:5'],
            'goods_type' => ['nullable', 'string', 'max:120'],
        ]);

        $cart = $this->cart->normalize($request->all(), (int) $request->input('dealer_id'), $user->isBackOffice());
        $cart['token'] = $this->cart->get($request->session())['token'] ?? null;
        try {
            $this->cart->parts($cart);
        } catch (InvalidArgumentException $e) {
            // Il carrello si tiene lo stesso, così chi ordina corregge senza ricominciare.
            $this->cart->put($request->session(), $cart);

            return redirect()->to(route('orders.shop').'#carrello')->withErrors(['order' => $e->getMessage()]);
        }
        $this->cart->put($request->session(), $cart);

        return redirect()->route('orders.checkout');
    }

    public function clearCart(Request $request)
    {
        $this->cart->forget($request->session());

        return redirect()->route('orders.shop')->with('status', 'Carrello svuotato.');
    }

    /** Cassa: riepilogo con i prezzi del server, consegna e pagamento. */
    public function checkout(Request $request, StripeCheckout $stripe)
    {
        $user = $request->user();
        $cart = $this->cart->get($request->session());
        $dealer = $cart ? $this->orderableDealers($user)->firstWhere('id', (int) $cart['dealer_id']) : null;
        if ($this->cart->isEmpty($cart) || ! $dealer) {
            return redirect()->route('orders.shop')->with('status', 'Il carrello è vuoto: scegli cosa ordinare.');
        }
        try {
            $parts = $this->cart->parts($cart);
        } catch (InvalidArgumentException $e) {
            return redirect()->to(route('orders.shop').'#carrello')->withErrors(['order' => $e->getMessage()]);
        }
        $summary = $this->cart->summary($parts);
        $methods = $this->paymentMethods($stripe, $summary['unknown_shipping']);
        // Con carta alcuni prezzi cambiano: un riepilogo per ogni modo di pagare, si vede quello scelto.
        $quotes = [];
        foreach (array_keys($methods) as $method) {
            $quoted = $this->cart->parts($cart, $method);
            $quotes[$method] = ['parts' => $quoted, 'summary' => $this->cart->summary($quoted)];
        }

        return view('orders.checkout', [
            'dealer' => $dealer,
            'quotes' => $quotes,
            'token' => $cart['token'],
            'delivery' => $this->deliveryDefaults($dealer),
            'copyEmail' => $this->customerEmail($dealer),
            'methods' => $methods,
            'cardBlocked' => $stripe->enabled() && $summary['unknown_shipping'],
        ]);
    }

    /** "Conferma e invia": un ordine per tipo, stesso cart_ref, un'email sola. Protetto dai doppi invii. */
    public function place(Request $request, StripeCheckout $stripe)
    {
        $user = $request->user();
        $token = (string) $request->input('token');
        // Secondo tocco su "Conferma" o pagina ricaricata: l'ordine c'è già, si torna lì.
        if ($token !== '' && ($done = Order::query()->where('submission_token', $token)->visibleTo($user)->orderBy('id')->first())) {
            return redirect()->route('orders.group', $done->groupRef());
        }
        $cart = $this->cart->get($request->session());
        if ($this->cart->isEmpty($cart) || ($cart['token'] ?? null) !== $token) {
            return redirect()->route('orders.shop')->with('status', 'Il carrello è cambiato o è vuoto: controllalo e riprova.');
        }
        $dealer = $this->orderableDealers($user)->firstWhere('id', (int) $cart['dealer_id']);
        abort_unless($dealer, 403);

        try {
            $parts = $this->cart->parts($cart);
        } catch (InvalidArgumentException $e) {
            return redirect()->to(route('orders.shop').'#carrello')->withErrors(['order' => $e->getMessage()]);
        }
        $summary = $this->cart->summary($parts);

        $data = $request->validate([
            'delivery_contact' => ['nullable', 'string', 'max:120'],
            'delivery_address' => ['required', 'string', 'max:255'],
            'delivery_zip' => ['required', 'regex:/^\d{5}$/'],
            'delivery_city' => ['required', 'string', 'max:120'],
            'delivery_province' => ['required', 'regex:/^[A-Za-z]{2}$/'],
            'delivery_phone' => ['required', 'string', 'max:40', 'regex:/^[0-9+ ().\/-]{6,40}$/'],
            'payment_method' => ['required', Rule::in(array_keys($this->paymentMethods($stripe, $summary['unknown_shipping'])))],
            'notes' => ['nullable', 'string', 'max:2000'],
        ], [
            'delivery_zip.regex' => 'Il CAP è di 5 cifre.',
            'delivery_province.regex' => 'La provincia è la sigla di 2 lettere (es. RC).',
            'delivery_phone.regex' => 'Il telefono contiene solo numeri, spazi e +.',
        ]);

        $parts = $this->cart->parts($cart, $data['payment_method']);
        // I prezzi sono cambiati mentre la cassa era aperta: si rivedono prima di inviare.
        $quoted = $request->input('quoted.'.$data['payment_method']);
        if (is_numeric($quoted) && abs((float) $quoted - $this->cart->summary($parts)['total']) >= 0.01) {
            return redirect()->route('orders.checkout')->withInput()->withErrors(['order' => 'Nel frattempo i prezzi sono stati aggiornati: controlla il nuovo totale e conferma di nuovo.']);
        }

        $lock = Cache::lock('order-checkout:'.$token, 30);
        if (! $lock->get()) {
            return back()->withErrors(['order' => 'Stiamo già inviando questo ordine: attendi qualche secondo.']);
        }
        try {
            $orders = DB::transaction(function () use ($parts, $data, $dealer, $user, $token) {
                $orders = new \Illuminate\Database\Eloquent\Collection;
                foreach ($parts as $type => $built) {
                    // Un dealer può avere un agente per Optima e uno per gli altri prodotti.
                    $agent = $dealer->agentForOrder($type);
                    $order = Order::query()->create([
                        'type' => $type,
                        'submission_token' => $token,
                        'user_id' => $user->id,
                        'dealer_id' => $dealer->id,
                        'agent_id' => $agent?->id,
                        'business_name' => $dealer->business_name,
                        'delivery_address' => trim($data['delivery_address']),
                        'delivery_zip' => $data['delivery_zip'],
                        'delivery_city' => trim($data['delivery_city']),
                        'delivery_province' => strtoupper($data['delivery_province']),
                        'delivery_phone' => trim($data['delivery_phone']),
                        'delivery_contact' => $data['delivery_contact'] ?? null,
                        'customer_email' => $this->customerEmail($dealer),
                        'agent_name' => $agent?->user?->name,
                        // La data la mette il server: fa fede per export e conteggi.
                        'order_date' => now()->toDateString(),
                        'goods_type' => $built['goods_type'],
                        'shipping_cost' => $built['shipping'],
                        'total' => $built['total'],
                        'vat_note' => $built['vat_note'],
                        'payment_method' => $data['payment_method'],
                        'status' => 'ricevuto',
                        'notes' => $data['notes'] ?? null,
                    ]);
                    $order->update(['number' => 'ORD-'.$order->created_at->format('Y').'-'.str_pad((string) $order->id, 5, '0', STR_PAD_LEFT)]);
                    $order->items()->createMany($built['items']);
                    $orders->push($order);
                }
                $ref = $orders->first()->number;
                Order::query()->whereKey($orders->modelKeys())->update(['cart_ref' => $ref]);

                return $orders->each(fn (Order $o) => $o->cart_ref = $ref);
            });
        } finally {
            $lock->release();
        }

        $this->cart->forget($request->session());
        $ref = $orders->first()->cart_ref;
        foreach ($orders as $order) {
            ActivityLog::record('order.placed', $order, ['total' => $order->total, 'cart_ref' => $ref]);
        }
        $emailed = $this->sendPlacedMail($orders);

        if ($data['payment_method'] === 'carta') {
            try {
                return redirect()->away($stripe->createSession($orders, $ref));
            } catch (Throwable $e) {
                report($e);

                return redirect()->route('orders.group', $ref)->with('placed', true)
                    ->withErrors(['order' => 'L\'ordine è salvato, ma il pagamento con carta non è partito. Riprova da "Paga con carta" o paga con bonifico.']);
            }
        }

        $redirect = redirect()->route('orders.group', $ref)->with('placed', true);

        return $emailed ? $redirect : $redirect->with('status', 'L\'ordine è salvato e il back office lo vede già: l\'email di conferma partirà appena possibile.');
    }

    /** Pagina dell'ordine (tutte le parti del carrello): conferma, pagamento, stato della spedizione. */
    public function group(Request $request, string $ref, StripeCheckout $stripe)
    {
        $orders = $this->groupOrders($request->user(), $ref);

        // Ritorno da Stripe: si verifica il pagamento chiedendolo a Stripe, non fidandosi dell'indirizzo.
        if ($request->query('session_id') && $stripe->enabled() && $orders->contains(fn (Order $o) => ! $o->isPaid())) {
            try {
                if ($stripe->settle($stripe->retrieve((string) $request->query('session_id')))) {
                    $orders = $this->groupOrders($request->user(), $ref);
                    session()->now('status', 'Pagamento con carta ricevuto, grazie!');
                }
            } catch (Throwable $e) {
                report($e);
            }
        }

        // Il dealer ha aperto un ordine fatto da altri per lui: via l'avviso (non se è il back office con «Accedi come»).
        if ($request->user()->role === User::ROLE_DEALER && ! $request->session()->has('impersonator_id')) {
            Order::query()->whereKey($orders->whereNull('dealer_seen_at')->modelKeys())->update(['dealer_seen_at' => now()]);
        }

        // Stessa cosa per il back office, ma ognuno per sé: se lo apre un collega, l'avviso agli altri resta.
        if ($request->user()->isBackOffice()) {
            Order::markSeenBy($request->user(), $orders->modelKeys());
        }

        $repricer = app(OrderRepricer::class);
        $open = $orders->reject->isCancelled()->reject->isPaid();
        $total = round($orders->reject->isCancelled()->sum(fn (Order $o) => (float) $o->total), 2);

        return view('orders.group', [
            'ref' => $ref,
            'orders' => $orders,
            'first' => $orders->first(),
            'otherParts' => Order::query()->inGroup($ref)->count() - $orders->count(),
            'total' => $total,
            'unpaid' => $orders->contains(fn (Order $o) => ! $o->isPaid() && ! $o->isCancelled()),
            'unknownShipping' => $orders->contains(fn (Order $o) => $o->shipping_cost === null && ! $o->isCancelled()),
            'canPayByCard' => $stripe->enabled(),
            'cardTotal' => $repricer->total($open, 'carta'),
            'transferTotal' => $repricer->total($open, 'bonifico'),
            'proofs' => OrderPaymentProof::query()->where('order_ref', $ref)->with('uploader')->orderBy('id')->get()->filter->visibleTo($request->user()),
            'canReorder' => $this->canOrder($request->user()),
        ]);
    }

    public function pay(Request $request, string $ref, StripeCheckout $stripe)
    {
        $orders = $this->groupOrders($request->user(), $ref)->reject->isCancelled()->reject->isPaid();
        abort_if(! $stripe->enabled() || $orders->isEmpty() || $orders->contains(fn (Order $o) => $o->shipping_cost === null), 404);

        try {
            return redirect()->away($stripe->createSession($orders, $ref));
        } catch (Throwable $e) {
            report($e);

            return back()->withErrors(['order' => 'Il pagamento con carta non è disponibile in questo momento: riprova più tardi o paga con bonifico.']);
        }
    }

    /** Aveva scelto la carta ma preferisce il bonifico: l'ordine passa ai prezzi con bonifico. */
    public function payByTransfer(Request $request, string $ref, StripeCheckout $stripe, OrderRepricer $repricer)
    {
        $orders = $this->groupOrders($request->user(), $ref)->reject->isCancelled()->reject->isPaid()->where('payment_method', 'carta');
        abort_if($orders->isEmpty(), 404);
        if ($stripe->enabled()) {
            $stripe->expire($orders);
        }
        DB::transaction(fn () => $orders->each(fn (Order $o) => $repricer->apply($o, 'bonifico')));
        ActivityLog::record('order.switched_to_transfer', $orders->first());

        return redirect()->route('orders.group', $ref)->with('status', 'Ora l\'ordine si paga con bonifico: qui sotto trovi importo, IBAN e causale.');
    }

    /** Ordine da stampare o salvare in PDF: dati fiscali del dealer, righe con imponibile e IVA, consegna e pagamento. */
    public function print(Request $request, string $ref, OrderInvoiceExport $fiscal)
    {
        $orders = $this->groupOrders($request->user(), $ref);
        if ($request->user()->isBackOffice()) {
            Order::markSeenBy($request->user(), $orders->modelKeys());
        }

        return view('orders.print', [
            'ref' => $ref, 'orders' => $orders, 'first' => $orders->first(), 'dealer' => $orders->first()->dealer, 'fiscal' => $fiscal,
            'otherParts' => Order::query()->inGroup($ref)->count() - $orders->count(),
        ]);
    }

    /** "Riordina": il carrello si riempie con le stesse righe, ai prezzi di oggi. */
    public function reorder(Request $request, string $ref)
    {
        $user = $request->user();
        $orders = $this->groupOrders($user, $ref);
        $dealer = $this->orderableDealers($user)->firstWhere('id', (int) $orders->first()->dealer_id);
        if (! $dealer) {
            return back()->withErrors(['order' => 'Per questo dealer al momento non si può ordinare.']);
        }
        ['cart' => $cart, 'skipped' => $skipped] = $this->cart->fromOrders($orders, $dealer->id, $user->isBackOffice());
        if ($this->cart->isEmpty($cart)) {
            return back()->withErrors(['order' => 'Nessuna delle righe di questo ordine è ancora disponibile.']);
        }
        $this->cart->put($request->session(), $cart);

        return redirect()->to(route('orders.shop').'#carrello')->with('status', 'Ho messo nel carrello le righe dell\'ordine '.$ref.': i prezzi sono quelli di oggi.'
            .($skipped ? ' Non più disponibili: '.implode(', ', $skipped).'.' : ''));
    }

    /** Il singolo ordine si vede dentro la pagina del suo carrello. */
    public function show(Request $request, Order $order)
    {
        abort_unless($order->visibleTo($request->user()), 403);

        return redirect()->to(route('orders.group', $order->groupRef()).'#ord-'.$order->id);
    }

    /** @return Collection<int, Order> */
    private function groupOrders(User $user, string $ref): Collection
    {
        abort_unless(preg_match('/^[A-Z0-9][A-Za-z0-9-]{2,29}$/', $ref), 404);
        $orders = Order::query()->inGroup($ref)->with(['items', 'dealer', 'user', 'statusChanger'])->orderBy('id')->get();
        abort_if($orders->isEmpty(), 404);
        // Se Optima e gli altri prodotti hanno agenti diversi, ognuno vede solo le sue parti del carrello.
        $visible = $orders->filter(fn (Order $o) => $o->visibleTo($user))->values();
        abort_if($visible->isEmpty(), 403);

        return $visible;
    }

    /** @param  Collection<int, Order>  $orders */
    private function sendPlacedMail(Collection $orders): bool
    {
        try {
            Mail::to(config('effepi.mail.orders'))->cc($orders->first()->customer_email)->send(new OrderPlacedMail($orders->map->load('items')));
            Order::query()->whereKey($orders->modelKeys())->update(['emailed_at' => now()]);

            return true;
        } catch (Throwable $e) {
            // L'ordine resta salvato: il back office lo vede e può reinviare l'email dall'area manager.
            report($e);

            return false;
        }
    }

    /** @return array<string, string> metodo => etichetta */
    private function paymentMethods(StripeCheckout $stripe, bool $unknownShipping): array
    {
        return collect(config('effepi.payment_methods'))
            ->reject(fn ($m) => $m === 'carta' && (! $stripe->enabled() || $unknownShipping))
            ->mapWithKeys(fn ($m) => [$m => Order::PAYMENT_METHODS[$m] ?? $m])->all();
    }

    /** Copia dell'ordine sempre all'email del dealer (mai a un indirizzo scritto a mano). */
    private function customerEmail(Dealer $dealer): string
    {
        return $dealer->email ?: ($dealer->user?->email ?: config('effepi.mail.orders'));
    }

    /** Consegna proposta: quella dell'ultimo ordine del dealer, altrimenti i dati dell'anagrafica. */
    private function deliveryDefaults(Dealer $dealer): array
    {
        $last = Order::query()->where('dealer_id', $dealer->id)->whereNotNull('delivery_zip')->latest('id')->first();
        if ($last) {
            return $last->only(['delivery_contact', 'delivery_address', 'delivery_zip', 'delivery_city', 'delivery_province', 'delivery_phone']);
        }

        return [
            'delivery_contact' => $dealer->contact_name,
            'delivery_address' => $dealer->operating_address,
            'delivery_zip' => null,
            'delivery_city' => $dealer->municipality,
            'delivery_province' => null,
            'delivery_phone' => $dealer->phone ?: $dealer->legal_rep_mobile,
        ];
    }

    private function canOrder(User $user): bool
    {
        return match ($user->role) {
            User::ROLE_DEALER => (bool) $user->dealer?->canOrder(),
            User::ROLE_AGENT, User::ROLE_AREA_HEAD, User::ROLE_ADMIN, User::ROLE_SUPERADMIN => true,
            default => false,
        };
    }

    /**
     * I dealer per cui l'utente può ordinare: sé stesso (dealer) o il proprio
     * portafoglio (agente) o tutti i dealer dei propri agenti (capoarea), sempre solo con anagrafica completa.
     *
     * @return Collection<int, Dealer>
     */
    private function orderableDealers(User $user): Collection
    {
        if ($user->role === User::ROLE_AGENT) {
            return Dealer::query()->followedBy($user->agent)->with(['agent.user', 'productsAgent.user', 'user'])->whereNotNull('registry_completed_at')->orderBy('business_name')->get();
        }
        if ($user->role === User::ROLE_AREA_HEAD) {
            return Dealer::query()->followedByAreaHead($user->areaHead)->with(['agent.user', 'productsAgent.user', 'user'])->whereNotNull('registry_completed_at')->orderBy('business_name')->get();
        }
        if ($user->isBackOffice()) {
            // Back office: tutti i dealer con anagrafica completa (scope visibleTo).
            return Dealer::query()->visibleTo($user)->with(['agent.user', 'productsAgent.user', 'user'])->whereNotNull('registry_completed_at')->orderBy('business_name')->get();
        }
        if ($user->role !== User::ROLE_DEALER) {
            return collect();
        }
        $dealer = $user->dealer()->with(['agent.user', 'productsAgent.user', 'user'])->first();

        return $dealer && $dealer->canOrder() ? collect([$dealer]) : collect();
    }
}
