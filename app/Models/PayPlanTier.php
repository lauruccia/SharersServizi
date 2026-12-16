<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PayPlanTier extends Model
{
    public $timestamps = false;

    protected $guarded = [];

    protected function casts(): array
    {
        return ['min_qty' => 'float', 'max_qty' => 'float', 'amount' => 'float', 'mnp_amount' => 'float', 'bonus' => 'float'];
    }

    public function rangeLabel(string $unit = ''): string
    {
        $f = fn (float $v) => rtrim(rtrim(number_format($v, 2, ',', ''), '0'), ',');

        return $this->max_qty === null ? $f($this->min_qty).$unit.' e oltre' : $f($this->min_qty).' – '.$f($this->max_qty).$unit;
    }
}
