<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class OptimaDealerInviteRow extends Model
{
    public $timestamps = false;

    protected $guarded = [];

    protected function casts(): array
    {
        return ['signed_at' => 'date:Y-m-d', 'is_consumer' => 'boolean'];
    }
}
