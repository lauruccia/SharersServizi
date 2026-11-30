<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Il Google collegato da Roberto e da Stefania (un account per manager).
        Schema::create('google_accounts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained()->cascadeOnDelete();
            $table->string('google_email');
            $table->text('refresh_token');
            $table->text('access_token')->nullable();
            $table->dateTime('access_token_expires_at')->nullable();
            $table->dateTime('revoked_at')->nullable(); // Google ha rifiutato il token: da ricollegare
            $table->timestamps();
        });

        // Call di allineamento prenotate da utenti già registrati (dealer, agenti, capoarea).
        Schema::create('appointments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('manager_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('type', 20)->default('allineamento');
            $table->string('status', 20)->default('confermato')->index(); // confermato | annullato
            $table->dateTime('meeting_at');
            $table->string('region', 60)->nullable();
            $table->text('note')->nullable();
            $table->string('google_event_id')->nullable();
            $table->string('meet_url')->nullable();
            $table->timestamps();
            $table->index(['manager_id', 'meeting_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('appointments');
        Schema::dropIfExists('google_accounts');
    }
};
