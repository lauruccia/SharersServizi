<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Richieste del cliente del 22/12/2026: agente diverso per gli altri prodotti, invio documenti per contratti,
 * acquisti Sharers (1% all'agente) e Fidelity Card. I dati di Sharers e Fidelity arrivano da file o a mano.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('dealers', function (Blueprint $table) {
            // Chi segue il dealer fuori da Optima: same = lo stesso agente, none = nessuno (Effepi), other = products_agent_id.
            $table->string('products_agent_mode', 10)->default('same')->after('agent_id');
            $table->foreignId('products_agent_id')->nullable()->after('products_agent_mode')->constrained('agents')->nullOnDelete();
            $table->date('sharers_since')->nullable(); // rivenditore abilitato su sharers.it dal
        });

        // Pratiche inviate dai dealer: dati del cliente e documenti (archivio privato).
        Schema::create('contract_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('dealer_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->boolean('is_business')->default(false);
            $table->string('customer_name', 190);
            $table->string('sdi_code', 7)->nullable();
            $table->string('phone', 40);
            $table->string('email', 190);
            $table->json('services'); // {"luce":"Switch","sim":"MNP (portabilità)",...}
            $table->string('payment', 20); // iban | bollettino
            $table->text('iban')->nullable(); // cifrato
            $table->string('identity_document', 20); // carta_identita | passaporto | patente
            $table->dateTime('call_at');
            $table->string('notes', 2000)->nullable();
            $table->string('status', 20)->default('ricevuta')->index();
            $table->string('staff_note', 1000)->nullable();
            $table->foreignId('handled_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('authorized_at')->nullable(); // cliente informato e caricamento su Optimaster autorizzato
            $table->timestamp('documents_deleted_at')->nullable();
            $table->timestamps();
        });
        Schema::create('contract_request_files', function (Blueprint $table) {
            $table->id();
            $table->foreignId('contract_request_id')->constrained()->cascadeOnDelete();
            $table->string('type', 30);
            $table->string('path');
            $table->string('original_name');
            $table->timestamps();
        });

        // File caricati per Sharers e Fidelity Card: eliminando il caricamento si eliminano le sue righe.
        Schema::create('data_imports', function (Blueprint $table) {
            $table->id();
            $table->string('kind', 30)->index(); // sharers | fidelity-carte | fidelity-movimenti
            $table->string('filename');
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->unsignedInteger('rows_count')->default(0);
            $table->unsignedInteger('skipped_count')->default(0);
            $table->timestamps();
        });
        Schema::create('sharers_purchases', function (Blueprint $table) {
            $table->id();
            $table->foreignId('data_import_id')->nullable()->constrained()->cascadeOnDelete();
            $table->foreignId('dealer_id')->nullable()->constrained()->nullOnDelete();
            $table->string('dealer_name');
            $table->foreignId('agent_id')->nullable()->constrained()->nullOnDelete(); // agente al momento dell'acquisto
            $table->date('purchased_at')->index();
            $table->string('reference', 80)->nullable()->index();
            $table->integer('taxable_cents'); // imponibile senza trasporto; negativo = reso
            $table->timestamps();
        });
        Schema::create('fidelity_cards', function (Blueprint $table) {
            $table->id();
            $table->foreignId('data_import_id')->nullable()->constrained()->cascadeOnDelete();
            $table->foreignId('dealer_id')->nullable()->constrained()->nullOnDelete();
            $table->string('dealer_name');
            $table->string('number', 60)->unique();
            $table->string('customer_name', 190)->nullable();
            $table->string('type', 10)->default('fisica'); // fisica | digitale
            $table->date('activated_at')->nullable();
            $table->boolean('active')->default(true);
            $table->timestamps();
        });
        Schema::create('fidelity_movements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('data_import_id')->nullable()->constrained()->cascadeOnDelete();
            $table->foreignId('fidelity_card_id')->constrained()->cascadeOnDelete();
            $table->date('moved_at')->index();
            $table->integer('issued')->default(0);
            $table->integer('redeemed')->default(0);
            $table->string('reference', 80)->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        foreach (['fidelity_movements', 'fidelity_cards', 'sharers_purchases', 'data_imports', 'contract_request_files', 'contract_requests'] as $table) {
            Schema::dropIfExists($table);
        }
        Schema::table('dealers', function (Blueprint $table) {
            $table->dropConstrainedForeignId('products_agent_id');
            $table->dropColumn(['products_agent_mode', 'sharers_since']);
        });
    }
};
