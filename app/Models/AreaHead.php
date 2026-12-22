<?php

namespace App\Models;

use App\Services\BillingCalculator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Capoarea: gestisce più agenti e, tramite loro, i dealer. */
class AreaHead extends Model
{
    protected $guarded = [];

    /** Regime di fatturazione (stesse chiavi di dealer e agenti). */
    public const BILLING_REGIMES = BillingCalculator::REGIMES;

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** Capoarea che l'utente può vedere: tutti (back office) o se stesso. */
    public function scopeVisibleTo(Builder $query, User $user): Builder
    {
        return match (true) {
            $user->isBackOffice() => $query,
            $user->role === User::ROLE_AREA_HEAD => $query->whereKey($user->areaHead?->id ?? 0),
            default => $query->whereRaw('1 = 0'),
        };
    }

    public function agents(): HasMany
    {
        return $this->hasMany(Agent::class);
    }
}
