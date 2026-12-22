<?php

namespace App\Support;

use Illuminate\Support\Str;

/**
 * Regioni italiane, scritte sempre nello stesso modo. Le schede della Rete la scelgono da questo elenco; i valori scritti
 * a mano in passato ("lazio", "LAZIO ", "Emilia Romagna") si riconoscono con normalize().
 * L'elenco del modulo pubblico (regioni in cui Effepi cerca dealer) resta config('effepi.regions').
 */
class Region
{
    public const ALL = [
        'Abruzzo', 'Basilicata', 'Calabria', 'Campania', 'Emilia-Romagna', 'Friuli-Venezia Giulia', 'Lazio', 'Liguria', 'Lombardia', 'Marche',
        'Molise', 'Piemonte', 'Puglia', 'Sardegna', 'Sicilia', 'Toscana', 'Trentino-Alto Adige', 'Umbria', 'Valle d\'Aosta', 'Veneto',
    ];

    /** Il nome corretto della regione, o null se non è una regione. */
    public static function normalize(?string $value): ?string
    {
        $key = self::key((string) $value);

        return $key === '' ? null : collect(self::ALL)->first(fn (string $r) => self::key($r) === $key);
    }

    /** Per salvare: il nome corretto se si riconosce, altrimenti il testo com'era (null se vuoto). */
    public static function clean(?string $value): ?string
    {
        return self::normalize($value) ?? (trim((string) $value) !== '' ? trim((string) $value) : null);
    }

    private static function key(string $value): string
    {
        return preg_replace('/[^a-z]/', '', Str::lower(Str::ascii($value)));
    }
}
