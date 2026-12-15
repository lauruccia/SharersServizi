<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Richieste del cliente dell'11/12/2026 (Panoramica.docx):
 * regime di fatturazione dell'agente, target mensili (Master e agenti), fatture Optima → Effepi.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('agents', function (Blueprint $table) {
            $table->string('billing_regime', 30)->nullable()->after('region'); // standard | ritenuta_ridotta | forfettario
        });

        // Target del mese: agent_id null = target totale del Master.
        Schema::create('targets', function (Blueprint $table) {
            $table->id();
            $table->date('month')->index(); // primo giorno del mese
            $table->foreignId('agent_id')->nullable()->constrained()->cascadeOnDelete();
            $table->unsignedInteger('productive_dealers')->nullable();
            $table->unsignedInteger('sim')->nullable();
            $table->unsignedInteger('sim_mnp')->nullable();
            $table->unsignedInteger('luce_gas')->nullable();
            $table->unsignedInteger('fibra')->nullable();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['month', 'agent_id']);
        });

        // Inviti a fatturare di Optima a Effepi: il fatturato del Master.
        Schema::create('master_invoice_imports', function (Blueprint $table) {
            $table->id();
            $table->date('month')->index(); // mese di competenza dell'invito
            $table->string('filename');
            $table->unsignedInteger('rows_count')->default(0);
            $table->bigInteger('total_cents')->default(0);
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('master_invoice_rows', function (Blueprint $table) {
            $table->id();
            $table->foreignId('master_invoice_import_id')->constrained()->cascadeOnDelete();
            $table->date('month')->index();
            $table->foreignId('dealer_id')->nullable()->constrained()->nullOnDelete();
            $table->string('dealer_name');
            $table->string('group_id', 30)->nullable(); // IdGruppo
            $table->string('contract_id', 30)->nullable()->index(); // IdCtr
            $table->date('signed_at')->nullable(); // DataStipula
            $table->string('customer_id', 30)->nullable();
            $table->string('customer_name')->nullable();
            $table->boolean('is_consumer')->default(true);
            $table->string('contract_type', 40); // TipoCtr: MOBILE_C, ENERGIA_C, GAS, ADSL_C...
            $table->string('service_type', 20)->index(); // sim | luce | gas | fibra | altro
            $table->unsignedSmallInteger('sims')->default(0);
            $table->integer('amount_cents');
            $table->string('note')->nullable(); // storni: Disdetta Cliente, Switch Prevalente...
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('master_invoice_rows');
        Schema::dropIfExists('master_invoice_imports');
        Schema::dropIfExists('targets');
        Schema::table('agents', function (Blueprint $table) {
            $table->dropColumn('billing_regime');
        });
    }
};
