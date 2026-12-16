<?php

namespace App\Models;

use App\Support\Audience;
use Illuminate\Database\Eloquent\Model;

/** Extra gara: classifica dei dealer su un periodo, per ora sulla portabilità; per tutti o solo per alcuni dealer (participants). */
class Contest extends Model
{
    protected $guarded = [];

    public const METRICS = [
        'mnp_all' => 'Portabilità totali (SIM + fibra)',
        'mnp_sim' => 'Portabilità SIM',
        'mnp_fibra' => 'Portabilità fibra',
    ];

    protected function casts(): array
    {
        return ['starts_on' => 'date:Y-m-d', 'ends_on' => 'date:Y-m-d', 'active' => 'boolean', 'participants' => 'array'];
    }

    /** Il dealer partecipa? Senza regole partecipano tutti. */
    public function includes(Dealer $dealer): bool
    {
        return Audience::includesDealer($this->participants, $dealer);
    }

    public function isRunning(): bool
    {
        return $this->active && $this->ends_on->endOfDay()->isFuture();
    }
}
