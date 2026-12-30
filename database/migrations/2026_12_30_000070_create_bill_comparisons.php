<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Confronti salvati dal comparatore bollette. */
    public function up(): void
    {
        Schema::create('bill_comparisons', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('dealer_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('agent_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('contract_request_id')->nullable()->constrained()->nullOnDelete();
            $table->string('segment', 10);
            $table->string('customer_name', 190)->nullable();
            $table->string('customer_phone', 40)->nullable();
            $table->json('inputs');
            $table->json('result');
            $table->decimal('year_saving', 12, 2)->nullable();
            $table->timestamps();
            $table->index('created_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('bill_comparisons');
    }
};
