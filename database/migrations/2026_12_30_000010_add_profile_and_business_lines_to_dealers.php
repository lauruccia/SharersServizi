<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Scheda anagrafica del dealer (30/12/2026, richiesta del cliente): titolare, dipendenti, competitor e linee di business attivate. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('dealers', function (Blueprint $table) {
            $table->string('owner_name', 190)->nullable();
            $table->date('owner_birth_date')->nullable();
            $table->unsignedInteger('employees_count')->nullable();
            $table->text('competitors')->nullable(); // elenco di nomi, in JSON
            $table->unsignedInteger('competitor_energy')->nullable(); // attivazioni mensili con altri: luce
            $table->unsignedInteger('competitor_sim')->nullable();
            $table->unsignedInteger('competitor_fiber')->nullable();
            $table->boolean('line_optima')->default(false)->index();
            $table->boolean('line_sharers')->default(false)->index();
            $table->boolean('line_operators')->default(false)->index();
        });

        // I dealer già in archivio partono dalle linee su cui risultano attivi.
        DB::statement("UPDATE dealers SET line_optima = 1 WHERE external_code IS NOT NULL
            OR id IN (SELECT dealer_id FROM production_rows WHERE dealer_id IS NOT NULL)
            OR id IN (SELECT dealer_id FROM orders WHERE dealer_id IS NOT NULL AND type = 'optima' AND cancelled_at IS NULL)");
        DB::statement('UPDATE dealers SET line_sharers = 1 WHERE has_sharers_store = 1 OR sharers_since IS NOT NULL');
        DB::statement("UPDATE dealers SET line_operators = 1 WHERE id IN (SELECT dealer_id FROM operator_contracts WHERE dealer_id IS NOT NULL)
            OR id IN (SELECT dealer_id FROM orders WHERE dealer_id IS NOT NULL AND type = 'altri_operatori' AND cancelled_at IS NULL)");
    }

    public function down(): void
    {
        Schema::table('dealers', function (Blueprint $table) {
            foreach (['line_optima', 'line_sharers', 'line_operators'] as $column) {
                $table->dropIndex([$column]);
            }
            $table->dropColumn(['owner_name', 'owner_birth_date', 'employees_count', 'competitors', 'competitor_energy', 'competitor_sim',
                'competitor_fiber', 'line_optima', 'line_sharers', 'line_operators']);
        });
    }
};
