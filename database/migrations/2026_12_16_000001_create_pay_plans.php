<?php

use App\Services\LegacyPlanImporter;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Piani compensi componibili (16/12/2026): un solo modello per dealer Optima, dealer altri operatori e agenti.
 * Piano → voci (prodotti, filtri, regole di conteggio) → scaglioni; piano → assegnazioni (tutti, regione, area, capoarea, agente, dealer).
 * I piani esistenti (commission_plans, compensation_tiers, piano agenti in settings) vengono convertiti senza cambiare i calcoli.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pay_plans', function (Blueprint $table) {
            $table->id();
            $table->string('name', 120);
            $table->string('kind', 10)->default('dealer'); // dealer | agent
            // Operatore: null = Optima (ReportDealer); altrimenti l'operatore dei contratti importati.
            $table->foreignId('compensation_operator_id')->nullable()->constrained()->nullOnDelete();
            $table->boolean('active')->default(true);
            // Aggiuntivo: si somma al piano principale invece di sostituirlo.
            $table->boolean('additive')->default(false);
            $table->date('valid_from');
            $table->date('valid_to')->nullable();
            $table->json('params')->nullable();
            $table->string('note', 190)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['kind', 'active', 'valid_from']);
        });

        Schema::create('pay_plan_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('pay_plan_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('position')->default(0);
            $table->string('label', 120);
            // Dealer: colonna dei conteggi (sim, fibra, energy, other). Agente: voce misurata (sim, luce_gas, fibra, ...).
            $table->string('category', 30);
            $table->json('services')->nullable();          // dealer: servizi conteggiati (sim, luce, gas, fibra, altro)
            $table->string('customer', 10)->default('all'); // all | consumer | business
            $table->string('offer_mode', 10)->default('all'); // all | only | except
            $table->json('offer_codes')->nullable();
            $table->string('portability', 10)->default('any'); // any | only | none
            $table->string('unit', 10)->default('contract');  // contract | sim
            $table->string('tier_group', 40)->nullable();      // voci con lo stesso gruppo contano insieme per lo scaglione
            $table->string('tier_basis', 10)->default('qty');  // qty | target (agenti: % del target)
            $table->string('tier_mode', 12)->default('retroactive'); // retroactive | progressive
            $table->json('extras')->nullable();                // maggiorazioni a pezzo: [{field, value, amount}]
        });

        Schema::create('pay_plan_tiers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('pay_plan_item_id')->constrained()->cascadeOnDelete();
            $table->decimal('min_qty', 10, 2);
            $table->decimal('max_qty', 10, 2)->nullable();
            $table->decimal('amount', 10, 2)->default(0);
            $table->decimal('mnp_amount', 10, 2)->default(0);
            $table->decimal('bonus', 10, 2)->default(0); // premio una tantum se si raggiunge lo scaglione
        });

        Schema::create('pay_plan_assignments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('pay_plan_id')->constrained()->cascadeOnDelete();
            $table->string('scope', 12); // all | region | area | area_head | agent | dealer
            $table->unsignedBigInteger('scope_id')->nullable();
            $table->string('scope_value', 60)->nullable();
            $table->index(['scope', 'scope_id']);
        });

        LegacyPlanImporter::run();
    }

    public function down(): void
    {
        Schema::dropIfExists('pay_plan_assignments');
        Schema::dropIfExists('pay_plan_tiers');
        Schema::dropIfExists('pay_plan_items');
        Schema::dropIfExists('pay_plans');
    }
};
