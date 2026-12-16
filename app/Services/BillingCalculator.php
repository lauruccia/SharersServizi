<?php

namespace App\Services;

/**
 * Importi di un invito a fatturare in base al regime (Panoramica.docx, 11/12/2026; modello: invito Optima ai dealer).
 * - ordinario ("standard"): imponibile + IVA 22%, nessuna ritenuta (per esempio le società di capitali);
 * - ritenuta ridotta: imponibile + IVA, a detrarre la ritenuta del 23% sul 20% dell'imponibile (chi si avvale di dipendenti o terzi);
 * - ritenuta ordinaria (16/12/2026): imponibile + IVA, a detrarre la ritenuta del 23% sul 50% dell'imponibile;
 * - forfettario: solo imponibile, senza IVA né ritenuta.
 * Importi in centesimi.
 */
class BillingCalculator
{
    public const VAT_PERCENT = 22;

    /** Aliquota della ritenuta d'acconto sulle provvigioni (art. 25-bis DPR 600/1973). */
    public const WITHHOLDING_RATE = 23;

    /** Base della ritenuta ridotta: 20% dell'imponibile (23% sul 20% = 4,6%). */
    public const WITHHOLDING_BASE = 20;

    /** Base della ritenuta ordinaria: 50% dell'imponibile (23% sul 50% = 11,5%). */
    public const WITHHOLDING_BASE_ORDINARY = 50;

    /** Marca da bollo sulle fatture senza IVA (forfettario) oltre 77,47 €. */
    public const STAMP_CENTS = 200;

    public const STAMP_THRESHOLD_CENTS = 7747;

    /** Regimi con etichetta breve: le stesse chiavi stanno nell'anagrafica di dealer e agenti. */
    public const REGIMES = [
        'standard' => 'Ordinario (imponibile + IVA, senza ritenuta)',
        'ritenuta_ridotta' => 'Ritenuta d\'acconto 23% sul 20%',
        'ritenuta_ordinaria' => 'Ritenuta d\'acconto 23% sul 50%',
        'forfettario' => 'Forfettario (solo imponibile)',
    ];

    /**
     * @return array{taxable: int, vat: int, document_total: int, withholding: int, net: int}
     */
    public static function invoice(int $taxableCents, ?string $regime): array
    {
        $vat = $regime === 'forfettario' ? 0 : (int) round($taxableCents * self::VAT_PERCENT / 100);
        $base = self::withholdingBase($regime);
        $withholding = $base ? (int) round($taxableCents * $base / 100 * self::WITHHOLDING_RATE / 100) : 0;
        $total = $taxableCents + $vat;

        return ['taxable' => $taxableCents, 'vat' => $vat, 'document_total' => $total, 'withholding' => $withholding, 'net' => $total - $withholding];
    }

    /** Percentuale dell'imponibile su cui si calcola la ritenuta (0 = nessuna ritenuta). */
    public static function withholdingBase(?string $regime): int
    {
        return match ($regime) {
            'ritenuta_ridotta' => self::WITHHOLDING_BASE,
            'ritenuta_ordinaria' => self::WITHHOLDING_BASE_ORDINARY,
            default => 0,
        };
    }

    /** Etichetta della ritenuta per il documento, per esempio "Ritenuta d'acconto 23% sul 20%". */
    public static function withholdingLabel(?string $regime): string
    {
        return 'Ritenuta d\'acconto '.self::WITHHOLDING_RATE.'% sul '.self::withholdingBase($regime).'%';
    }

    /**
     * Diciture da riportare nella fattura che il dealer (o l'agente) emette, secondo il suo regime.
     *
     * @return array<int, string>
     */
    public static function invoiceNotes(?string $regime, int $taxableCents): array
    {
        return match ($regime) {
            'forfettario' => array_values(array_filter([
                'Operazione senza applicazione dell\'IVA, effettuata ai sensi dell\'art. 1, commi da 54 a 89, della Legge n. 190/2014 (regime forfettario).',
                'Compenso non soggetto a ritenuta d\'acconto ai sensi dell\'art. 1, comma 67, della Legge n. 190/2014.',
                $taxableCents > self::STAMP_THRESHOLD_CENTS ? 'Imponibile oltre 77,47 €: sulla fattura va applicata la marca da bollo da 2,00 €.' : null,
            ])),
            'ritenuta_ridotta' => ['Ritenuta d\'acconto nella misura ridotta: aliquota 23% sul 20% dell\'imponibile (art. 25-bis, comma 2, DPR 600/1973), perché vi avvalete in via continuativa di dipendenti o terzi.'],
            'ritenuta_ordinaria' => ['Ritenuta d\'acconto: aliquota 23% sul 50% dell\'imponibile (art. 25-bis DPR 600/1973).'],
            'standard' => ['Fattura in regime IVA ordinario, senza ritenuta d\'acconto.'],
            default => ['Regime fiscale non indicato in anagrafica: l\'invito è calcolato come regime IVA ordinario senza ritenuta. Se il vostro regime è diverso, contattate il back office prima di emettere la fattura.'],
        };
    }
}
