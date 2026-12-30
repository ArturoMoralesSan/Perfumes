<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Perfumol (fijador): se maneja como una fragancia más, con sus frascos, lugares y gramos,
 * pero no se elige al vender. Cada producto rellenable indica cuántos gramos lleva.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('products', function (Blueprint $table) {
            // Gramos de perfumol por pieza; 0 = no lleva (no descuenta).
            $table->decimal('perfumol_grams', 8, 2)->default(0)->after('fragrance_grams');
        });

        DB::table('aromas')->insertOrIgnore([
            'code' => 'FIJ', 'name' => 'PERFUMOL', 'gender' => 'X', 'is_active' => true,
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    public function down(): void
    {
        // Si ya tiene frascos o historial se conserva.
        DB::table('aromas')->where('code', 'FIJ')
            ->whereNotIn('id', DB::table('fragrance_bottles')->select('aroma_id'))
            ->whereNotIn('id', DB::table('fragrance_movements')->select('aroma_id'))
            ->delete();

        Schema::table('products', function (Blueprint $table) {
            $table->dropColumn('perfumol_grams');
        });
    }
};
