<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/** Target di un mese: con agent_id è il target dell'agente, con area_head_id quello del capoarea, senza nessuno dei due è il target totale del Master. */
class Target extends Model
{
    protected $guarded = [];

    /** Voci del target, con l'etichetta che vede l'admin. */
    public const METRICS = [
        'productive_dealers' => 'Dealer produttivi',
        'sim' => 'SIM',
        'sim_mnp' => 'SIM MNP',
        'luce_gas' => 'Luce e gas',
        'fibra' => 'Fibra',
    ];

    /** Voci del target del Master (mockup "Area amministratore"). */
    public const MASTER_METRICS = ['sim', 'sim_mnp', 'luce_gas', 'fibra'];

    /** Voci del target di agenti e capoarea (piani compensi agenti e capoarea): il bonus richiede il 100% di tutte. */
    public const AGENT_METRICS = ['productive_dealers', 'sim', 'luce_gas', 'fibra'];

    protected function casts(): array
    {
        return ['month' => 'date:Y-m-d'];
    }

    public function agent(): BelongsTo
    {
        return $this->belongsTo(Agent::class);
    }

    public function areaHead(): BelongsTo
    {
        return $this->belongsTo(AreaHead::class);
    }

    public static function master(Carbon $month): ?self
    {
        return static::query()->whereNull('agent_id')->whereNull('area_head_id')->where('month', $month->copy()->startOfMonth()->toDateString())->first();
    }

    public static function forAreaHead(int $areaHeadId, Carbon $month): ?self
    {
        return static::query()->where('area_head_id', $areaHeadId)->where('month', $month->copy()->startOfMonth()->toDateString())->first();
    }

    public static function forAgent(int $agentId, Carbon $month): ?self
    {
        return static::query()->where('agent_id', $agentId)->where('month', $month->copy()->startOfMonth()->toDateString())->first();
    }
}
