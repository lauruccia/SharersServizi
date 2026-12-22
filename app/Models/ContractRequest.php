<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Storage;

/**
 * Pratica inviata da un dealer ("Invio documenti per contratti", dal modulo del cliente): dati del cliente finale,
 * servizi da attivare, documenti e appuntamento della chiamata QCC. La vedono solo il dealer e il back office.
 */
class ContractRequest extends Model
{
    public const STATUSES = [
        'ricevuta' => 'Ricevuta',
        'in_lavorazione' => 'In lavorazione',
        'da_integrare' => 'Da integrare',
        'completata' => 'Completata',
        'annullata' => 'Annullata',
    ];

    /** Stati in cui il dealer può ancora aggiungere documenti. */
    public const OPEN = ['ricevuta', 'in_lavorazione', 'da_integrare'];

    public const SERVICES = ['luce' => 'Luce', 'gas' => 'Gas', 'fibra' => 'Fibra', 'sim' => 'SIM'];

    public const ENERGY_TYPES = ['Switch', 'Switch con voltura', 'Subentro', 'Prima attivazione'];

    public const SIM_TYPES = ['MNP (portabilità)', 'Nuovo numero'];

    public const VOICE_TYPES = ['Senza chiamate', 'Con chiamate incluse (+3 €)'];

    public const PAYMENTS = ['iban' => 'IBAN (addebito SDD)', 'bollettino' => 'Bollettino postale'];

    public const IDENTITY = ['carta_identita' => 'Carta d\'identità', 'passaporto' => 'Passaporto', 'patente' => 'Patente'];

    /** Tipi di documento: etichetta e nota per chi carica. */
    public const DOCUMENTS = [
        'identita' => ['Documento d\'identità', 'carta d\'identità o patente fronte e retro; passaporto: pagina con foto e dati'],
        'tessera_sanitaria' => ['Tessera sanitaria', 'fronte e retro, obbligatoria con passaporto o patente'],
        'fattura_luce' => ['Fattura luce', 'prime 3 pagine'],
        'fattura_gas' => ['Fattura gas', 'prime 4 pagine'],
        'fattura_fibra' => ['Fattura fibra', 'completa, tutte le pagine'],
        'sim_optima' => ['Foto della SIM Optima da attivare', 'con il codice seriale (ICCID) leggibile'],
        'sim_vecchia' => ['Foto della SIM da portare', 'del vecchio operatore, con il codice seriale leggibile'],
        'visura' => ['Visura camerale', 'obbligatoria per i contratti business'],
        'altro' => ['Altri documenti', 'facoltativi, o richiesti dal back office'],
    ];

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'is_business' => 'boolean', 'services' => 'array', 'iban' => 'encrypted', 'call_at' => 'datetime',
            'authorized_at' => 'datetime', 'documents_deleted_at' => 'datetime',
        ];
    }

    public function dealer(): BelongsTo
    {
        return $this->belongsTo(Dealer::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function handler(): BelongsTo
    {
        return $this->belongsTo(User::class, 'handled_by');
    }

    public function files(): HasMany
    {
        return $this->hasMany(ContractRequestFile::class);
    }

    /** Documenti necessari per una pratica. @return list<string> */
    public static function requiredDocuments(array $services, bool $business, ?string $identity, ?string $simType): array
    {
        return array_values(array_filter([
            'identita',
            in_array($identity, ['passaporto', 'patente'], true) ? 'tessera_sanitaria' : null,
            in_array('luce', $services, true) ? 'fattura_luce' : null,
            in_array('gas', $services, true) ? 'fattura_gas' : null,
            in_array('fibra', $services, true) ? 'fattura_fibra' : null,
            in_array('sim', $services, true) ? 'sim_optima' : null,
            in_array('sim', $services, true) && $simType === self::SIM_TYPES[0] ? 'sim_vecchia' : null,
            $business ? 'visura' : null,
        ]));
    }

    public function statusLabel(): string
    {
        return self::STATUSES[$this->status] ?? $this->status;
    }

    public function statusClass(): string
    {
        return match ($this->status) {
            'completata' => 'ef-badge--ok',
            'ricevuta', 'da_integrare' => 'ef-badge--warn',
            default => '',
        };
    }

    public function isOpen(): bool
    {
        return in_array($this->status, self::OPEN, true) && $this->documents_deleted_at === null;
    }

    /** "Luce (Switch), SIM (Nuovo numero)". */
    public function servicesLabel(): string
    {
        return collect($this->services)->map(fn ($type, $key) => (self::SERVICES[$key] ?? $key).($type ? ' ('.$type.')' : ''))->implode(', ');
    }

    public function visibleTo(User $user): bool
    {
        return $user->isBackOffice() || ($user->role === User::ROLE_DEALER && $user->dealer?->id === $this->dealer_id);
    }

    /** Cancella i documenti e l'IBAN del cliente: la pratica resta come storico. */
    public function purgeDocuments(): void
    {
        Storage::disk('local')->deleteDirectory('contract-requests/'.$this->id);
        $this->files()->delete();
        $this->update(['iban' => null, 'documents_deleted_at' => now()]);
    }
}
