<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * Piano compensi componibile (16/12/2026): dealer Optima, dealer di un altro operatore, agenti o capoarea (22/12/2026).
 * Si compone di voci con i loro scaglioni e si assegna a tutti o a parte della rete (vedi PlanResolver per le priorità).
 */
class PayPlan extends Model
{
    public const KINDS = ['dealer' => 'Dealer', 'agent' => 'Agenti', 'area_head' => 'Capoarea'];

    /** Parametri del piano con il loro valore predefinito. */
    public const DEFAULT_PARAMS = [
        // dealer Optima
        'fibra_mnp' => 'tipo_attivazione', // come si riconosce la fibra con portabilità: tipo_attivazione (MIGRASOLODATI) | portabilita
        'count_pending' => false,          // paga anche i contratti "in lavorazione"
        // agenti e capoarea
        'fixed' => 0,
        'fixed_tiers' => [],   // solo agenti: fisso a fasce sul target di luce e gas [['from' => %, 'amount' => €], ...]; vuoto = "fixed" sempre
        'bonus' => 0,          // se nel mese raggiunge il 100% di tutti i target
        'quarterly' => 0,      // se raggiunge il 100% nei 3 mesi del trimestre
        'productive_min' => 1, // attivazioni perché un dealer conti come produttivo
    ];

    protected $guarded = [];

    protected function casts(): array
    {
        return ['valid_from' => 'date:Y-m-d', 'valid_to' => 'date:Y-m-d', 'params' => 'array', 'active' => 'boolean', 'additive' => 'boolean'];
    }

    public function items(): HasMany
    {
        return $this->hasMany(PayPlanItem::class)->orderBy('position')->orderBy('id');
    }

    public function assignments(): HasMany
    {
        return $this->hasMany(PayPlanAssignment::class);
    }

    public function operator(): BelongsTo
    {
        return $this->belongsTo(CompensationOperator::class, 'compensation_operator_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function param(string $key): mixed
    {
        return ($this->params ?? [])[$key] ?? (self::DEFAULT_PARAMS[$key] ?? null);
    }

    /** Piano di agenti o capoarea: fisso, bonus, premio e provvigioni a fasce sul target (non a contratto come i dealer). */
    public function isNetwork(): bool
    {
        return $this->kind !== 'dealer';
    }

    /** Tipo di piano valido da un parametro, "dealer" se non riconosciuto. */
    public static function kindFrom(?string $kind): string
    {
        return array_key_exists((string) $kind, self::KINDS) ? (string) $kind : 'dealer';
    }

    public function operatorName(): string
    {
        return $this->isNetwork() ? self::KINDS[$this->kind].' (ReportDealer)' : ($this->compensation_operator_id ? ($this->operator->name ?? 'Operatore') : 'Optima');
    }

    /** Vale nel mese dato (attivo e nel periodo di validità)? */
    public function coversMonth(Carbon $month): bool
    {
        $m = $month->copy()->startOfMonth();

        return $this->active && $this->valid_from->lte($m->copy()->endOfMonth())
            && ($this->valid_to === null || $this->valid_to->gte($m));
    }

    /** Copia del piano com'era, valida fino al mese prima; questo parte da $from. */
    public function splitFrom(Carbon $from): void
    {
        $last = $from->copy()->subMonth();
        $old = $this->replicate();
        $old->name = mb_substr($this->name, 0, 90).' (fino a '.$last->translatedFormat('F Y').')';
        $old->valid_to = $last->toDateString();
        $old->save();
        foreach ($this->items as $item) {
            $copy = $item->replicate();
            $copy->pay_plan_id = $old->id;
            $copy->save();
            foreach ($item->tiers as $tier) {
                $t = $tier->replicate();
                $t->pay_plan_item_id = $copy->id;
                $t->save();
            }
        }
        foreach ($this->assignments as $assignment) {
            $a = $assignment->replicate();
            $a->pay_plan_id = $old->id;
            $a->save();
        }
        $this->update([
            'name' => mb_substr($this->name, 0, 90).' (da '.$from->translatedFormat('F Y').')',
            'valid_from' => $from->toDateString(),
        ]);
    }

    public function periodLabel(): string
    {
        $from = ucfirst($this->valid_from->translatedFormat('F Y'));

        return $this->valid_to ? $from.' – '.ucfirst($this->valid_to->translatedFormat('F Y')) : 'dal '.$from;
    }
}
