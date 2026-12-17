<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Pagina Materiali rinnovata (16/12/2026): operatore, chi lo vede, visibile/nascosto, in evidenza,
 * dati del file per l'anteprima e numero di download. Le vecchie "Grafiche Rapicom" diventano
 * grafiche con operatore Rapicom.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('resources', function (Blueprint $table) {
            $table->string('operator', 20)->nullable()->after('kind')->index();
            $table->string('audience', 10)->default('all')->after('operator');
            $table->boolean('active')->default(true)->after('audience');
            $table->boolean('featured')->default(false)->after('active');
            $table->string('file_name')->nullable()->after('file_path');
            $table->string('file_mime', 100)->nullable()->after('file_name');
            $table->unsignedInteger('file_size')->nullable()->after('file_mime');
            $table->unsignedInteger('downloads')->default(0)->after('position');
        });

        DB::table('resources')->where('kind', 'rapicom')->update(['kind' => 'grafica', 'operator' => 'rapicom']);
    }

    public function down(): void
    {
        DB::table('resources')->where('kind', 'grafica')->where('operator', 'rapicom')->update(['kind' => 'rapicom']);

        Schema::table('resources', function (Blueprint $table) {
            $table->dropIndex(['operator']);
            $table->dropColumn(['operator', 'audience', 'active', 'featured', 'file_name', 'file_mime', 'file_size', 'downloads']);
        });
    }
};
