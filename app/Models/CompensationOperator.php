<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Operatore (diverso da Optima) con il suo piano compensi dealer: scaglioni per prodotto, inseriti a mano. */
class CompensationOperator extends Model
{
    public const PRODUCTS = ['sim' => 'SIM', 'luce' => 'Luce', 'gas' => 'Gas', 'fibra' => 'Fibra', 'altro' => 'Altro'];

    protected $guarded = [];

    protected function casts(): array
    {
        return ['active' => 'boolean', 'mapping' => 'array'];
    }

    public function tiers(): HasMany
    {
        return $this->hasMany(CompensationTier::class)->orderBy('product')->orderBy('min_qty');
    }

    public function contracts(): HasMany
    {
        return $this->hasMany(OperatorContract::class);
    }

    public function imports(): HasMany
    {
        return $this->hasMany(OperatorContractImport::class);
    }

    /** Compenso per contratto con quel numero di contratti nel mese: lo scaglione più alto con "da" <= quantità. */
    public function amountFor(string $product, int $qty): float
    {
        if ($qty <= 0) {
            return 0.0;
        }
        $tier = $this->tiers->where('product', $product)->sortBy('min_qty')->last(fn ($t) => $t->min_qty <= $qty);

        return (float) ($tier->amount ?? 0);
    }

    /** Riconosce il prodotto da un testo del file (es. "MOBILE", "Energia elettrica", "FTTH"). */
    public static function productFrom(?string $text): string
    {
        $t = mb_strtolower((string) $text);

        return match (true) {
            str_contains($t, 'gas') => 'gas',
            str_contains($t, 'luce') || str_contains($t, 'energia') || str_contains($t, 'elettric') => 'luce',
            str_contains($t, 'fibra') || str_contains($t, 'adsl') || str_contains($t, 'ftth') || str_contains($t, 'fttc') || str_contains($t, 'internet') => 'fibra',
            str_contains($t, 'sim') || str_contains($t, 'mobile') || str_contains($t, 'mnp') => 'sim',
            default => 'altro',
        };
    }
}
