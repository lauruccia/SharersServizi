<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Ordini (30/12/2026): avviso al dealer per gli ordini fatti da altri al posto suo, aumento a pezzo di chi paga
 * con carta, contabili dei bonifici caricate dal portale.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->timestamp('dealer_seen_at')->nullable()->after('emailed_at');
        });
        // Gli ordini già chiusi non devono comparire come nuovi al dealer; quelli ancora da pagare sì.
        DB::table('orders')->where(fn ($q) => $q->where('payment_status', 'pagato')->orWhere('status', '!=', 'ricevuto'))->update(['dealer_seen_at' => now()]);

        Schema::table('order_items', function (Blueprint $table) {
            // Quanto del prezzo unitario è l'aumento per il pagamento con carta (null = nessuno).
            $table->decimal('card_extra', 10, 2)->nullable()->after('unit_price');
        });

        Schema::create('order_payment_proofs', function (Blueprint $table) {
            $table->id();
            $table->string('order_ref', 20)->index(); // riferimento del carrello (orders.cart_ref)
            $table->foreignId('uploaded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('path');
            $table->string('original_name');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('order_payment_proofs');
        Schema::table('order_items', fn (Blueprint $table) => $table->dropColumn('card_extra'));
        Schema::table('orders', fn (Blueprint $table) => $table->dropColumn('dealer_seen_at'));
    }
};
