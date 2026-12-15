<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Operatore del listino SIM "altri operatori", con i suoi scaglioni di prezzo. Gestito dal back office. */
class OtherOperator extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return ['active' => 'boolean'];
    }

    public function tiers(): HasMany
    {
        return $this->hasMany(OtherOperatorTier::class)->orderBy('min_qty');
    }

    public function scopeOrdered(Builder $query): Builder
    {
        return $query->orderBy('sort_order')->orderBy('name');
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('active', true);
    }

    /** Pacchetti ordinabili, in ordine crescente. */
    public function quantityList(): array
    {
        $list = array_values(array_unique(array_filter(array_map('intval', preg_split('/[\s,;]+/', (string) $this->quantities)), fn ($q) => $q > 0)));
        sort($list);

        return $list;
    }

    /** Lo scaglione che vale per quel numero di pezzi: il più alto con "da" <= pezzi (altrimenti il primo). */
    public function tierFor(int $pieces): ?OtherOperatorTier
    {
        $tiers = $this->tiers->sortBy('min_qty')->values();

        return $tiers->last(fn (OtherOperatorTier $t) => $t->min_qty <= $pieces) ?? $tiers->first();
    }

    /**
     * Listino per il modulo d'ordine nel browser: solo prezzi al dealer, mai costi e margini.
     *
     * @return array<int, array{id: int, name: string, quantities: int[], tiers: array<int, array{min: int, price: float}>}>
     */
    public static function forBrowser(): array
    {
        return static::query()->active()->ordered()->with('tiers')->get()->map(fn (self $o) => [
            'id' => $o->id,
            'name' => $o->name,
            'quantities' => $o->quantityList(),
            'tiers' => $o->tiers->map(fn ($t) => ['min' => (int) $t->min_qty, 'price' => (float) $t->price])->values()->all(),
        ])->values()->all();
    }
}
