<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Inviti a fatturare di Optima ai dealer (PDF come "261001_4TaccheDiSinapiSauro_ORP.pdf", oppure Excel/CSV con le stesse colonne):
 * si importano per confrontarli con i compensi calcolati dal portale (richiesta di Laura del 15/12/2026).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('optima_dealer_invites', function (Blueprint $table) {
            $table->id();
            $table->date('month')->index(); // mese dei compensi indicato da Optima
            $table->foreignId('dealer_id')->nullable()->constrained()->nullOnDelete();
            $table->string('dealer_name');
            $table->string('invite_number', 30)->nullable(); // "ID Invito a Fatturare"
            $table->string('filename');
            $table->string('format', 10);
            $table->unsignedInteger('rows_count')->default(0);
            $table->bigInteger('total_cents')->default(0);
            $table->bigInteger('declared_cents')->nullable(); // totale scritto da Optima nel PDF ("pari a € ...")
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('optima_dealer_invite_rows', function (Blueprint $table) {
            $table->id();
            $table->foreignId('optima_dealer_invite_id')->constrained()->cascadeOnDelete();
            $table->string('contract_id', 30)->nullable()->index();
            $table->date('signed_at')->nullable();
            $table->string('customer_id', 30)->nullable();
            $table->string('customer_name')->nullable();
            $table->boolean('is_consumer')->default(true);
            $table->string('contract_type', 40);
            $table->string('service_type', 20);
            $table->integer('amount_cents');
            $table->string('note')->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('optima_dealer_invite_rows');
        Schema::dropIfExists('optima_dealer_invites');
    }
};
