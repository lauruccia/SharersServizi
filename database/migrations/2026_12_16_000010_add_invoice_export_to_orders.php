<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Ordini esportati per la fatturazione (16/12/2026): quando e da chi, per non fatturarli due volte. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->timestamp('invoice_exported_at')->nullable()->after('paid_marked_by')->index();
            $table->foreignId('invoice_exported_by')->nullable()->after('invoice_exported_at')->constrained('users')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->dropConstrainedForeignId('invoice_exported_by');
            $table->dropIndex(['invoice_exported_at']);
            $table->dropColumn('invoice_exported_at');
        });
    }
};
