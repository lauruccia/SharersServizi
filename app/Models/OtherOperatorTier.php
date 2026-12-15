<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class OtherOperatorTier extends Model
{
    public $timestamps = false;

    protected $guarded = [];

    protected function casts(): array
    {
        return ['min_qty' => 'integer', 'price' => 'float', 'cost' => 'float', 'agent_margin' => 'float'];
    }

    public function operator(): BelongsTo
    {
        return $this->belongsTo(OtherOperator::class, 'other_operator_id');
    }
}
