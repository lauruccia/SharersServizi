<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Inviti a fatturare anche per agenti e capoarea (22/12/2026): regime fiscale del capoarea, invito inviato a un dealer,
 * a un agente o a un capoarea (uno solo dei tre). Indice sugli importi delle fatture Optima per trovare gli storni.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('area_heads', function (Blueprint $table) {
            $table->string('billing_regime', 30)->nullable()->after('region');
        });
        Schema::table('billing_invite_sends', function (Blueprint $table) {
            $table->unsignedBigInteger('dealer_id')->nullable()->change();
        });
        Schema::table('billing_invite_sends', function (Blueprint $table) {
            $table->foreignId('agent_id')->nullable()->after('dealer_id')->constrained()->cascadeOnDelete();
            $table->foreignId('area_head_id')->nullable()->after('agent_id')->constrained()->cascadeOnDelete();
            $table->unique(['agent_id', 'month']);
            $table->unique(['area_head_id', 'month']);
        });
        Schema::table('master_invoice_rows', function (Blueprint $table) {
            $table->index('amount_cents');
        });
    }

    public function down(): void
    {
        Schema::table('master_invoice_rows', fn (Blueprint $table) => $table->dropIndex(['amount_cents']));
        Schema::table('billing_invite_sends', function (Blueprint $table) {
            $table->dropForeign(['agent_id']);
            $table->dropForeign(['area_head_id']);
            $table->dropUnique(['agent_id', 'month']);
            $table->dropUnique(['area_head_id', 'month']);
            $table->dropColumn(['agent_id', 'area_head_id']);
        });
        Schema::table('area_heads', fn (Blueprint $table) => $table->dropColumn('billing_regime'));
    }
};
