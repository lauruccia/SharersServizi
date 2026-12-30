<?php

namespace App\Models;

use App\Services\BillComparator;
use App\Support\Links;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Confronto salvato dal comparatore bollette. `inputs` sono i dati scritti nel modulo, `result` il risultato con i prezzi di quel giorno
 * (non cambia se poi i prezzi si aggiornano). Nome e telefono del cliente sono facoltativi.
 */
class BillComparison extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return ['inputs' => 'array', 'result' => 'array', 'year_saving' => 'decimal:2'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function dealer(): BelongsTo
    {
        return $this->belongsTo(Dealer::class);
    }

    public function contractRequest(): BelongsTo
    {
        return $this->belongsTo(ContractRequest::class);
    }

    /** Ognuno vede i suoi e quelli di chi sta sotto; il dealer anche quelli che l'agente ha preparato per lui. */
    public function scopeVisibleTo(Builder $query, User $user): Builder
    {
        if ($user->isBackOffice()) {
            return $query;
        }

        return $query->where(function (Builder $q) use ($user) {
            $q->where('user_id', $user->id)->orWhereIn('dealer_id', Dealer::query()->visibleTo($user)->select('id'));
            if ($user->role === User::ROLE_AREA_HEAD) {
                $q->orWhereIn('agent_id', Agent::query()->visibleTo($user)->select('id'));
            }
        });
    }

    /** Il telefono del cliente lo vedono chi ha fatto il confronto, il dealer e il back office. */
    public function showsPhoneTo(User $user): bool
    {
        return $user->isBackOffice() || $this->user_id === $user->id || ($this->dealer_id && $this->dealer_id === $user->dealer?->id);
    }

    public function canBeDeletedBy(User $user): bool
    {
        return $this->showsPhoneTo($user);
    }

    public function segmentLabel(): string
    {
        return BillComparator::SEGMENTS[$this->segment] ?? $this->segment;
    }

    public function title(): string
    {
        return $this->customer_name ?: 'Confronto n. '.$this->id;
    }

    /** Chi firma il confronto per il cliente: il negozio o, se non c'è, chi l'ha fatto. */
    public function sender(): string
    {
        return $this->dealer?->business_name ?? $this->user?->name ?? 'Effepi Telefonia';
    }

    /** @return list<string> servizi confrontati: luce, gas, sim, fibra */
    public function services(): array
    {
        return $this->result['services'] ?? [];
    }

    public function servicesLabel(): string
    {
        return collect($this->services())->map(fn ($s) => ContractRequest::SERVICES[$s] ?? $s)->implode(' + ');
    }

    public static function euro(?float $v): string
    {
        if ($v === null) {
            return '—';
        }
        // Arrotonda sulle cifre scritte del numero, come fa il browser: number_format sul mezzo centesimo a volte dà un centesimo diverso.
        $text = var_export(abs($v), true);
        [$int, $dec] = explode('.', str_contains($text, 'E') ? sprintf('%.6F', abs($v)) : $text) + [1 => ''];
        $dec = str_pad($dec, 3, '0');
        $cents = (int) ($int.substr($dec, 0, 2)) + ($dec[2] >= '5' ? 1 : 0);

        return ($v < 0 && $cents > 0 ? '−' : '').number_format($cents / 100, 2, ',', '.').' €';
    }

    /** Link wa.me con il riepilogo già scritto; senza telefono WhatsApp chiede a chi mandarlo. */
    public function whatsappUrl(User $user): string
    {
        $r = $this->result;
        $lines = ['Ciao'.($this->customer_name ? ' '.$this->customer_name : '').', ecco il confronto delle tue bollette con le nostre offerte.', ''];
        foreach ($r['rows'] as $row) {
            $lines[] = '• '.$row['title'].($row['label'] ? ' ('.$row['label'].')' : '').($row['offer'] ? ', offerta '.$row['offer'] : '').': '
                .($row['current'] !== null ? 'oggi '.self::euro($row['current']).' al mese, con noi ' : '').self::euro($row['new']).($row['current'] === null ? ' al mese' : '')
                .($row['note'] ? ' ('.$row['note'].')' : '');
        }
        if ($r['month'] !== null) {
            $lines[] = '';
            $lines[] = $r['month'] >= 0
                ? '*Risparmio stimato: '.self::euro($r['month']).' al mese, '.self::euro($r['year']).' all\'anno*'
                : 'Differenza stimata: '.self::euro(-$r['month']).' in più al mese';
        }
        array_push($lines, '', 'È una stima IVA esclusa: per luce e gas riguarda materia energia e quota fissa, non il totale della bolletta. Non è una proposta contrattuale.', '', $this->sender());
        $phone = $this->showsPhoneTo($user) ? Links::phoneDigits($this->customer_phone) : null;

        return 'https://wa.me/'.$phone.'?text='.rawurlencode(implode("\n", $lines));
    }
}
