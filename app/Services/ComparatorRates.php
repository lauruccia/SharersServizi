<?php

namespace App\Services;

use App\Models\Setting;
use Illuminate\Support\Carbon;

/**
 * Prezzi del comparatore bollette (30/12/2026): PUN e PSV mese per mese e tariffe delle offerte. Li aggiorna il back office da
 * *Vendite → Prezzi del comparatore*; finché non salva nulla valgono i numeri del file del cliente (novembre 2026).
 */
class ComparatorRates
{
    private const KEY = 'comparator_rates';

    /** Mesi proposti nel comparatore, dal più recente. */
    private const MONTHS = 24;

    public const INDEXES = [
        'pun' => ['PUN', '€/kWh', 0.01, 1.5],
        'psv' => ['PSV', '€/Smc', 0.05, 5],
    ];

    /** Gruppo => [chiave => [etichetta, unità, valore del file del cliente]]. */
    public const FIELDS = [
        'Privati: luce' => [
            'priv_luce_var_spread' => ['Luce Variabile: spread sul PUN', '€/kWh', 0.0803],
            'priv_luce_var_qf' => ['Luce Variabile: quota fissa', '€/mese', 9],
            'priv_luce_mista_spread' => ['Luce Mista: spread sulla metà a PUN', '€/kWh', 0.066],
            'priv_luce_mista_fix' => ['Luce Mista: prezzo della metà fissa', '€/kWh', 0.23],
            'priv_luce_mista_qf' => ['Luce Mista: quota fissa', '€/mese', 9],
            'priv_luce_fissa_fix' => ['Luce Fissa: prezzo', '€/kWh', 0.23],
            'priv_luce_fissa_qf' => ['Luce Fissa: quota fissa', '€/mese', 9],
            'fissa_months' => ['Luce Fissa: durata del vincolo', 'mesi', 24],
            'fissa_penalty' => ['Luce Fissa: costo del recesso per ogni mese residuo', '€', 10],
        ],
        'Privati: gas' => [
            'priv_gas_spread' => ['Spread sul PSV', '€/Smc', 0.20],
            'priv_gas_qf' => ['Quota fissa', '€/mese', 8.7],
        ],
        'Business: luce e gas' => [
            'biz_luce_spread' => ['Luce: spread sul PUN', '€/kWh', 0.0275],
            'biz_luce_ccv' => ['Luce: CCV', '€/kWh', 0.044],
            'biz_luce_qf' => ['Luce: quota fissa (CCF)', '€/mese', 17.9],
            'biz_gas_spread' => ['Gas: spread sul PSV', '€/Smc', 0.20],
            'biz_gas_qf' => ['Gas: quota fissa (CCF)', '€/mese', 20],
        ],
        'Condomini: luce e gas' => [
            'cond_luce_spread' => ['Luce: spread sul PUN', '€/kWh', 0.0165],
            'cond_luce_ccv' => ['Luce: CCV', '€/kWh', 0.0275],
            'cond_luce_contrib' => ['Luce: contributo integrativo', '€/kWh', 0.0055],
            'cond_luce_qf' => ['Luce: quota fissa (CCF)', '€/mese', 15],
            'cond_gas_spread' => ['Gas: spread sul PSV', '€/Smc', 0.12],
            'cond_gas_ccv' => ['Gas: CCV', '€/Smc', 0.25],
            'cond_gas_qf' => ['Gas: quota fissa (CCF)', '€/mese', 18.5],
            'cond_activation' => ['Costo di attivazione (solo indicato)', '€', 60],
            'cond_installments' => ['Rate massime del costo di attivazione', 'rate', 6],
        ],
        'Fibra e SIM' => [
            'priv_fibra_y1' => ['Fibra privati: primi 12 mesi', '€/mese', 19.90],
            'priv_fibra_y2' => ['Fibra privati: dal 13° mese', '€/mese', 9.90],
            'biz_fibra_y1' => ['Fibra business: primi 12 mesi', '€/mese', 22.90],
            'biz_fibra_y2' => ['Fibra business: dal 13° mese', '€/mese', 0],
            'sim_value' => ['Valore di una SIM omaggio se il canone attuale non è inserito', '€/mese', 10],
        ],
        'Servizi a valore aggiunto (solo indicati)' => [
            'vas_h24' => ['Assistenza H24', '€/mese', 6.99],
            'vas_legal' => ['Consulenza Legale', '€/mese', 4.99],
            'vas_doctor' => ['Videoconsulto Medico', '€/mese', 2.99],
            'vas_vet' => ['Videoconsulto Veterinario', '€/mese', 3.99],
            'vas_promo_months' => ['Mesi gratis di Assistenza H24 e Consulenza Legale', 'mesi', 3],
        ],
        'Deposito cauzionale' => [
            'dep_luce_bonus' => ['Luce, titolare di Bonus Sociale', '€ per kW', 5.2],
            'dep_luce_home' => ['Luce, uso domestico', '€ per kW', 11.5],
            'dep_luce_other' => ['Luce, uso non domestico fino a 16,5 kW', '€ per kW', 15.5],
            'dep_gas_500' => ['Gas, fino a 500 Smc', '€', 30],
            'dep_gas_1500' => ['Gas, da 500 a 1.500 Smc', '€', 90],
            'dep_gas_2500' => ['Gas, da 1.500 a 2.500 Smc', '€', 150],
            'dep_gas_5000' => ['Gas, da 2.500 a 5.000 Smc', '€', 300],
        ],
    ];

