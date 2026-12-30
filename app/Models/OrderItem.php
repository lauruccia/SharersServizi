<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class OrderItem extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return ['face_value' => 'decimal:2', 'unit_price' => 'decimal:2', 'card_extra' => 'decimal:2', 'amount' => 'decimal:2', 'cost' => 'decimal:2', 'agent_margin' => 'decimal:2'];
    }
}
