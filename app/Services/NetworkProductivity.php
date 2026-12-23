<?php

namespace App\Services;

use App\Models\Agent;
use App\Models\AreaHead;
use App\Models\Dealer;
use App\Models\Target;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * "Produttività della rete" della Panoramica (disegno "Area amministratore" del cliente): per capoarea, agenti o dealer i pezzi
 * totali dall'apertura del codice (storico del cliente più il portale) e l'avanzamento del mese rispetto al target.
 */
class NetworkProductivity
{
    public const VIEWS = ['capoarea' => 'Capoarea', 'agenti' => 'Agenti', 'dealer' => 'Dealer'];

    public const METRICS = ['sim' => 'SIM', 'luce_gas' => 'Luce e gas', 'fibra' => 'Fibra'];

    public function __construct(private readonly PortfolioHistory $history) {}

    /**
     * @param  Collection  $lines  righe del mese in corso da ProductionReport::build
     * @return array{since: ?string, rows: Collection<int, array{label: string, dealers: int, total: array, month: array, target: array, dealer_id: ?int}>}
     */
    public function build(User $user, string $view, Collection $lines, Carbon $month): array
    {
        $history = $this->history->load($user);
        $dealers = Dealer::query()->visibleTo($user)->with(['agent.user', 'agent.areaHead.user'])->get()->keyBy('id');
        $agentsByName = Agent::query()->with(['user', 'areaHead.user'])->get()->keyBy(fn ($a) => OperatorContractImporter::key((string) $a->user?->name));

        $group = function (?Dealer $dealer, string $name, ?string $agentName) use ($view, $agentsByName): array {
            if ($view === 'dealer') {
                return [$dealer ? 'd'.$dealer->id : 'n'.$name, $dealer?->business_name ?? $name];
            }
            // Un negozio dello storico non abbinato segue l'agente indicato dal cliente.
            $agent = $dealer?->agent ?? $agentsByName->get(OperatorContractImporter::key((string) $agentName));
            if ($view === 'agenti') {
                return $agent ? ['a'.$agent->id, $agent->user->name] : ($agentName ? ['n'.$agentName, $agentName] : ['0', 'Senza agente']);
            }

            return $agent?->areaHead ? ['h'.$agent->area_head_id, $agent->areaHead->user->name] : ['0', 'Senza capoarea'];
        };

        $rows = [];
        $blank = array_fill_keys(array_keys(self::METRICS), 0);
        $row = function (string $key, string $label) use (&$rows, $blank) {
            $rows[$key] ??= ['label' => $label, 'dealers' => 0, 'total' => $blank, 'month' => $blank, 'target' => array_fill_keys(array_keys($blank), null), 'dealer_id' => null];
        };
        foreach ($history['shops'] as $s) {
            $total = ['sim' => array_sum($s['pieces']['S']), 'luce_gas' => array_sum($s['pieces']['L']) + array_sum($s['pieces']['G']), 'fibra' => array_sum($s['pieces']['A'])];
            if (! array_filter($total)) {
                continue;
            }
            $dealer = $s['dealer_id'] ? $dealers->get($s['dealer_id']) : null;
            [$key, $label] = $group($dealer, $s['name'], $s['agent']);
            $row($key, $label);
            $rows[$key]['dealers']++;
            $rows[$key]['dealer_id'] = $view === 'dealer' ? $dealer?->id : null;
            foreach ($total as $m => $v) {
                $rows[$key]['total'][$m] += $v;
            }
        }
        foreach ($lines as $l) {
            [$key, $label] = $group($dealers->get($l['dealer']->id) ?? $l['dealer'], $l['dealer']->business_name, null);
            $row($key, $label);
            foreach (['sim' => $l['metrics']['sim'], 'luce_gas' => $l['derived']['luce_gas'], 'fibra' => $l['metrics']['fibra']] as $m => $v) {
                $rows[$key]['month'][$m] += $v;
            }
        }

        // Target del mese: c'è per agenti e capoarea, anche se non hanno ancora pezzi. I dealer si misurano sugli scaglioni.
        $targets = match ($view) {
            'agenti' => Target::query()->whereNotNull('agent_id')->where('month', $month->copy()->startOfMonth()->toDateString())->get()
                ->filter(fn ($t) => $agentsByName->contains('id', $t->agent_id))
                ->mapWithKeys(fn ($t) => ['a'.$t->agent_id => [$agentsByName->firstWhere('id', $t->agent_id)->user->name, $t->only(array_keys(self::METRICS))]]),
            'capoarea' => AreaHead::query()->with('user')->get()
                ->mapWithKeys(fn (AreaHead $h) => ['h'.$h->id => [$h->user->name, AreaHeadEarnings::targetOf($h, $month)['target']]]),
            default => collect(),
        };
        foreach ($targets as $key => [$label, $values]) {
            if (! array_filter(array_intersect_key($values, $blank)) && ! isset($rows[$key])) {
                continue;
            }
            $row($key, $label);
            $rows[$key]['target'] = array_intersect_key($values, $blank);
        }

        return [
            'since' => $history['months'][0] ?? null,
            'rows' => collect($rows)->sortByDesc(fn ($r) => [array_sum($r['total']), array_sum($r['month'])])->values(),
        ];
    }
}
