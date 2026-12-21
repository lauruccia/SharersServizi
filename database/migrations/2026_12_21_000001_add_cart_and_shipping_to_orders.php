<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Ordini come un negozio online (21/12/2026): carrello unico (più ordini, uno per tipo, con lo stesso cart_ref),
 * protezione dai doppi invii, indirizzo di consegna strutturato, stato di spedizione e annullamento.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->string('cart_ref', 20)->nullable()->after('number')->index();
            $table->string('submission_token', 40)->nullable()->after('cart_ref')->index();
            $table->string('delivery_zip', 10)->nullable()->after('delivery_address');
            $table->string('delivery_city', 120)->nullable()->after('delivery_zip');
            $table->string('delivery_province', 4)->nullable()->after('delivery_city');
            $table->string('delivery_phone', 40)->nullable()->after('delivery_province');
            $table->string('delivery_contact', 120)->nullable()->after('delivery_phone');
            $table->string('status', 20)->default('ricevuto')->after('payment_status')->index(); // ricevuto | spedito | consegnato | annullato
            $table->string('carrier', 60)->nullable()->after('status');
            $table->string('tracking_number', 100)->nullable()->after('carrier');
            $table->timestamp('shipped_at')->nullable()->after('tracking_number');
            $table->timestamp('delivered_at')->nullable()->after('shipped_at');
            $table->timestamp('cancelled_at')->nullable()->after('delivered_at');
            $table->string('cancel_reason')->nullable()->after('cancelled_at');
            $table->foreignId('status_changed_by')->nullable()->after('cancel_reason')->constrained('users')->nullOnDelete();
        });

        Schema::table('order_items', function (Blueprint $table) {
            // Cosa è la riga, per "Riordina": plafond | sim_optima | other_operator | promo | generic.
            $table->string('kind', 20)->nullable()->after('order_id');
            $table->decimal('face_value', 10, 2)->nullable()->after('kind'); // taglio del plafond
        });
    }

    public function down(): void
    {
        Schema::table('order_items', function (Blueprint $table) {
            $table->dropColumn(['kind', 'face_value']);
        });
        Schema::table('orders', function (Blueprint $table) {
            $table->dropConstrainedForeignId('status_changed_by');
            $table->dropIndex(['cart_ref']);
            $table->dropIndex(['submission_token']);
            $table->dropIndex(['status']);
            $table->dropColumn([
                'cart_ref', 'submission_token', 'delivery_zip', 'delivery_city', 'delivery_province', 'delivery_phone',
                'delivery_contact', 'status', 'carrier', 'tracking_number', 'shipped_at', 'delivered_at', 'cancelled_at', 'cancel_reason',
            ]);
        });
    }
};
