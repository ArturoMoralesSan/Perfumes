<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Campo "Rellenable": el envase se llena con el aroma que elija el cliente.
 * Los productos no rellenables (cremas, atomizadores…) se venden cerrados.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->renameColumn('requires_aroma', 'is_refillable');
        });
    }

    public function down(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->renameColumn('is_refillable', 'requires_aroma');
        });
    }
};
