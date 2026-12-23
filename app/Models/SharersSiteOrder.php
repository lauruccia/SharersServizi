<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Ordine arrivato da un sito Sharers. */
class SharersSiteOrder extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return ['ordered_at' => 'date:Y-m-d'];
    }
}
