<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Negozio dello storico (dashboard del cliente, da gennaio 2025), abbinato quando possibile a un dealer del portale. */
class HistoryShop extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return ['code_date' => 'date:Y-m-d', 'in_dashboard' => 'boolean', 'link_locked' => 'boolean', 'products' => 'array', 'unit_prices' => 'array'];
    }

    public function dealer(): BelongsTo
    {
        return $this->belongsTo(Dealer::class);
    }

    public function months(): HasMany
    {
        return $this->hasMany(HistoryMonth::class);
    }
}
