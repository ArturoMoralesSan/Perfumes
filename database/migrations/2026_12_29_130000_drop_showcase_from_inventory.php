<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Ya no se separa vitrina y cajón: toda la existencia de la sucursal es "General".
 * El total (stock) ya incluía ambos lugares, así que no cambia.
 */
return new class extends Migration
{
    public function up(): void
    {
        // Los pases entre vitrina y cajón se conservan en el historial como ajustes de 0 piezas.
        DB::table('inventory_movements')
            ->whereIn('type', ['a_vitrina', 'a_cajon'])
            ->update(['type' => 'ajuste']);

        Schema::table('inventory_movements', function (Blueprint $table) {
            $table->dropColumn('showcase_change');
        });

        Schema::table('branch_stocks', function (Blueprint $table) {
            $table->dropColumn('showcase');
        });
    }

    public function down(): void
    {
        Schema::table('branch_stocks', function (Blueprint $table) {
            $table->integer('showcase')->default(0)->after('stock');
        });

        Schema::table('inventory_movements', function (Blueprint $table) {
            $table->integer('showcase_change')->default(0)->after('stock_after');
        });
    }
};
