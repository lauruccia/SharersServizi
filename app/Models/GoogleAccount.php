<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** L'account Google (Calendar e Meet) che un manager ha collegato al portale. */
class GoogleAccount extends Model
{
    protected $guarded = [];

    protected $hidden = ['refresh_token', 'access_token'];

    protected function casts(): array
    {
        return [
            // I token stanno nel database cifrati con APP_KEY.
            'refresh_token' => 'encrypted',
            'access_token' => 'encrypted',
            'access_token_expires_at' => 'datetime',
            'revoked_at' => 'datetime',
            'last_synced_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** Collegato e ancora valido (Google non ha revocato l'accesso). */
    public function isUsable(): bool
    {
        return $this->revoked_at === null;
    }
}
