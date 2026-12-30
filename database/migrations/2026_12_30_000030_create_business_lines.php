<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Linee di business con un nome a scelta (30/12/2026, richiesta di Laura), oltre a Optima, Sharers e altri operatori. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('business_lines', function (Blueprint $table) {
            $table->id();
            $table->string('name', 60)->unique();
            $table->timestamps();
        });
        Schema::create('business_line_dealer', function (Blueprint $table) {
            $table->foreignId('business_line_id')->constrained()->cascadeOnDelete();
            $table->foreignId('dealer_id')->constrained()->cascadeOnDelete();
            $table->primary(['business_line_id', 'dealer_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('business_line_dealer');
        Schema::dropIfExists('business_lines');
    }
};
