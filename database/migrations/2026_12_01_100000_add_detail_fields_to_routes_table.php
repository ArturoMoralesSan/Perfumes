<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * "Detalle de la ruta": lugar, horarios, mapa y puntos por distancia
 * (salida, hidratación, retornos, meta).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('routes', function (Blueprint $table) {
            $table->string('location')->nullable()->after('description');
            $table->time('activation_time')->nullable()->after('location');
            $table->time('start_time')->nullable()->after('activation_time');
            $table->string('map_image')->nullable()->after('start_time');
            $table->string('map_embed_url', 2048)->nullable()->after('map_image');
            $table->string('maps_url', 2048)->nullable()->after('map_embed_url');
            $table->json('distances')->nullable()->after('maps_url');
        });
    }

    public function down(): void
    {
        Schema::table('routes', function (Blueprint $table) {
            $table->dropColumn([
                'location',
                'activation_time',
                'start_time',
                'map_image',
                'map_embed_url',
                'maps_url',
                'distances',
            ]);
        });
    }
};
