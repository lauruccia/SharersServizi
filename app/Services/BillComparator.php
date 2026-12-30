<?php

namespace App\Services;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/**
 * Calcolo del comparatore bollette, con le formule del file del cliente (materia energia + quota fissa, IVA esclusa).
 * Il browser mostra l'anteprima (public/js/comparatore.js); quello che si salva e si stampa è ricalcolato qui.
 */
class BillComparator
{
    public const SEGMENTS = ['priv' => 'Privato', 'biz' => 'Azienda', 'cond' => 'Condominio'];

    /** Controlla i dati arrivati dal browser e tiene solo i campi previsti. */
    public static function validate(array $input): array
    {
        $amount = ['nullable', 'numeric', 'min:0', 'max:10000000'];
        $rules = [
            'seg' => ['required', 'in:'.implode(',', array_keys(self::SEGMENTS))],
            'sim.n' => ['required', 'integer', 'between:0,5'],
            'sim.fees' => ['array', 'max:5'],
            'sim.fees.*' => $amount,
            'net.mode' => ['required', 'in:m,b,n'],
            'net.type' => ['required', 'in:consumo,illimitate'],
        ];
        foreach (['c1', 'c2', 'voc', 'mod'] as $k) {
            $rules["net.$k"] = $amount;
        }
        foreach (['luce', 'gas'] as $k) {
            $rules += [
                "$k.mode" => ['required', 'in:m,b,n'],
                "$k.month" => ['required', 'date_format:Y-m'],
                "$k.pick" => ['nullable', 'in:index,mista,fissa'],
                "$k.bills" => ['required', 'array', 'min:1', 'max:5'],
                "$k.bills.*.name" => ['nullable', 'string', 'max:60'],
                "$k.bills.*.cons" => $amount, "$k.bills.*.qc" => $amount, "$k.bills.*.qf" => $amount,
            ];
        }
        $validator = Validator::make($input, $rules);
        if ($validator->fails()) {
            throw ValidationException::withMessages(['payload' => 'Alcuni importi del confronto non sono validi: controllali e salva di nuovo.']);
        }
        $data = $validator->validated();
        foreach (['luce', 'gas'] as $k) {
            $data[$k]['bills'] = array_slice(array_values($data[$k]['bills']), 0, $data['seg'] === 'cond' ? 5 : 1);
        }

        return $data;
    }

    /** @return array{seg: string, rows: list<array>, month: ?float, year: ?float, percent: int, services: list<string>} */
    public static function calculate(array $in, array $rates): array
    {
        $seg = $in['seg'];
        $v = $rates['values'];
        $rows = [];
        foreach (['luce' => 'Luce', 'gas' => 'Gas'] as $k => $title) {
            foreach ($in[$k]['bills'] as $i => $bill) {
                if ($row = self::energy($k, $title, $in, $bill, $rates)) {
                    $row['label'] = $seg === 'cond' ? 'Bolletta '.($i + 1).(($bill['name'] ?? '') !== '' ? ' · '.$bill['name'] : '') : '';
                    $rows[] = $row;
                }
            }
        }
        $keys = array_column($rows, 'key');
        $active = $keys !== [];
        $both = in_array('luce', $keys, true) && in_array('gas', $keys, true);

        $n = $seg === 'cond' ? 0 : (int) $in['sim']['n'];
        if ($n > 0) {
            $free = min($n, $seg !== 'biz' && $both ? 2 : 1);
            $fees = array_values($in['sim']['fees'] ?? []);
            $current = 0.0;
            $guessed = false;
            for ($i = 0; $i < $free; $i++) {
                $guessed = $guessed || ! isset($fees[$i]);
                $current += (float) ($fees[$i] ?? $v['sim_value']);
            }
            $note = array_filter([
                $n > $free ? ($n - $free).' SIM non omaggio, escluse' : null,
                $guessed ? 'canone non inserito: valore '.ComparatorRates::plain($v['sim_value']).' €' : null,
            ]);
            $rows[] = self::row('sim', 'SIM omaggio × '.$free, '', $current, 0.0, $active, implode(' · ', $note));
        }

        $net = $in['net'];
        if ($seg !== 'cond' && $net['mode'] !== 'n') {
            $c1 = $net['c1'] ?? null;
            $c2 = $net['c2'] ?? null;
            $extra = (float) ($net['mod'] ?? 0) + ($net['type'] === 'illimitate' ? (float) ($net['voc'] ?? 0) : 0);
            $current = null;
            if ($net['mode'] === 'm' && $c1 !== null) {
                $current = $c1 + $extra;
            } elseif ($net['mode'] === 'b' && ($c1 !== null || $c2 !== null)) {
                $current = (($c1 ?? $c2) + ($c2 ?? $c1) + $extra) / 2;
            }
            if ($current !== null) {
                $p = $seg === 'biz' ? 'biz' : 'priv';
                $later = (float) $v[$p.'_fibra_y2'];
                $rows[] = self::row('fibra', 'Fibra', '', $current, (float) $v[$p.'_fibra_y1'], $active,
                    'Prezzo dei primi 12 mesi; dal 13° mese '.($later > 0 ? ComparatorRates::plain($later, 2).' € al mese' : 'gratuita'));
            }
        }

        $counted = array_filter($rows, fn ($r) => $r['save'] !== null);
        $month = $counted ? array_sum(array_column($counted, 'save')) : null;
        $now = array_sum(array_column($counted, 'current'));

        return [
            'seg' => $seg,
            'rows' => $rows,
            'month' => $month,
            'year' => $month === null ? null : $month * 12,
            'percent' => $month !== null && $now > 0 ? (int) round($month / $now * 100) : 0,
            'services' => array_values(array_unique(array_column($rows, 'key'))),
        ];
    }

