<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Acquisto di un dealer su sharers.it: imponibile senza trasporto, in centesimi. L'agente è quello al momento della registrazione. */
class SharersPurchase extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return ['purchased_at' => 'date:Y-m-d', 'taxable_cents' => 'integer'];
    }

    public function dealer(): BelongsTo
    {
        return $this->belongsTo(Dealer::class);
    }

    public function agent(): BelongsTo
    {
        return $this->belongsTo(Agent::class);
    }
}
