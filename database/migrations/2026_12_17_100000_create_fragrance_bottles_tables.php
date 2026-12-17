<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Inventario de fragancias en gramos.
 * - Cada frasco de fragancia es un registro con sus gramos y el lugar donde está.
 * - Cada producto con fragancia indica cuántos gramos lleva por pieza.
 * - Al vender se descuentan los gramos de los frascos; al cancelar se regresan.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('products', function (Blueprint $table) {
            // Gramos de fragancia por pieza (ej. RELLENO 30ML = 20 g). Los productos en gramos usan la cantidad.
            $table->decimal('fragrance_grams', 8, 2)->default(0)->after('is_refillable');
        });

        Schema::create('fragrance_bottles', function (Blueprint $table) {
            $table->id();
            $table->foreignId('branch_id')->constrained()->restrictOnDelete();
            $table->foreignId('aroma_id')->constrained('aromas')->restrictOnDelete();
            $table->string('location', 20)->default('nuevos'); // centro | pizeta_super | super | viejos | nuevos
            $table->decimal('grams', 10, 2)->default(0);       // gramos que quedan en el frasco
            $table->string('notes')->nullable();
            $table->timestamps();

            $table->index(['branch_id', 'aroma_id']);
        });

        Schema::create('fragrance_movements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('branch_id')->constrained()->restrictOnDelete();
            $table->foreignId('aroma_id')->constrained('aromas')->restrictOnDelete();
            $table->foreignId('fragrance_bottle_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('type', 20);                 // venta | cancelacion | entrada | ajuste | baja
            $table->decimal('grams', 10, 2);            // con signo: negativo = salida
            $table->decimal('grams_before', 10, 2);     // gramos del frasco antes
            $table->decimal('grams_after', 10, 2);      // gramos del frasco después
            $table->nullableMorphs('reference');
            $table->string('notes')->nullable();
            $table->timestamps();

            $table->index(['branch_id', 'aroma_id', 'created_at']);
        });

        Schema::table('sale_items', function (Blueprint $table) {
            // Gramos de fragancia que se descontaron por la línea.
            $table->decimal('fragrance_grams', 10, 2)->default(0)->after('aroma_id');
        });
    }

    public function down(): void
    {
        Schema::table('sale_items', function (Blueprint $table) {
            $table->dropColumn('fragrance_grams');
        });

        Schema::dropIfExists('fragrance_movements');
        Schema::dropIfExists('fragrance_bottles');

        Schema::table('products', function (Blueprint $table) {
            $table->dropColumn('fragrance_grams');
        });
    }
};
