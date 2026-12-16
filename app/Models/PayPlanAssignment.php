<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A chi si applica un piano. Più l'assegnazione è mirata, più conta (LEVELS). */
class PayPlanAssignment extends Model
{
    public const SCOPES = [
        'all' => 'Tutti', 'region' => 'Regione', 'area' => 'Area', 'area_head' => 'Capoarea', 'agent' => 'Agente', 'dealer' => 'Dealer',
    ];

    /** Specificità: vince il piano assegnato nel modo più mirato. */
    public const LEVELS = ['all' => 1, 'region' => 2, 'area' => 3, 'area_head' => 4, 'agent' => 5, 'dealer' => 6];

    public $timestamps = false;

    protected $guarded = [];

    public function plan(): BelongsTo
    {
        return $this->belongsTo(PayPlan::class, 'pay_plan_id');
    }

    public function label(): string
    {
        $name = match ($this->scope) {
            'all' => null,
            'region' => $this->scope_value,
            'area' => Area::query()->find($this->scope_id)?->name,
            'area_head' => AreaHead::query()->with('user')->find($this->scope_id)?->user?->name,
            'agent' => Agent::query()->with('user')->find($this->scope_id)?->user?->name,
            'dealer' => Dealer::query()->find($this->scope_id)?->business_name,
            default => null,
        };

        return self::SCOPES[$this->scope].($name !== null ? ': '.$name : ($this->scope === 'all' ? '' : ': (eliminato)'));
    }
}
