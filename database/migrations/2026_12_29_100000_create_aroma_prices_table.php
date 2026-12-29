<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Precios especiales por fragancia (ej. SANTAL 33: gramos extras a $18).
 * Si una fragancia no tiene precio para un producto, se cobra el precio normal del producto.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('aroma_prices', function (Blueprint $table) {
            $table->id();
            $table->foreignId('aroma_id')->constrained('aromas')->cascadeOnDelete();
            $table->foreignId('product_id')->constrained()->cascadeOnDelete();
            $table->decimal('price', 10, 2);
            $table->timestamps();

            $table->unique(['aroma_id', 'product_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('aroma_prices');
    }
};
