<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Ultimo allineamento del portale con il calendario Google del manager.
        Schema::table('google_accounts', function (Blueprint $table) {
            $table->dateTime('last_synced_at')->nullable()->after('revoked_at');
        });

        // La call di un candidato è stata tolta dal calendario Google: l'orario torna libero.
        Schema::table('registration_requests', function (Blueprint $table) {
            $table->dateTime('meeting_cancelled_at')->nullable()->after('meet_url');
        });
    }

    public function down(): void
    {
        Schema::table('registration_requests', fn (Blueprint $table) => $table->dropColumn('meeting_cancelled_at'));
        Schema::table('google_accounts', fn (Blueprint $table) => $table->dropColumn('last_synced_at'));
    }
};
