<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Store online Sharers (22/12/2026): non tutti i dealer lo hanno, lo segna il back office dalla pagina Rete. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('dealers', function (Blueprint $table) {
            $table->boolean('has_sharers_store')->default(false);
        });
    }

    public function down(): void
    {
        Schema::table('dealers', function (Blueprint $table) {
            $table->dropColumn('has_sharers_store');
        });
    }
};