    private static function row(string $key, string $title, string $offer, ?float $current, float $new, bool $active, string $note = ''): array
    {
        return ['key' => $key, 'title' => $title, 'label' => '', 'offer' => $offer, 'current' => $current, 'new' => $new,
            'save' => $active && $current !== null ? $current - $new : null, 'note' => $active ? $note : 'Serve un contratto luce o gas', 'detail' => null];
    }

    private static function energy(string $k, string $title, array $in, array $bill, array $rates): ?array
    {
        $c = (float) ($bill['cons'] ?? 0);
        if ($c <= 0) {
            return null;
        }
        $mode = $in[$k]['mode'];
        $m = $mode === 'b' ? 2 : 1;
        $index = $k === 'luce' ? 'pun' : 'psv';
        $first = $in[$k]['month'];
        $second = Carbon::createFromFormat('Y-m-d', $first.'-01')->addMonth()->format('Y-m');
        $prices = $rates[$index];
        if (! isset($prices[$first]) || ($m === 2 && ! isset($prices[$second]))) {
            throw ValidationException::withMessages(['payload' => 'Il mese scelto per '.mb_strtolower($title).' non è più disponibile: riapri il comparatore.']);
        }
        $p = $m === 2 ? ($prices[$first] + $prices[$second]) / 2 : (float) $prices[$first];

        $offers = self::offers($k, $in['seg'], $c, $p, $m, $rates['values']);
        $costs = array_map(fn ($o) => array_sum(array_column($o['lines'], 1)), $offers);
        $chosen = $in[$k]['pick'] ?? null;
        if (! isset($offers[$chosen])) {
            $chosen = isset($offers['mista']) ? 'mista' : array_key_first($offers);
        }
        $cost = $costs[$chosen];
        $current = null;
        $fixed = 0.0;
        if ($mode !== 'n' && isset($bill['qc'])) {
            $fixed = (float) ($bill['qf'] ?? 0) * $m;
            $current = $bill['qc'] + $fixed;
        }
        $row = self::row($k, $title, $offers[$chosen]['name'], $current === null ? null : $current / $m, $cost / $m, true);
        if ($chosen === 'fissa') {
            $row['note'] = 'Vincolo di '.$rates['values']['fissa_months'].' mesi: chi recede prima paga '
                .ComparatorRates::plain($rates['values']['fissa_penalty']).' € per ogni mese residuo';
        }
        $row['detail'] = [
            'period' => $m === 2 ? self::pairLabel($first, $second) : ucfirst(ComparatorRates::monthLabel($first)),
            'months' => $m, 'consumption' => $c, 'unit' => $k === 'luce' ? 'kWh' : 'Smc',
            'index' => strtoupper($index), 'index_value' => $p,
            'lines' => $offers[$chosen]['lines'], 'total' => $cost,
            'current_use' => $current === null ? null : (float) $bill['qc'], 'current_fixed' => $fixed, 'current_total' => $current,
        ];

        return $row;
    }

