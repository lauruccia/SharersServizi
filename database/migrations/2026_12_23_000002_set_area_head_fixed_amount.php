<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/** Fisso del piano "Capoarea" a 2 €, come nel file del cliente (confermato il 23/12/2026): era stato caricato come 2.000 €. */
return new class extends Migration
{
    public function up(): void
    {
        $this->change(2000, 2);
    }

    public function down(): void
    {
        $this->change(2, 2000);
    }

    /** Solo il piano creato dal portale e solo se nessuno ha già cambiato il fisso a mano. */
    private function change(int $from, int $to): void
    {
        DB::table('pay_plans')->where('kind', 'area_head')->where('name', 'Capoarea')->get(['id', 'params'])->each(function ($plan) use ($from, $to) {
            $params = json_decode((string) $plan->params, true) ?: [];
            if ((float) ($params['fixed'] ?? 0) === (float) $from) {
                DB::table('pay_plans')->where('id', $plan->id)->update(['params' => json_encode(['fixed' => $to] + $params)]);
            }
        });
    }
};
