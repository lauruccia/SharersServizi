<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Dealer extends Model
{
    public const AGENT_COLUMNS = ['agent_id', 'products_agent_mode', 'products_agent_id'];

    /** Linee di business fisse (colonne line_*); le altre, con un nome a scelta, stanno in BusinessLine. */
    public const BUSINESS_LINES = ['optima' => 'Optima', 'sharers' => 'Sharers', 'operators' => 'Altri operatori'];

    protected $guarded = [];

    // Un dealer appena creato, non ancora riletto dal database, ha già i valori di partenza.
    protected $attributes = ['line_optima' => false, 'line_sharers' => false, 'line_operators' => false];

    protected function casts(): array
    {
        return [
            'registry_completed_at' => 'datetime',
            'registry_submitted_at' => 'datetime',
            'registry_returned_at' => 'datetime',
            'privacy_confirmed_at' => 'datetime',
            'has_sharers_store' => 'boolean',
            'sharers_since' => 'date:Y-m-d',
            'owner_birth_date' => 'date:Y-m-d',
            'employees_count' => 'integer',
            'competitors' => 'array',
            'line_optima' => 'boolean',
            'line_sharers' => 'boolean',
            'line_operators' => 'boolean',
        ];
    }

    protected static function booted(): void
    {
        // Chi diventa rivenditore o apre lo store ha la linea Sharers; tolto dai rivenditori, la tiene solo se ha lo store.
        static::saving(function (Dealer $dealer) {
            if (($dealer->isDirty('has_sharers_store') && $dealer->has_sharers_store) || ($dealer->isDirty('sharers_since') && $dealer->sharers_since)) {
                $dealer->line_sharers = true;
            } elseif ($dealer->exists && $dealer->isDirty('sharers_since')) {
                $dealer->line_sharers = (bool) $dealer->has_sharers_store;
            }
        });

        // Acquisti Sharers registrati quando il dealer non aveva ancora un agente: passano a quello assegnato ora.
        static::updated(function (Dealer $dealer) {
            if ($dealer->wasChanged(['agent_id', 'products_agent_id', 'products_agent_mode']) && $dealer->productsAgentId()) {
                SharersPurchase::query()->where('dealer_id', $dealer->id)->whereNull('agent_id')->update(['agent_id' => $dealer->productsAgentId()]);
            }
        });
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function agent(): BelongsTo
    {
        return $this->belongsTo(Agent::class);
    }

    /** Agente degli altri prodotti, quando è diverso da quello Optima (products_agent_mode = other). */
    public function productsAgent(): BelongsTo
    {
        return $this->belongsTo(Agent::class, 'products_agent_id');
    }

    /** Lo stesso agente segue Optima e tutto il resto (il caso normale). */
    public function sameAgentForAll(): bool
    {
        return ($this->products_agent_mode ?? 'same') === 'same';
    }

    /** Agente a cui vanno ordini, margini e acquisti fuori da Optima; null = nessuno, segue Effepi. */
    public function productsAgentId(): ?int
    {
        return match ($this->products_agent_mode ?? 'same') {
            'other' => $this->products_agent_id,
            'none' => null,
            default => $this->agent_id,
        };
    }

    public function agentForProducts(): ?Agent
    {
        return match ($this->products_agent_mode ?? 'same') {
            'other' => $this->productsAgent,
            'none' => null,
            default => $this->agent,
        };
    }

    /** Agente di un ordine: quello Optima per gli ordini Optima, quello degli altri prodotti per tutti gli altri. */
    public function agentForOrder(string $type): ?Agent
    {
        return $type === 'optima' ? $this->agent : $this->agentForProducts();
    }

    /** Valore del menu a tendina: "same", "none" o l'id dell'agente. */
    public function productsAgentChoice(): string
    {
        $mode = $this->products_agent_mode ?? 'same';

        return $mode === 'other' ? (string) ($this->products_agent_id ?? 'none') : $mode;
    }

    /** Colonne da salvare per la scelta del menu a tendina. */
    public static function productsAgentColumns(?string $choice): array
    {
        return match (true) {
            $choice === null, $choice === '', $choice === 'same' => ['products_agent_mode' => 'same', 'products_agent_id' => null],
            $choice === 'none' => ['products_agent_mode' => 'none', 'products_agent_id' => null],
            default => ['products_agent_mode' => 'other', 'products_agent_id' => (int) $choice],
        };
    }

    /** Chi segue il dealer, linea per linea, in parole: per i messaggi dopo il salvataggio. */
    public function agentsSummary(): string
    {
        $this->load(['agent.user', 'productsAgent.user']);
        $name = fn (?Agent $agent) => $agent?->user?->name ?? 'nessuno';

        return 'Optima: '.$name($this->agent).' · Sharers e altri operatori: '.$name($this->agentForProducts());
    }

    /** Agenti prima e dopo l'ultimo salvataggio, per il registro attività; vuoto se non sono cambiati. */
    public function agentChanges(array $before): array
    {
        $after = $this->only(self::AGENT_COLUMNS);

        return $before == $after ? [] : ['before' => $before, 'after' => $after];
    }

    /** @return array<string, string> linee attivate: chiave => etichetta */
    public function businessLines(): array
    {
        return array_filter(self::BUSINESS_LINES, fn ($label, $line) => (bool) $this->{'line_'.$line}, ARRAY_FILTER_USE_BOTH)
            + $this->customLines->sortBy('name')->mapWithKeys(fn (BusinessLine $l) => [$l->key() => $l->name])->all();
    }

    /** Linee aggiunte dal back office, oltre alle tre fisse. */
    public function customLines(): BelongsToMany
    {
        return $this->belongsToMany(BusinessLine::class);
    }

    /** Contratti o ordini arrivati su una linea: la linea risulta attivata anche se nessuno l'ha spuntata. */
    public static function activateLine(string $line, iterable $ids): void
    {
        foreach (collect($ids)->filter()->unique()->chunk(500) as $chunk) {
            static::query()->whereKey($chunk->values()->all())->where('line_'.$line, false)->update(['line_'.$line => true]);
        }
    }

    /** Dealer attivi su una linea; "sim" = le SIM in generale, cioè Optima o altri operatori. */
    public function scopeOnLine(Builder $query, string $line): Builder
    {
        if (($custom = BusinessLine::idFromKey($line)) !== null) {
            return $query->whereHas('customLines', fn (Builder $q) => $q->whereKey($custom));
        }

        return $line === 'sim'
            ? $query->where(fn (Builder $q) => $q->where('line_optima', true)->orWhere('line_operators', true))
            : $query->where('line_'.$line, true);
    }

    /** Dealer seguiti da un agente (null = da nessuno) sulla linea scelta: Optima ha il suo agente, le altre linee quello degli altri prodotti. */
    public function scopeFollowedOnLine(Builder $query, ?int $agentId, ?string $line): Builder
    {
        $optima = fn (Builder $q) => $q->where('agent_id', $agentId);
        $products = fn (Builder $q) => $q
            ->where(fn (Builder $w) => $w->where('products_agent_mode', 'same')->where('agent_id', $agentId))
            ->orWhere(fn (Builder $w) => $w->where('products_agent_mode', 'other')->where('products_agent_id', $agentId))
            ->when($agentId === null, fn (Builder $w) => $w->orWhere('products_agent_mode', 'none'));

        return match (true) {
            $line === 'optima' => $query->where($optima),
            // SIM in generale: conta l'agente della linea con cui il dealer fa le SIM.
            $line === 'sim' => $query->where(fn (Builder $q) => $q
                ->where(fn (Builder $w) => $w->where('line_optima', true)->where($optima))
                ->orWhere(fn (Builder $w) => $w->where('line_operators', true)->where($products))),
            $line !== null => $query->where($products),
            // Senza linea: chi è seguito dall'agente per almeno un prodotto; "nessuno" = chi non ha l'agente Optima.
            $agentId === null => $query->where($optima),
            default => $query->where(fn (Builder $q) => $q->where($optima)->orWhere($products)),
        };
    }

    /** Dealer seguiti da un agente per almeno una linea: Optima, altri prodotti o entrambe. */
    public function scopeFollowedBy(Builder $query, ?Agent $agent): Builder
    {
        $id = $agent?->id ?? 0;

        return $query->where(fn (Builder $q) => $q->where('agent_id', $id)
            ->orWhere(fn (Builder $q) => $q->where('products_agent_mode', 'other')->where('products_agent_id', $id)));
    }

    /** Dealer seguiti da uno degli agenti del capoarea, per Optima o per gli altri prodotti. */
    public function scopeFollowedByAreaHead(Builder $query, ?AreaHead $head): Builder
    {
        $agents = Agent::query()->where('area_head_id', $head?->id ?? 0)->select('id');

        return $query->where(fn (Builder $q) => $q->whereIn('agent_id', $agents)
            ->orWhere(fn (Builder $q) => $q->where('products_agent_mode', 'other')->whereIn('products_agent_id', $agents)));
    }

    public function area(): BelongsTo
    {
        return $this->belongsTo(Area::class);
    }

    public function ambassador(): BelongsTo
    {
        return $this->belongsTo(Ambassador::class);
    }

    public function productionRows(): HasMany
    {
        return $this->hasMany(ProductionRow::class);
    }

    /** Dealer che l'utente può vedere: tutti i livelli sotto di lui, mai quelli sopra. */
    public function scopeVisibleTo(Builder $query, User $user): Builder
    {
        return match ($user->role) {
            User::ROLE_SUPERADMIN, User::ROLE_ADMIN => $query,
            User::ROLE_AREA_HEAD => $query->whereIn('agent_id', Agent::query()->visibleTo($user)->select('id')),
            User::ROLE_AGENT => $query->where('agent_id', $user->agent?->id ?? 0),
            default => $query->whereKey($user->dealer?->id ?? 0),
        };
    }

    public function documents(): HasMany
    {
        return $this->hasMany(DealerDocument::class);
    }

    public function orders(): HasMany
    {
        return $this->hasMany(Order::class);
    }

    public const BILLING_REGIMES = [
        'standard' => 'di non trovarsi nelle condizioni di poter beneficiare di esenzioni o dell\'applicazione di aliquote agevolate',
        'ritenuta_ridotta' => 'di trovarsi nella condizione di poter beneficiare della ritenuta d\'acconto nella misura ridotta sulle provvigioni: aliquota 23% sul 20% dei compensi',
        'ritenuta_ordinaria' => 'di essere soggetto alla ritenuta d\'acconto ordinaria sulle provvigioni: aliquota 23% sul 50% dei compensi',
        'forfettario' => 'di essere in regime fiscale forfettario',
    ];

    /** Stato dell'anagrafica fiscale: da_completare | in_verifica | completa. */
    public function registryState(): string
    {
        if ($this->registry_completed_at) {
            return 'completa';
        }

        return $this->registry_submitted_at ? 'in_verifica' : 'da_completare';
    }

    /** Anagrafica rimandata all'agente dal back office e non ancora corretta: c'è una nota da leggere. */
    public function registryReturned(): bool
    {
        return $this->registry_returned_at !== null && $this->registry_submitted_at === null && $this->registry_completed_at === null;
    }

    /** Anagrafica fiscale completa: condizione per poter ordinare. */
    public function canOrder(): bool
    {
        return $this->registry_completed_at !== null;
    }
}
