<?php

namespace App\Support;

/** IBAN italiano: 27 caratteri e codice di controllo (modulo 97). */
class Iban
{
    public static function clean(?string $value): string
    {
        return strtoupper(preg_replace('/\s+/', '', (string) $value));
    }

    public static function valid(?string $value): bool
    {
        $iban = self::clean($value);
        if (! preg_match('/^IT\d{2}[A-Z]\d{10}[A-Z0-9]{12}$/', $iban)) {
            return false;
        }
        $rest = 0;
        foreach (str_split(substr($iban, 4).substr($iban, 0, 4)) as $char) {
            foreach (str_split(ctype_digit($char) ? $char : (string) (ord($char) - 55)) as $digit) {
                $rest = ($rest * 10 + (int) $digit) % 97;
            }
        }

        return $rest === 1;
    }
}
