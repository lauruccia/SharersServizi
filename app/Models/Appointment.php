<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Call di allineamento che un utente già registrato prenota con Roberto o Stefania. */
class Appointment extends Model
{
    public const CONFIRMED = 'confermato';

    public const CANCELLED = 'annullato';

    public const TYPE_ALIGNMENT = 'allineamento';

    protected $guarded = [];

    protected function casts(): array
    {
        return ['meeting_at' => 'datetime'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function manager(): BelongsTo
    {
        return $this->belongsTo(User::class, 'manager_id');
    }

    /** Confermate e non ancora iniziate. */
    public function scopeUpcoming(Builder $query): Builder
    {
        return $query->where('status', self::CONFIRMED)->where('meeting_at', '>', now());
    }

    public function isCancellable(): bool
    {
        return $this->status === self::CONFIRMED && $this->meeting_at->isFuture();
    }

    public function typeLabel(): string
    {
        return config('effepi.meeting_types.'.$this->type, 'Call');
    }
}
