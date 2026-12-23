<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Totali dello storico che non sono di un negozio solo (prodotti per segmento, bonus, ritenuta, medie). */
class HistoryTotal extends Model
{
    public $timestamps = false;

    protected $guarded = [];

    protected function casts(): array
    {
        return ['month' => 'date:Y-m-d'];
    }
}
