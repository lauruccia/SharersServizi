<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Piani compensi dealer per gli altri operatori (richiesta di Laura del 15/12/2026): per ogni operatore e prodotto
 * gli scaglioni si inseriscono a mano; i contratti arrivano da file dell'operatore con le colonne scelte all'import.
 * Lo scaglione si conta sui contratti del dealer nel mese (data di stipula) e vale per tutti i contratti del mese.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('compensation_operators', function (Blueprint $table) {
            $table->id();
            $table->string('name', 80)->unique();
            $table->boolean('active')->default(true);
            $table->text('mapping')->nullable(); // colonne scelte all'ultimo import (JSON)
            $table->timestamps();
        });

        Schema::create('compensation_tiers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('compensation_operator_id')->constrained()->cascadeOnDelete();
            $table->string('product', 20); // sim | luce | gas | fibra | altro
            $table->unsignedInteger('min_qty');
            $table->decimal('amount', 10, 2); // compenso al dealer per contratto
            $table->index(['compensation_operator_id', 'product']);
        });

        Schema::create('operator_contract_imports', function (Blueprint $table) {
            $table->id();
            $table->foreignId('compensation_operator_id')->constrained()->cascadeOnDelete();
            $table->string('filename');
            $table->unsignedInteger('rows_count')->default(0);
            $table->unsignedInteger('unmatched_count')->default(0);
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('operator_contracts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('compensation_operator_id')->constrained()->cascadeOnDelete();
            $table->foreignId('operator_contract_import_id')->constrained()->cascadeOnDelete();
            $table->foreignId('dealer_id')->nullable()->constrained()->nullOnDelete();
            $table->string('dealer_name');
            $table->string('contract_id', 60)->nullable();
            $table->date('signed_at')->index();
            $table->string('product', 20);
            $table->unsignedInteger('quantity')->default(1);
            $table->integer('reported_cents')->nullable(); // importo scritto nel file dell'operatore, se c'è
            $table->index(['compensation_operator_id', 'contract_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('operator_contracts');
        Schema::dropIfExists('operator_contract_imports');
        Schema::dropIfExists('compensation_tiers');
        Schema::dropIfExists('compensation_operators');
    }
};
