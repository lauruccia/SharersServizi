<?php

namespace App\Services;

use App\Models\Dealer;

/** Quanti dealer segue ogni agente su ciascuna linea: Optima conta per l'agente Optima, tutte le altre per quello di Sharers e altri operatori. */
class AgentLines
{
    /** @return array<int, array<string, int>> agente => linea => dealer; "sim" = Optima o altri operatori, ogni dealer una volta sola */
    public function counts(): array
    {
        $counts = [];
        foreach (Dealer::query()->with('customLines')->get() as $dealer) {
            $sim = [];
            foreach (array_keys($dealer->businessLines()) as $line) {
                $agent = $line === 'optima' ? $dealer->agent_id : $dealer->productsAgentId();
                if (! $agent) {
                    continue;
                }
                $counts[$agent][$line] = ($counts[$agent][$line] ?? 0) + 1;
                if ($line === 'optima' || $line === 'operators') {
                    $sim[$agent] = true;
                }
            }
            foreach (array_keys($sim) as $agent) {
                $counts[$agent]['sim'] = ($counts[$agent]['sim'] ?? 0) + 1;
            }
        }

        return $counts;
    }
}
