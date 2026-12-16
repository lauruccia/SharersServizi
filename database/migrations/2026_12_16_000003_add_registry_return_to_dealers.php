<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Anagrafica rimandata all'agente dal back office (16/12/2026): quando, da chi e con quale nota. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('dealers', function (Blueprint $table) {
            $table->timestamp('registry_returned_at')->nullable()->after('registry_submitted_at');
            $table->foreignId('registry_returned_by')->nullable()->after('registry_returned_at')->constrained('users')->nullOnDelete();
            $table->text('registry_return_note')->nullable()->after('registry_returned_by');
        });
    }

    public function down(): void
    {
        Schema::table('dealers', function (Blueprint $table) {
            $table->dropConstrainedForeignId('registry_returned_by');
            $table->dropColumn(['registry_returned_at', 'registry_return_note']);
        });
    }
};
