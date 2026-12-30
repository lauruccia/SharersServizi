<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;

class ShowcaseProduct extends Model
{
    protected $guarded = [];

    /** Prodotti in vetrina per dealer, agenti e capoarea; nessuno se Sharers è nascosto. */
    public static function visible(): Collection
    {
        return in_array('sharers', (array) config('effepi.hidden_services', []), true)
            ? new Collection
            : self::query()->whereNotNull('name')->whereNotNull('url')->orderBy('position')->get();
    }

    public function photoUrl(): ?string
    {
        return $this->photo_path ? asset('uploads/'.$this->photo_path) : null;
    }
}
