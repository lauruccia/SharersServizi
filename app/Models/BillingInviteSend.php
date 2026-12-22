<?php

namespace App\Models;

use App\Services\ProductionReport;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Invito a fatturare inviato a un dealer (16/12/2026), a un agente o a un capoarea (22/12/2026): copia del documento al momento dell'invio,
 * più lo stato di email, WhatsApp e lettura. Importi in centesimi.
 */
class BillingInviteSend extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'month' => 'date:Y-m-d', 'payload' => 'array', 'sent_at' => 'datetime', 'emailed_at' => 'datetime',
            'whatsapp_at' => 'datetime', 'viewed_at' => 'datetime',
            'taxable_cents' => 'integer', 'vat_cents' => 'integer', 'withholding_cents' => 'integer', 'net_cents' => 'integer',
        ];
    }

    public function dealer(): BelongsTo
    {
        return $this->belongsTo(Dealer::class);
    }

    public function agent(): BelongsTo
    {
        return $this->belongsTo(Agent::class);
    }

    public function areaHead(): BelongsTo
    {
        return $this->belongsTo(AreaHead::class);
    }

    /** A chi è intestato l'invito. */
    public function party(): Dealer|Agent|AreaHead|null
    {
        return $this->dealer ?? $this->agent ?? $this->areaHead;
    }

    public function partyName(): string
    {
        return self::nameOf($this->party());
    }

    /** Colonna del destinatario: dealer_id, agent_id o area_head_id. */
    public static function keyFor(Dealer|Agent|AreaHead $party): string
    {
        return match (true) {
            $party instanceof Dealer => 'dealer_id',
            $party instanceof Agent => 'agent_id',
            default => 'area_head_id',
        };
    }

    public static function nameOf(Dealer|Agent|AreaHead|null $party): string
    {
        return $party instanceof Dealer ? $party->business_name : (string) $party?->user?->name;
    }

    /** È l'invito di chi lo sta guardando (e non di qualcuno che sta sotto di lui). */
    public function isFor(User $user): bool
    {
        return $this->party()?->user_id !== null && $this->party()->user_id === $user->id;
    }

    /** Ultimo invito inviato a questa persona e non ancora aperto. */
    public static function unread(Dealer|Agent|AreaHead $party): ?self
    {
        return static::query()->where(self::keyFor($party), $party->id)->whereNull('viewed_at')->orderByDesc('month')->first();
    }

    public function sender(): BelongsTo
    {
        return $this->belongsTo(User::class, 'sent_by');
    }

    /** Inviti che l'utente può vedere: i propri e quelli di chi sta sotto di lui. */
    public function scopeVisibleTo(Builder $query, User $user): Builder
    {
        return $query->where(fn (Builder $q) => $q->whereIn('dealer_id', Dealer::query()->visibleTo($user)->select('id'))
            ->orWhereIn('agent_id', Agent::query()->visibleTo($user)->select('id'))
            ->orWhereIn('area_head_id', AreaHead::query()->visibleTo($user)->select('id')));
    }

    /** Il documento salvato, pronto per la pagina e per gli export (il mese torna una data). */
    public function document(): array
    {
        $data = $this->payload;
        $data['month'] = Carbon::createFromFormat('Y-m-d', $data['month'])->startOfDay();
        $data['issued_at'] = $this->sent_at;

        return $data;
    }

    /** Documento serializzabile da salvare nel payload. */
    public static function payloadFrom(array $document): array
    {
        $document['month'] = $document['month']->toDateString();
        unset($document['optima'], $document['preview'], $document['sent'], $document['issued_at']);

        return $document;
    }

    /** Email a cui mandare l'invito: quella dell'anagrafica, altrimenti quella dell'accesso al portale. */
    public static function emailFor(Dealer|Agent|AreaHead $party): ?string
    {
        return ($party instanceof Dealer ? $party->email : null) ?: $party->user?->email;
    }

    /** Cellulare per WhatsApp in formato internazionale senza "+" (wa.me lo vuole così), o null se manca o non è valido. */
    public static function whatsappNumber(Dealer|Agent|AreaHead $party): ?string
    {
        foreach ($party instanceof Dealer ? [$party->legal_rep_mobile, $party->phone] : [$party->phone] as $raw) {
            $digits = preg_replace('/\D+/', '', (string) $raw);
            if (str_starts_with($digits, '00')) {
                $digits = substr($digits, 2);
            }
            if (str_starts_with($digits, '3') && strlen($digits) >= 9 && strlen($digits) <= 10) {
                $digits = '39'.$digits; // cellulare italiano senza prefisso
            }
            if (strlen($digits) >= 11 && strlen($digits) <= 15) {
                return $digits;
            }
        }

        return null;
    }

    /** Link wa.me con il messaggio già scritto: si apre WhatsApp (app o Web) e basta premere Invia. */
    public function whatsappUrl(): ?string
    {
        $number = $this->whatsapp_to ?: self::whatsappNumber($this->party());
        if (! $number) {
            return null;
        }
        $text = 'Buongiorno '.$this->partyName().', è disponibile l\'invito a fatturare di '
            .$this->month->translatedFormat('F Y').' (rif. '.$this->reference.'): imponibile '.ProductionReport::eur($this->taxable_cents)
            .', netto da pagare '.ProductionReport::eur($this->net_cents).'. Lo trovi nella tua area riservata: '
            .route('billing-invites.show', $this).' — Effepi Telefonia';

        return 'https://wa.me/'.$number.'?text='.rawurlencode($text);
    }
}
