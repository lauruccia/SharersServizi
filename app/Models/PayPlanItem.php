<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Voce di un piano compensi: cosa si conta, come si conta lo scaglione e quanto vale. */
class PayPlanItem extends Model
{
    /** Colonne dei conteggi dealer in cui finisce il compenso della voce. */
    public const CATEGORIES = ['sim' => 'SIM', 'fibra' => 'Fibra', 'energy' => 'Energia', 'other' => 'Altro'];

    /** Servizi (ReportDealer o contratti dell'operatore). */
    public const SERVICES = [
        'sim' => 'SIM', 'luce' => 'Luce', 'gas' => 'Gas', 'fibra' => 'Fibra', 'h24' => 'H24', 'tutela_legale' => 'Tutela legale',
        'videoconsulto_medico' => 'Videoconsulto medico', 'videoconsulto_veterinario' => 'Videoconsulto veterinario', 'altro' => 'Altro',
    ];

    /** Voci misurabili per gli agenti (pezzi dei dealer del portafoglio). */
    public const AGENT_METRICS = [
        'sim' => 'SIM', 'sim_mnp' => 'SIM MNP', 'luce' => 'Luce', 'gas' => 'Gas', 'luce_gas' => 'Luce e gas',
        'fibra' => 'Fibra', 'fibra_mnp' => 'Fibra con portabilità', 'productive_dealers' => 'Dealer produttivi',
    ];

    /** Campi del ReportDealer su cui si può dare una maggiorazione a pezzo. */
    public const EXTRA_FIELDS = [
        'payment_method' => 'Metodo di pagamento', 'invoice_delivery' => 'Invio fattura',
        'activation_type' => 'Tipo attivazione', 'offer_code' => 'Codice offerta',
    ];

    public $timestamps = false;

    protected $guarded = [];

    protected function casts(): array
    {
        return ['services' => 'array', 'offer_codes' => 'array', 'extras' => 'array'];
    }

    public function plan(): BelongsTo
    {
        return $this->belongsTo(PayPlan::class, 'pay_plan_id');
    }

    public function tiers(): HasMany
    {
        return $this->hasMany(PayPlanTier::class)->orderBy('min_qty');
    }

    /** Chiave del gruppo con cui si conta lo scaglione (di norma la voce da sola). */
    public function groupKey(): string
    {
        return $this->tier_group !== null && $this->tier_group !== '' ? 'g:'.mb_strtolower($this->tier_group) : 'i:'.($this->id ?? spl_object_id($this));
    }

    /** Scaglione per una quantità (o percentuale): l'ultimo con "da" <= valore; null sotto il primo. */
    public function tierFor(float $value): ?PayPlanTier
    {
        return $this->tiers->sortBy(fn ($t) => (float) $t->min_qty)->last(fn ($t) => (float) $t->min_qty <= $value + 1e-9);
    }
}
