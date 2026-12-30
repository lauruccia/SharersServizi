<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

class Promo extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return ['starts_at' => 'datetime', 'ends_at' => 'datetime', 'price' => 'decimal:2', 'audience' => 'array'];
    }

    /** Solo le offerte in corso: alla scadenza spariscono da sole, senza bisogno di cron. */
    public function scopeActive(Builder $query): Builder
    {
        return $query->where('starts_at', '<=', now())->where('ends_at', '>', now());
    }

    public function isActive(): bool
    {
        return $this->starts_at <= now() && $this->ends_at > now();
    }

    public function label(): string
    {
        return match (true) {
            $this->duration_hours === 168 => 'Offerta 1 settimana',
            // Più di una settimana: solo le offerte prolungate.
            $this->duration_hours > 168 => 'Offerta '.intdiv($this->duration_hours, 24).' giorni',
            default => 'Offerta '.$this->duration_hours.'h',
        };
    }

    /** Tutte le parole cercate stanno in nome, categoria o descrizione (senza badare a maiuscole e accenti). */
    public function matchesText(string $term): bool
    {
        $text = Str::lower(Str::ascii($this->name.' '.$this->category.' '.$this->description));

        return collect(preg_split('/\s+/', Str::lower(Str::ascii(trim($term))), -1, PREG_SPLIT_NO_EMPTY))->every(fn (string $w) => str_contains($text, $w));
    }

    /** Sposta in avanti la scadenza di un'offerta in corso. */
    public function extend(int $hours): void
    {
        $this->update(['ends_at' => $this->ends_at->copy()->addHours($hours), 'duration_hours' => $this->duration_hours + $hours]);
    }

    public function photoUrl(): ?string
    {
        return $this->photo_path ? asset('uploads/'.$this->photo_path) : null;
    }
}