    /** Valori interi (mesi, rate). */
    public const INTEGERS = ['fissa_months', 'cond_installments', 'vas_promo_months'];

    private const CLIENT_VALID_FROM = '2026-12-09';

    private const CLIENT_PUN = [0.13266, 0.11441, 0.14340, 0.11947, 0.11935, 0.132505, 0.15704, 0.18000, 0.20754, 0.22600, 0.24885];

    private const CLIENT_PSV = [0.404227, 0.377233, 0.558338, 0.493117, 0.502398, 0.505178, 0.606917, 0.686889, 0.843639, 0.945843, 0.964699];

    /** @return array{valid_from: string, updated_at: ?string, pun: array<string, float>, psv: array<string, float>, values: array<string, float|int>} */
    public static function current(): array
    {
        $saved = json_decode((string) Setting::get(self::KEY, ''), true) ?: [];
        $months = fn (array $list) => collect($list)->mapWithKeys(fn ($v, $i) => [sprintf('2026-%02d', $i + 1) => $v])->all();
        $defaults = collect(self::FIELDS)->collapse()->map(fn ($f) => $f[2])->all();
        $rates = [
            'valid_from' => $saved['valid_from'] ?? self::CLIENT_VALID_FROM,
            'updated_at' => $saved['updated_at'] ?? null,
            'pun' => $saved['pun'] ?? $months(self::CLIENT_PUN),
            'psv' => $saved['psv'] ?? $months(self::CLIENT_PSV),
            'values' => array_merge($defaults, array_intersect_key($saved['values'] ?? [], $defaults)),
        ];
        ksort($rates['pun']);
        ksort($rates['psv']);

        return $rates;
    }

    /** @param array<string, mixed> $changes parti da sostituire: valid_from, pun, psv, values */
    public static function save(array $changes): void
    {
        Setting::put(self::KEY, json_encode(['updated_at' => now()->toIso8601String()] + $changes + self::current()));
    }

    /** Dati per il comparatore nel browser: solo gli ultimi mesi. */
    public static function forBrowser(): array
    {
        $rates = self::current();

        return ['pun' => array_slice($rates['pun'], -self::MONTHS, null, true), 'psv' => array_slice($rates['psv'], -self::MONTHS, null, true), 'values' => $rates['values']];
    }

    /** Il mese scorso è senza PUN o PSV: il back office deve aggiornarli. */
    public static function outdated(): bool
    {
        $rates = self::current();
        $last = now()->startOfMonth()->subMonth()->format('Y-m');

        return ! isset($rates['pun'][$last], $rates['psv'][$last]);
    }

    /** Ultimo mese con tutti e due gli indici, per esteso. */
    public static function updatedTo(array $rates): string
    {
        $both = array_keys(array_intersect_key($rates['pun'], $rates['psv']));

        return $both ? self::monthLabel(end($both)) : '—';
    }

    public static function monthLabel(string $ym): string
    {
        return Carbon::createFromFormat('Y-m-d', $ym.'-01')->translatedFormat('F Y');
    }

    /** Numero scritto all'italiana, senza zeri inutili: 0,0803 · 9 · 19,9. */
    public static function plain(float|int $v, int $min = 0): string
    {
        $s = rtrim(number_format((float) $v, 6, ',', '.'), '0');
        [$int, $dec] = explode(',', $s) + [1 => ''];
        $dec = str_pad($dec, $min, '0');

        return $dec === '' ? $int : $int.','.$dec;
    }
}
