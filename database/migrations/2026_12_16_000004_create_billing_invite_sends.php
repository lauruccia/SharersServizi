<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Inviti a fatturare inviati ai dealer (16/12/2026): l'admin sceglie il mese, controlla e clicca "Invia".
 * Si salva una copia del documento (payload) così il dealer vede esattamente quello che è stato inviato,
 * anche se dopo cambiano i dati. Un invito per dealer e mese: un nuovo invio lo sostituisce (version).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('billing_invite_sends', function (Blueprint $table) {
            $table->id();
            $table->foreignId('dealer_id')->constrained()->cascadeOnDelete();
            $table->date('month');
            $table->string('reference', 30);
            $table->string('regime', 30)->nullable();
            $table->integer('taxable_cents');
            $table->integer('vat_cents');
            $table->integer('withholding_cents');
            $table->integer('net_cents');
            $table->json('payload');
            $table->unsignedSmallInteger('version')->default(1);
            $table->foreignId('sent_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('sent_at');
            $table->string('email_to')->nullable();
            $table->timestamp('emailed_at')->nullable();
            $table->string('email_error')->nullable();
            $table->string('whatsapp_to', 40)->nullable();
            $table->timestamp('whatsapp_at')->nullable();
            $table->timestamp('viewed_at')->nullable();
            $table->timestamps();
            $table->unique(['dealer_id', 'month']);
            $table->index('month');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('billing_invite_sends');
    }
};