    private static function pairLabel(string $first, string $second): string
    {
        $a = ucfirst(ComparatorRates::monthLabel($first));

        return (substr($first, 0, 4) === substr($second, 0, 4) ? substr($a, 0, -5) : $a).' – '.ucfirst(ComparatorRates::monthLabel($second));
    }

    /** @return array<string, array{name: string, lines: list<array{0: string, 1: float}>}> */
    private static function offers(string $k, string $seg, float $c, float $p, int $m, array $v): array
    {
        $n = fn ($x) => ComparatorRates::plain($x, 2);
        $qf = fn (string $key, string $label = 'Quota fissa (CCF)') => [$label, $v[$key] * $m];
        if ($seg === 'priv' && $k === 'luce') {
            return [
                'index' => ['name' => 'Luce Variabile', 'lines' => [['PUN + '.$n($v['priv_luce_var_spread']).' €/kWh', $c * ($p + $v['priv_luce_var_spread'])], $qf('priv_luce_var_qf', 'Quota fissa')]],
                'mista' => ['name' => 'Luce Mista', 'lines' => [['50% PUN + '.$n($v['priv_luce_mista_spread']).' €/kWh', 0.5 * $c * ($p + $v['priv_luce_mista_spread'])],
                    ['50% prezzo fisso '.$n($v['priv_luce_mista_fix']).' €/kWh', 0.5 * $c * $v['priv_luce_mista_fix']], $qf('priv_luce_mista_qf', 'Quota fissa')]],
                'fissa' => ['name' => 'Luce Fissa', 'lines' => [['Prezzo fisso '.$n($v['priv_luce_fissa_fix']).' €/kWh', $c * $v['priv_luce_fissa_fix']], $qf('priv_luce_fissa_qf', 'Quota fissa')]],
            ];
        }

        return match ($seg.'_'.$k) {
            'priv_gas' => ['gas' => ['name' => 'Gas Variabile', 'lines' => [['PSV + '.$n($v['priv_gas_spread']).' €/Smc', $c * ($p + $v['priv_gas_spread'])], $qf('priv_gas_qf', 'Quota fissa')]]],
            'biz_luce' => ['lbiz' => ['name' => 'Luce Business', 'lines' => [['PUN + spread '.$n($v['biz_luce_spread']).' €/kWh', $c * ($p + $v['biz_luce_spread'])],
                ['CCV '.$n($v['biz_luce_ccv']).' €/kWh', $c * $v['biz_luce_ccv']], $qf('biz_luce_qf')]]],
            'biz_gas' => ['gbiz' => ['name' => 'Gas Business', 'lines' => [['PSV + spread '.$n($v['biz_gas_spread']).' €/Smc', $c * ($p + $v['biz_gas_spread'])], $qf('biz_gas_qf')]]],
            'cond_luce' => ['lcond' => ['name' => 'Luce Condominio', 'lines' => [['PUN + spread '.$n($v['cond_luce_spread']).' €/kWh', $c * ($p + $v['cond_luce_spread'])],
                ['CCV '.$n($v['cond_luce_ccv']).' €/kWh', $c * $v['cond_luce_ccv']], ['Contributo integrativo '.$n($v['cond_luce_contrib']).' €/kWh', $c * $v['cond_luce_contrib']], $qf('cond_luce_qf')]]],
            'cond_gas' => ['gcond' => ['name' => 'Gas Condominio', 'lines' => [['PSV + spread '.$n($v['cond_gas_spread']).' €/Smc', $c * ($p + $v['cond_gas_spread'])],
                ['CCV '.$n($v['cond_gas_ccv']).' €/Smc', $c * $v['cond_gas_ccv']], $qf('cond_gas_qf')]]],
        };
    }
}
