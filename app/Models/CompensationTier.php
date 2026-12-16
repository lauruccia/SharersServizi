<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class CompensationTier extends Model
{
    public $timestamps = false;

    protected $guarded = [];

    protected function casts(): array
    {
        return ['min_qty' => 'integer', 'amount' => 'float'];
    }
}
