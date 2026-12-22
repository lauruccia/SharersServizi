<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Punti emessi o riscattati su una Fidelity Card. */
class FidelityMovement extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return ['moved_at' => 'date:Y-m-d', 'issued' => 'integer', 'redeemed' => 'integer'];
    }

    public function card(): BelongsTo
    {
        return $this->belongsTo(FidelityCard::class, 'fidelity_card_id');
    }
}
