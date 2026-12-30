<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;

class Order extends Model
{
    public const TYPES = [
        'optima' => 'Ordine Optima',
        'altri_operatori' => 'Ordine SIM altri operatori',
        'promo' => 'Ordine Promo Dedicate',
        'generico' => 'Ordine',
    ];

    public const PAYMENT_METHODS = ['bonifico' => 'Bonifico bancario', 'carta' => 'Carta di credito'];

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'order_date' => 'date',
            'paid_at' => 'datetime',
            'invoice_exported_at' => 'datetime',
            'emailed_at' => 'datetime',
            'dealer_seen_at' => 'datetime',
            'shipped_at' => 'datetime',
            'delivered_at' => 'datetime',
            'cancelled_at' => 'datetime',
            'shipping_cost' => 'decimal:2',
            'total' => 'decimal:2',
        ];
    }

    protected static function booted(): void
    {
        // Chi ordina SIM di una linea la sta usando: la linea di business del dealer si attiva da sola.
        static::created(function (Order $order) {
            $line = ['optima' => 'optima', 'altri_operatori' => 'operators'][$order->type] ?? null;
            if ($line && $order->dealer_id) {
                Dealer::activateLine($line, [$order->dealer_id]);
            }
        });
    }

    public function items(): HasMany
    {
        return $this->hasMany(OrderItem::class);
    }

    public function dealer(): BelongsTo
    {
        return $this->belongsTo(Dealer::class);
    }

    public function agent(): BelongsTo
    {
        return $this->belongsTo(Agent::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function statusChanger(): BelongsTo
    {
        return $this->belongsTo(User::class, 'status_changed_by');
    }

    /** Riferimento del carrello: più ordini (uno per tipo) inviati insieme. Gli ordini di prima del 21/12 sono soli. */
    public function groupRef(): string
    {
        return $this->cart_ref ?: (string) $this->number;
    }

    /** Gli ordini dello stesso carrello (per gli ordini di prima del 21/12: solo l'ordine stesso). */
    public function scopeInGroup(Builder $query, string $ref): Builder
    {
        return $query->where(fn ($q) => $q->where('cart_ref', $ref)->orWhere(fn ($q) => $q->whereNull('cart_ref')->where('number', $ref)));
    }

    /** Ordini che qualcun altro (agente, capoarea, back office) ha fatto per questo dealer e che lui non ha ancora aperto. */
    public function scopeNewForDealer(Builder $query, User $user): Builder
    {
        return $query->where('dealer_id', $user->dealer?->id ?? 0)->whereNull('dealer_seen_at')->notCancelled()
            ->where(fn ($q) => $q->whereNull('user_id')->orWhere('user_id', '!=', $user->id));
    }

    /** Quanti ordini nuovi ha il dealer: un carrello conta uno. */
    public static function newForDealerCount(User $user): int
    {
        return $user->role === User::ROLE_DEALER
            ? static::query()->newForDealer($user)->get(['id', 'number', 'cart_ref'])->map->groupRef()->unique()->count()
            : 0;
    }

    /**
     * Ordini che questo utente del back office non ha ancora aperto. Restano fuori quelli inseriti da lui, quelli già
     * lavorati da un collega (pagamento segnato o spedizione avviata) e quelli arrivati prima del suo accesso.
     */
    public function scopeNewForBackOffice(Builder $query, User $user): Builder
    {
        return $query->where('orders.status', 'ricevuto')->whereNull('orders.paid_marked_by')
            ->where(fn ($q) => $q->whereNull('orders.user_id')->orWhere('orders.user_id', '!=', $user->id))
            ->when($user->created_at, fn ($q) => $q->where('orders.created_at', '>=', $user->created_at))
            ->whereNotExists(fn ($q) => $q->selectRaw('1')->from('order_views')->whereColumn('order_views.order_id', 'orders.id')->where('order_views.user_id', $user->id));
    }

    /** Quanti ordini nuovi ha l'utente del back office: un carrello conta uno. */
    public static function newForBackOfficeCount(User $user): int
    {
        return static::query()->newForBackOffice($user)->get(['id', 'number', 'cart_ref'])->map->groupRef()->unique()->count();
    }

    /** Il back office ha aperto questi ordini: per lui non sono più nuovi. */
    public static function markSeenBy(User $user, iterable $orderIds): void
    {
        DB::table('order_views')->insertOrIgnore(collect($orderIds)->map(fn ($id) => ['order_id' => $id, 'user_id' => $user->id, 'seen_at' => now()])->values()->all());
    }

    /** Da pagare, con la contabile del bonifico già caricata: il back office la deve controllare. */
    public function scopeWithProofToCheck(Builder $query): Builder
    {
        return $query->notCancelled()->where('payment_status', '!=', 'pagato')
            ->whereIn(DB::raw('coalesce(orders.cart_ref, orders.number)'), OrderPaymentProof::query()->select('order_ref'));
    }

    /** Gli ordini annullati non contano in fatturazione, margini e "da pagare". */
    public function scopeNotCancelled(Builder $query): Builder
    {
        return $query->where(fn ($q) => $q->whereNull('status')->orWhere('status', '!=', 'annullato'));
    }

    /** Pagati e non ancora spediti: la merce da preparare. */
    public function scopeToShip(Builder $query): Builder
    {
        return $query->where('payment_status', 'pagato')->where(fn ($q) => $q->whereNull('status')->orWhere('status', 'ricevuto'));
    }

    public function isCancelled(): bool
    {
        return $this->status === 'annullato';
    }

    public function statusLabel(): string
    {
        return config('effepi.order_statuses')[$this->status ?? 'ricevuto'] ?? 'Ricevuto';
    }

    /** Indirizzo di consegna su una riga: via, CAP, città e provincia (gli ordini di prima avevano solo la via). */
    public function fullAddress(): string
    {
        $city = trim(implode(' ', array_filter([$this->delivery_zip, $this->delivery_city, $this->delivery_province ? '('.$this->delivery_province.')' : null])));

        return implode(', ', array_filter([$this->delivery_address, $city]));
    }

    public function typeLabel(): string
    {
        return self::TYPES[$this->type] ?? 'Ordine';
    }

    public function paymentLabel(): string
    {
        return self::PAYMENT_METHODS[$this->payment_method] ?? $this->payment_method;
    }

    public function isInvoiceExported(): bool
    {
        return $this->invoice_exported_at !== null;
    }

    public function isPaid(): bool
    {
        return $this->payment_status === 'pagato';
    }

    /** Ordini visibili all'utente: i propri e quelli di chi sta sotto di lui nella gerarchia. */
    public function scopeVisibleTo(Builder $query, User $user): Builder
    {
        return match ($user->role) {
            User::ROLE_SUPERADMIN, User::ROLE_ADMIN => $query,
            // Gli ordini dei suoi agenti e quelli inseriti da lui.
            User::ROLE_AREA_HEAD => $query->where(fn (Builder $q) => $q->whereIn('agent_id', Agent::query()->visibleTo($user)->select('id'))->orWhere('user_id', $user->id)),
            // Gli ordini assegnati a lui e quelli inseriti da lui (un dealer può avere un altro agente per l'altra linea di prodotti).
            User::ROLE_AGENT => $query->where(fn (Builder $q) => $q->where('agent_id', $user->agent?->id ?? 0)->orWhere('user_id', $user->id)),
            default => $query->where('dealer_id', $user->dealer?->id ?? 0),
        };
    }

    public function visibleTo(User $user): bool
    {
        return static::query()->visibleTo($user)->whereKey($this->getKey())->exists();
    }
}
