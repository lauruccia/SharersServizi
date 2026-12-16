<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Extra gare solo per alcuni dealer (16/12/2026): regole [{scope, id|value}] come per i piani compensi; vuoto = tutti. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('contests', function (Blueprint $table) {
            $table->json('participants')->nullable()->after('prize');
        });
    }

    public function down(): void
    {
        Schema::table('contests', function (Blueprint $table) {
            $table->dropColumn('participants');
        });
    }
};
