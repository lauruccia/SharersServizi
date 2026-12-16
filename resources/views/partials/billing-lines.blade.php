{{-- Imponibile → IVA, ritenuta e netto secondo il regime di fatturazione. Riceve $taxable (centesimi) e $regime. --}}
@php
    $eurB = fn (int $c) => \App\Services\ProductionReport::eur($c);
    $bill = \App\Services\BillingCalculator::invoice((int) $taxable, $regime ?? null);
@endphp
<div class="ef-order-line"><span>Regime di fatturazione</span><strong>{{ \App\Models\Agent::BILLING_REGIMES[$regime ?? ''] ?? 'da indicare (calcolato come ordinario)' }}</strong></div>
<div class="ef-order-line"><span>IVA 22%</span><strong>{{ ($regime ?? null) === 'forfettario' ? 'non dovuta' : $eurB($bill['vat']) }}</strong></div>
@if ($bill['withholding'])
<div class="ef-order-line"><span>{{ \App\Services\BillingCalculator::withholdingLabel($regime) }}</span><strong>− {{ $eurB($bill['withholding']) }}</strong></div>
@endif
<div class="ef-order-line"><span>Netto da pagare</span><strong>{{ $eurB($bill['net']) }}</strong></div>
