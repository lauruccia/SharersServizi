<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/** Target di un mese: con agent_id è il target dell'agente, senza è il target totale del Master. */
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

    /** Voci del target dell'agente (piano compensi agenti): il bonus richiede il 100% di tutte. */
    public const AGENT_METRICS = ['productive_dealers', 'sim', 'luce_gas', 'fibra'];

    protected function casts(): array
    {
        return ['month' => 'date:Y-m-d'];
    }

    public function agent(): BelongsTo
    {
        return $this->belongsTo(Agent::class);
    }

    public static function master(Carbon $month): ?self
    {
        return static::query()->whereNull('agent_id')->where('month', $month->copy()->startOfMonth()->toDateString())->first();
    }

    public static function forAgent(int $agentId, Carbon $month): ?self
    {
        return static::query()->where('agent_id', $agentId)->where('month', $month->copy()->startOfMonth()->toDateString())->first();
    }
}
