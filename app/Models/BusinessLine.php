<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Support\Str;

/** Linea di business aggiunta dal back office, oltre alle tre fisse di Dealer::BUSINESS_LINES. Nei moduli e nei filtri la sua chiave è "altra-{id}". */
class BusinessLine extends Model
{
    private const PREFIX = 'altra-';

    protected $guarded = [];

    public function dealers(): BelongsToMany
    {
        return $this->belongsToMany(Dealer::class);
    }

    public function key(): string
    {
        return self::PREFIX.$this->id;
    }

    /** Id della linea dalla chiave; null se è una delle linee fisse. */
    public static function idFromKey(string $key): ?int
    {
        return preg_match('/^'.self::PREFIX.'(\d+)$/', $key, $m) ? (int) $m[1] : null;
    }

    /** @return array<string, string> linee da spuntare: le tre fisse e quelle aggiunte, chiave => nome */
    public static function options(): array
    {
        return Dealer::BUSINESS_LINES + self::query()->orderBy('name')->get()->mapWithKeys(fn (self $l) => [$l->key() => $l->name])->all();
    }

    /** Chiave della linea con questo nome, creata se non c'è: "optima" scritto a mano resta la linea Optima. */
    public static function keyForName(string $name): string
    {
        $name = trim(preg_replace('/\s+/u', ' ', $name));
        $found = self::findKey($name);

        return $found ?? self::query()->create(['name' => $name])->key();
    }

    /** Linea già esistente con lo stesso nome, senza badare a maiuscole e accenti (come fa l'indice unico di MySQL). */
    public static function findKey(string $name): ?string
    {
        $key = collect(self::options())->search(fn (string $label) => Str::lower(Str::ascii($label)) === Str::lower(Str::ascii(trim($name))));

        return $key === false ? null : $key;
    }
}
