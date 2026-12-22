<?php

use App\Services\AreaHeadPlanSeed;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Compensi dei capoarea (22/12/2026): target del capoarea (facoltativo, altrimenti somma dei suoi agenti) e piano dal file del cliente. */
return new class extends Migration
{
    public function up(): void
    {
        // agent_id e area_head_id vuoti = target totale del Master.
        Schema::table('targets', function (Blueprint $table) {
            $table->foreignId('area_head_id')->nullable()->after('agent_id')->constrained()->cascadeOnDelete();
        });

        AreaHeadPlanSeed::run();
    }

    public function down(): void
    {
        Schema::table('targets', function (Blueprint $table) {
            $table->dropConstrainedForeignId('area_head_id');
        });
    }
};
