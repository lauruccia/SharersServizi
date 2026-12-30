<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Ordini aperti da ogni utente del back office (30/12/2026): il numerino rosso conta solo quelli non ancora visti. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('order_views', function (Blueprint $table) {
            $table->foreignId('order_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->timestamp('seen_at')->nullable();
            $table->primary(['order_id', 'user_id']);
        });
        // Gli ordini di prima si considerano già visti: contano solo quelli che arrivano da ora.
        DB::table('order_views')->insertUsing(['order_id', 'user_id', 'seen_at'], DB::table('orders')->crossJoin('users')
            ->whereIn('users.role', ['superadmin', 'admin'])->select('orders.id', 'users.id as user_id')->selectRaw('current_timestamp'));
    }

    public function down(): void
    {
        Schema::dropIfExists('order_views');
    }
};
