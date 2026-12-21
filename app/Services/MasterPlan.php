<?php

namespace App\Services;

use App\Models\Setting;
use Illuminate\Support\Carbon;

/**
 * Piano compensi del Master (Effepi, canale negozio): quanto Optima riconosce a Effepi per ogni pezzo della rete,
 * a tre fasce secondo il raggiungimento del target totale del Master (file "PIANO COMPENSI EFFEPI MASTER.xlsx",
 * caricato da Laura il 21/12/2026). Importi in euro nel piano, in centesimi nei calcoli.
 *
 * Il piano si salva in settings (chiave master_plan) come elenco di versioni, ognuna valida dal suo mese:
 * i mesi passati restano calcolati con la versione di allora. Nessuna tabella nuova.
 */
class MasterPlan
{
    public const SETTING = 'master_plan';

    /** Voci del piano: chiave => [etichetta, linea del target del Master su cui si misura la fascia]. */
    public const ITEMS = [
        'energy' => ['Energy (luce e gas)', 'luce_gas'],
        'fibra' => ['Fibra', 'fibra'],
        'sim_495_na' => ['SIM 4,95 nuova attivazione', 'sim'],
        'sim_495_mnp' => ['SIM 4,95 MNP', 'sim'],
        'sim_695_na' => ['SIM 6,95 nuova attivazione', 'sim'],
        'sim_695_mnp' => ['SIM 6,95 MNP', 'sim'],
    ];

    /** Fasce: chiave => etichetta. "none" vale sotto la prima soglia e quando il target del mese non c'è. */
    public const BANDS = ['none' => 'Senza target', 'base' => 'Target 100%', 'top' => 'Target 135%'];

    public const DEFAULTS = [
        'valid_from' => '2026-01',
        'thresholds' => ['base' => 100, 'top' => 135], // % del target del Master da cui scatta la fascia
        // € a pezzo per fascia (none, base, top), dal file del 21/12/2026.
        'rates' => [
            'energy' => [100, 120, 135],
            'fibra' => [130, 160, 170],
            'sim_495_na' => [10, 20, 20],
            'sim_495_mnp' => [28, 38, 48],
            'sim_695_na' => [11, 21, 21],
            'sim_695_mnp' => [34, 44, 53],
        ],
        // Ipotesi del file per le stime (non cambiano il calcolo dei pezzi già attivi).
        'import_rate' => 85,    // % dei contratti inseriti (in lavorazione) che si prevede vengano importati/attivati
        'sim_na_share' => 30,   // % SIM nuova attivazione sul totale SIM (il resto MNP), per stimare il valore del target
        'sim_695_share' => 40,  // % SIM 6,95 sul totale SIM (il resto 4,95)
        'churn_min' => 4,       // "TGT CHURN MIN. 4%": riportato dal file, non ancora usato nel calcolo (da chiarire)
        'sim_695_codes' => ['SMOB_5G_DE_0926'],
    ];

    /** Tutte le versioni salvate, dalla più vecchia. Senza versioni salvate vale il piano del file. */
    public static function versions(): array
    {
        $saved = json_decode((string) Setting::get(self::SETTING, ''), true);
        $versions = is_array($saved) && $saved !== [] ? $saved : [self::DEFAULTS];
        $versions = array_map(fn ($v) => self::normalize($v), $versions);
        usort($versions, fn ($a, $b) => strcmp($a['valid_from'], $b['valid_from']));

        return $versions;
    }

    /** Versione che vale nel mese dato: l'ultima con "dal mese" <= mese (o la prima, per i mesi precedenti). */
    public static function forMonth(Carbon $month): array
    {
        $key = $month->format('Y-m');
        $versions = self::versions();
        $hit = $versions[0];
        foreach ($versions as $v) {
            if ($v['valid_from'] <= $key) {
                $hit = $v;
            }
        }

        return $hit;
    }

    /** Salva una versione: se ce n'è già una dallo stesso mese la sostituisce. */
    public static function save(array $version, ?int $userId = null): void
    {
        $version = self::normalize($version);
        $version['updated_by'] = $userId;
        $version['updated_at'] = now()->toDateTimeString();
        $saved = json_decode((string) Setting::get(self::SETTING, ''), true);
        // Alla prima modifica si conserva il piano del file per i mesi precedenti.
        $versions = is_array($saved) && $saved !== [] ? $saved : [self::DEFAULTS];
        $versions = array_values(array_filter($versions, fn ($v) => ($v['valid_from'] ?? null) !== $version['valid_from']));
        $versions[] = $version;
        usort($versions, fn ($a, $b) => strcmp($a['valid_from'], $b['valid_from']));
        Setting::put(self::SETTING, json_encode($versions, JSON_UNESCAPED_UNICODE));
    }

    /** Elimina la versione che parte dal mese dato (se ne resta almeno un'altra, o si torna al piano del file). */
    public static function delete(string $validFrom): void
    {
        $saved = json_decode((string) Setting::get(self::SETTING, ''), true);
        $versions = array_values(array_filter(is_array($saved) ? $saved : [], fn ($v) => ($v['valid_from'] ?? null) !== $validFrom));
        Setting::put(self::SETTING, json_encode($versions, JSON_UNESCAPED_UNICODE));
    }

    /** Fascia per una percentuale di raggiungimento (null = target non assegnato). */
    public static function band(array $plan, ?float $percent): string
    {
        if ($percent === null) {
            return 'none';
        }
        if ($percent + 1e-9 >= $plan['thresholds']['top']) {
            return 'top';
        }

        return $percent + 1e-9 >= $plan['thresholds']['base'] ? 'base' : 'none';
    }

    /** € a pezzo (in centesimi) di una voce in una fascia. */
    public static function rate(array $plan, string $item, string $band): int
    {
        $i = array_search($band, array_keys(self::BANDS), true);

        return (int) round(((float) ($plan['rates'][$item][$i] ?? 0)) * 100);
    }

    private static function normalize(array $v): array
    {
        $d = self::DEFAULTS;
        $out = [
            'valid_from' => preg_match('/^\d{4}-\d{2}$/', (string) ($v['valid_from'] ?? '')) ? $v['valid_from'] : $d['valid_from'],
            'thresholds' => [
                'base' => (float) ($v['thresholds']['base'] ?? $d['thresholds']['base']),
                'top' => (float) ($v['thresholds']['top'] ?? $d['thresholds']['top']),
            ],
            'rates' => [],
            'note' => (string) ($v['note'] ?? ''),
            'updated_by' => $v['updated_by'] ?? null,
            'updated_at' => $v['updated_at'] ?? null,
        ];
        foreach (self::ITEMS as $k => $_) {
            $r = array_values((array) ($v['rates'][$k] ?? $d['rates'][$k]));
            $out['rates'][$k] = array_map(fn ($x) => round((float) $x, 2), array_pad(array_slice($r, 0, 3), 3, 0));
        }
        foreach (['import_rate', 'sim_na_share', 'sim_695_share', 'churn_min'] as $k) {
            $out[$k] = (float) ($v[$k] ?? $d[$k]);
        }
        $codes = array_values(array_filter(array_map(fn ($c) => strtoupper(trim((string) $c)), (array) ($v['sim_695_codes'] ?? $d['sim_695_codes']))));
        $out['sim_695_codes'] = $codes ?: $d['sim_695_codes'];

        return $out;
    }
}
