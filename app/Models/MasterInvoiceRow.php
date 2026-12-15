<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Riga dell'invito Optima → Effepi: un contratto (o uno storno) con l'importo riconosciuto a Effepi. */
class MasterInvoiceRow extends Model
{
    public $timestamps = false;

    protected $guarded = [];

    protected function casts(): array
    {
        return ['month' => 'date:Y-m-d', 'signed_at' => 'date:Y-m-d', 'is_consumer' => 'boolean'];
    }

    public function dealer(): BelongsTo
    {
        return $this->belongsTo(Dealer::class);
    }
}
