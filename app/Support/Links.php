<?php

namespace App\Support;

/** Indirizzi che dipendono dalla configurazione. */
class Links
{
    /** Comparatore bollette: l'indirizzo scritto nel .env (EFFEPI_LINK_COMPARATORE) o, se manca, quello ospitato dal portale. */
    public static function comparatore(): string
    {
        $url = trim((string) config('effepi.links.comparatore'));

        return in_array($url, ['', '#'], true) ? route('tools.comparatore') : $url;
    }

    /** Numero per i link tel: e wa.me (solo cifre, con il prefisso 39 se manca). */
    public static function phoneDigits(?string $phone): ?string
    {
        $raw = trim((string) $phone);
        $digits = preg_replace('/\D/', '', $raw);
        if (strlen($digits) < 6) {
            return null;
        }
        if (str_starts_with($raw, '+')) {
            return $digits;
        }
        if (str_starts_with($digits, '00')) {
            return substr($digits, 2);
        }

        return strlen($digits) > 10 && str_starts_with($digits, '39') ? $digits : '39'.$digits;
    }
}
