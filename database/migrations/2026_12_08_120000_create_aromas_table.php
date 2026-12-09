<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Aromas (esencias): cada envase vendido se llena con un aroma.
 * Clave: M = caballero, F = dama, MF = unisex.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('aromas', function (Blueprint $table) {
            $table->id();
            $table->string('code', 20)->unique();      // ej. M1092
            $table->string('name');                    // ej. EROS
            $table->string('gender', 2)->default('F'); // M | F | MF
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->index('name');
        });

        Schema::table('products', function (Blueprint $table) {
            // El punto de venta pide aroma para este producto (envases, rellenos, gramos…)
            $table->boolean('requires_aroma')->default(false)->after('unit');
        });

        Schema::table('sale_items', function (Blueprint $table) {
            $table->foreignId('aroma_id')->nullable()->after('product_id')
                ->constrained('aromas')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('sale_items', function (Blueprint $table) {
            $table->dropConstrainedForeignId('aroma_id');
        });

        Schema::table('products', function (Blueprint $table) {
            $table->dropColumn('requires_aroma');
        });

        Schema::dropIfExists('aromas');
    }
};
