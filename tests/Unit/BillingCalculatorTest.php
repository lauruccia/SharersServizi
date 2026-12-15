<?php

namespace Tests\Unit;

use App\Services\BillingCalculator;
use PHPUnit\Framework\TestCase;

class BillingCalculatorTest extends TestCase
{
    public function test_reduced_withholding_matches_the_optima_invitation(): void
    {
        // Invito Optima a "4 Tacche" di ottobre 2026: imponibile 1.065, IVA 234,30, RA 23% su 20% = 48,99.
        $r = BillingCalculator::invoice(106500, 'ritenuta_ridotta');
        $this->assertSame(23430, $r['vat']);
        $this->assertSame(129930, $r['document_total']);
        $this->assertSame(4899, $r['withholding']);
        $this->assertSame(129930 - 4899, $r['net']);
    }

    public function test_ordinary_and_flat_rate(): void
    {
        $this->assertSame(['taxable' => 10000, 'vat' => 2200, 'document_total' => 12200, 'withholding' => 0, 'net' => 12200], BillingCalculator::invoice(10000, 'standard'));
        $this->assertSame(['taxable' => 10000, 'vat' => 0, 'document_total' => 10000, 'withholding' => 0, 'net' => 10000], BillingCalculator::invoice(10000, 'forfettario'));
    }
}
