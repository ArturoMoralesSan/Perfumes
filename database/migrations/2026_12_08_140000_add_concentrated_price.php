<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Aroma concentrado: un envase rellenable puede venderse con el aroma más
 * concentrado a otro precio (opcional, lo decide el cliente).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->decimal('concentrated_price', 10, 2)->nullable()->after('price');
        });

        Schema::table('sale_items', function (Blueprint $table) {
            $table->boolean('is_concentrated')->default(false)->after('aroma_id');
        });
    }

    public function down(): void
    {
        Schema::table('sale_items', function (Blueprint $table) {
            $table->dropColumn('is_concentrated');
        });

        Schema::table('products', function (Blueprint $table) {
            $table->dropColumn('concentrated_price');
        });
    }
};
