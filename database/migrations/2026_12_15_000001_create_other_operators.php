<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Listino SIM altri operatori gestito dal back office (richiesta di Laura del 15/12/2026):
 * quanti operatori e quanti scaglioni si vuole, al posto della lista fissa in config/effepi.php.
 * Sulle righe d'ordine restano costo Effepi e margine agente del momento dell'ordine, per i conteggi.
 */
return new class extends Migration
{
    /** Listino di partenza (Panoramica.docx, 11/12/2026): [nome, [da pezzi, prezzo dealer, costo Effepi, margine agente]...]. */
    public const START = [
        ['Daily Telecom', [[1, 9.00, 6.50, 1.00], [51, 8.50, 6.50, 1.00]]],
        ['Italia Power', [[1, 9.00, 6.00, 1.00], [51, 8.50, 6.00, 1.00]]],
        ['E-mobile', [[1, 9.00, 6.50, 1.00], [51, 8.50, 6.50, 1.00]]],
        ['Iliad', [[1, 12.50, 8.00, 2.00], [51, 12.00, 8.00, 2.00]]],
        ['1mobile', [[1, 5.00, 3.50, 1.00], [51, 4.50, 3.50, 0.50]]],
    ];

    public function up(): void
    {
        Schema::create('other_operators', function (Blueprint $table) {
            $table->id();
            $table->string('name', 80)->unique();
            $table->string('quantities', 255); // pacchetti ordinabili, es. "50,75,100,150,200"
            $table->boolean('active')->default(true);
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamps();
        });

        // Scaglione: da "min_qty" pezzi (dell'operatore nell'ordine) in su, il prezzo vale per tutte le SIM della riga.
        Schema::create('other_operator_tiers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('other_operator_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('min_qty');
            $table->decimal('price', 10, 2); // prezzo al dealer per SIM
            $table->decimal('cost', 10, 2)->default(0); // costo d'acquisto Effepi per SIM
            $table->decimal('agent_margin', 10, 2)->default(0); // compenso dell'agente per SIM
        });

        Schema::table('order_items', function (Blueprint $table) {
            $table->foreignId('other_operator_id')->nullable()->after('promo_id')->constrained()->nullOnDelete();
            $table->decimal('cost', 10, 2)->nullable()->after('other_operator_id');
            $table->decimal('agent_margin', 10, 2)->nullable()->after('cost');
        });

        foreach (self::START as $i => [$name, $tiers]) {
            $id = DB::table('other_operators')->insertGetId([
                'name' => $name, 'quantities' => '50,75,100,150,200', 'active' => true, 'sort_order' => $i + 1,
                'created_at' => now(), 'updated_at' => now(),
            ]);
            foreach ($tiers as [$min, $price, $cost, $agent]) {
                DB::table('other_operator_tiers')->insert([
                    'other_operator_id' => $id, 'min_qty' => $min, 'price' => $price, 'cost' => $cost, 'agent_margin' => $agent,
                ]);
            }
        }
    }

    public function down(): void
    {
        Schema::table('order_items', function (Blueprint $table) {
            $table->dropConstrainedForeignId('other_operator_id');
            $table->dropColumn(['cost', 'agent_margin']);
        });
        Schema::dropIfExists('other_operator_tiers');
        Schema::dropIfExists('other_operators');
    }
};
