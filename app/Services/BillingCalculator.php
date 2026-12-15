<?php

namespace App\Services;

/**
 * Importi di un invito a fatturare in base al regime (Panoramica.docx, 11/12/2026; modello: invito Optima ai dealer).
 * - ordinario ("standard"): imponibile + IVA 22%;
 * - ritenuta ridotta: imponibile + IVA, a detrarre la ritenuta del 23% sul 20% dell'imponibile;
 * - forfettario: solo imponibile.
 * Importi in centesimi.
 */
class BillingCalculator
{
    public const VAT_PERCENT = 22;

    /** Ritenuta d'acconto 23% sul 20% dell'imponibile = 4,6% dell'imponibile. */
    public const WITHHOLDING_RATE = 23;

    public const WITHHOLDING_BASE = 20;

    /**
     * @return array{taxable: int, vat: int, document_total: int, withholding: int, net: int}
     */
    public static function invoice(int $taxableCents, ?string $regime): array
    {
        $vat = $regime === 'forfettario' ? 0 : (int) round($taxableCents * self::VAT_PERCENT / 100);
        $withholding = $regime === 'ritenuta_ridotta'
            ? (int) round($taxableCents * self::WITHHOLDING_BASE / 100 * self::WITHHOLDING_RATE / 100)
            : 0;
        $total = $taxableCents + $vat;

        return ['taxable' => $taxableCents, 'vat' => $vat, 'document_total' => $total, 'withholding' => $withholding, 'net' => $total - $withholding];
    }
}
