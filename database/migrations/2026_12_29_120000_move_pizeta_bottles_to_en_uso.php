<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/** Se quita el lugar "Pizeta": todos sus frascos pasan a "En uso" (con los mismos gramos y notas). */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('fragrance_bottles')->where('location', 'pizeta_super')->update(['location' => 'en_uso']);
        DB::table('fragrance_location_orders')->where('location', 'pizeta_super')->delete();
    }

    public function down(): void
    {
        // No se puede deshacer: ya no se sabe cuáles frascos venían de Pizeta.
    }
};
