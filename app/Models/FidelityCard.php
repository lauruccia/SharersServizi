<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class FidelityCard extends Model
{
    public const TYPES = ['fisica' => 'Fisica', 'digitale' => 'Digitale'];

    protected $guarded = [];

    protected function casts(): array
    {
        return ['activated_at' => 'date:Y-m-d', 'active' => 'boolean'];
    }

    public function dealer(): BelongsTo
    {
        return $this->belongsTo(Dealer::class);
    }

    public function movements(): HasMany
    {
        return $this->hasMany(FidelityMovement::class);
    }
}
