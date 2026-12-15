<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Un invito a fatturare di Optima a Effepi (file caricato dall'admin con "Importa fatture"). */
class MasterInvoiceImport extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return ['month' => 'date:Y-m-d'];
    }

    public function rows(): HasMany
    {
        return $this->hasMany(MasterInvoiceRow::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
