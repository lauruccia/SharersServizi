<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Promo riservate (30/12/2026): destinatari in JSON (vuoto = tutti, vedi App\Support\PromoAudience), categoria e descrizione. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('promos', function (Blueprint $table) {
            $table->string('category', 60)->nullable()->after('name');
            $table->string('description', 500)->nullable()->after('category');
            $table->json('audience')->nullable()->after('ends_at');
        });
    }

    public function down(): void
    {
        Schema::table('promos', function (Blueprint $table) {
            $table->dropColumn(['category', 'description', 'audience']);
        });
    }
};
