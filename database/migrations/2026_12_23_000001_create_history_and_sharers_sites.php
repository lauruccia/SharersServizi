<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Dashboard del cliente nel portale (23/12/2026):
 * storico di Effepi e dei negozi prima del portale (dalle pagine "analisi" e "analisi punto vendita" del cliente)
 * e siti Sharers aperti dai dealer, con i loro ordini. I dati storici si caricano con un file SQL a parte, mai nel repository.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('history_shops', function (Blueprint $table) {
            $table->id();
            $table->string('name')->unique(); // nome come negli inviti Optima
            $table->foreignId('dealer_id')->nullable()->unique()->constrained()->nullOnDelete();
            $table->boolean('link_locked')->default(false); // abbinamento deciso a mano: non si ricalcola
            $table->string('portfolio', 60)->nullable(); // Lazio, Sicilia...
            $table->string('region', 60)->nullable();
            $table->string('city', 120)->nullable();
            $table->string('province', 5)->nullable();
            $table->date('code_date')->nullable(); // codice dealer attivo dal
            $table->boolean('in_dashboard')->default(true); // ancora nei cruscotti Optima
            $table->string('agent_name', 120)->nullable(); // agente indicato dal cliente, se il dealer nel portale non ne ha uno
            $table->string('referent', 120)->nullable();
            $table->string('phone', 60)->nullable();
            $table->text('note')->nullable(); // nota interna: solo back office
            $table->unsignedInteger('reversals')->default(0);
            $table->text('products')->nullable(); // JSON: "mobile|c" => [pezzi, centesimi] di tutto lo storico
            $table->text('unit_prices')->nullable(); // JSON: compenso tipico del negozio per luce, gas, fibra e ricorrente (euro)
            $table->timestamps();
        });

        // Un mese di un negozio: compenso a Effepi, compenso al negozio e pezzi per linea (storni in negativo).
        Schema::create('history_months', function (Blueprint $table) {
            $table->id();
            $table->foreignId('history_shop_id')->constrained()->cascadeOnDelete();
            $table->date('month')->index(); // mese dell'invito a fatturare
            $table->integer('master_cents')->default(0);
            $table->integer('shop_cents')->default(0);
            foreach (['sim', 'luce', 'gas', 'fibra'] as $line) {
                $table->integer($line)->default(0);
                $table->integer($line.'_cents')->default(0); // compenso a Effepi
            }
            $table->unique(['history_shop_id', 'month']);
        });

        // Totali che non sono di un negozio solo: prodotti per segmento, bonus Optima, ritenuta, compenso medio per contratto.
        Schema::create('history_totals', function (Blueprint $table) {
            $table->id();
            $table->string('kind', 20); // product | bonus | withholding | average
            $table->date('month')->nullable();
            $table->string('portfolio', 60)->nullable();
            $table->string('product', 20)->nullable(); // mobile | energia | gas | fibra | servizi
            $table->string('segment', 1)->nullable(); // c | b
            $table->integer('pieces')->default(0);
            $table->integer('cents')->default(0); // a Effepi
            $table->integer('shop_cents')->default(0); // al negozio (solo average)
            $table->index(['kind', 'month']);
        });

        // Clienti che hanno aderito a Sharers con un proprio sito, e ordini arrivati da quei siti.
        Schema::create('sharers_sites', function (Blueprint $table) {
            $table->id();
            $table->foreignId('data_import_id')->nullable()->constrained()->cascadeOnDelete();
            $table->foreignId('dealer_id')->nullable()->constrained()->nullOnDelete();
            $table->string('customer_name');
            $table->date('joined_at')->nullable()->index();
            $table->string('site', 190)->unique();
            $table->unsignedInteger('subscribers')->default(0);
            $table->timestamps();
        });

        Schema::create('sharers_site_orders', function (Blueprint $table) {
            $table->id();
            $table->foreignId('data_import_id')->nullable()->constrained()->cascadeOnDelete();
            $table->string('site', 190)->index();
            $table->date('ordered_at')->index();
            $table->string('number', 80)->nullable();
            $table->integer('amount_cents');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        foreach (['sharers_site_orders', 'sharers_sites', 'history_totals', 'history_months', 'history_shops'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
