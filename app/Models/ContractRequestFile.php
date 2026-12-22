<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ContractRequestFile extends Model
{
    protected $guarded = [];

    public function contractRequest(): BelongsTo
    {
        return $this->belongsTo(ContractRequest::class);
    }

    public function label(): string
    {
        return ContractRequest::DOCUMENTS[$this->type][0] ?? $this->type;
    }
}
