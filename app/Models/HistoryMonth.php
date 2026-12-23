<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Un mese di un negozio dello storico: compensi (centesimi) e pezzi per linea. */
class HistoryMonth extends Model
{
    public $timestamps = false;

    protected $guarded = [];

    protected function casts(): array
    {
        return ['month' => 'date:Y-m-d'];
    }
}
