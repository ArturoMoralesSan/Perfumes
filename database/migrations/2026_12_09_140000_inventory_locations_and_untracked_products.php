<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * - Productos que no llevan inventario: rellenos (líquido en la botella del cliente)
 *   y gramos de fragancia. Se venden sin descontar existencias.
 * - Existencias en dos lugares por sucursal: vitrina y cajón (cajón = total - vitrina).
 * - Se retira el precio "concentrado": la fragancia extra se cobra por gramos.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->boolean('track_stock')->default(true)->after('is_refillable');
        });

        DB::table('products')
            ->where('category', 'Rellenos')
            ->orWhere('unit', 'g')
            ->update(['track_stock' => false]);

        // Sin inventario no hay existencias que guardar.
        DB::table('branch_stocks')
            ->whereIn('product_id', DB::table('products')->where('track_stock', false)->select('id'))
            ->delete();

        Schema::table('branch_stocks', function (Blueprint $table) {
            $table->integer('showcase')->default(0)->after('stock'); // piezas en vitrina
        });

        Schema::table('inventory_movements', function (Blueprint $table) {
            $table->integer('showcase_change')->default(0)->after('stock_after'); // cambio en vitrina
        });

        Schema::table('sale_items', function (Blueprint $table) {
            $table->dropColumn('is_concentrated');
        });

        Schema::table('products', function (Blueprint $table) {
            $table->dropColumn('concentrated_price');
        });
    }

    public function down(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->decimal('concentrated_price', 10, 2)->nullable()->after('price');
        });

        Schema::table('sale_items', function (Blueprint $table) {
            $table->boolean('is_concentrated')->default(false)->after('aroma_id');
        });

        Schema::table('inventory_movements', function (Blueprint $table) {
            $table->dropColumn('showcase_change');
        });

        Schema::table('branch_stocks', function (Blueprint $table) {
            $table->dropColumn('showcase');
        });

        Schema::table('products', function (Blueprint $table) {
            $table->dropColumn('track_stock');
        });
    }
};
