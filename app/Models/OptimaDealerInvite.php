<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Invito a fatturare di Optima a un dealer, importato da PDF, Excel o CSV. */
class OptimaDealerInvite extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return ['month' => 'date:Y-m-d'];
    }

    public function rows(): HasMany
    {
        return $this->hasMany(OptimaDealerInviteRow::class);
    }

    public function dealer(): BelongsTo
    {
        return $this->belongsTo(Dealer::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
