<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Orden en que se toman los frascos según su lugar, después del que está "En uso". */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('fragrance_location_orders', function (Blueprint $table) {
            $table->id();
            $table->string('location', 20)->unique();
            $table->unsignedTinyInteger('position'); // 2, 3, 4… ("En uso" siempre es 1)
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('fragrance_location_orders');
    }
};
