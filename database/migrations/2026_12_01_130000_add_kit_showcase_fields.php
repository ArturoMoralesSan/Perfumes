<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * - Inclusiones (por distancia): ícono o foto opcional y la opción de
 *   destacarlas en la página principal.
 * - Kit de recuperación (por carrera): elementos con ícono o foto
 *   opcional, nombre y descripción.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('race_inclusions', function (Blueprint $table) {
            $table->string('icon', 40)->nullable()->after('type');
            $table->string('image')->nullable()->after('icon');
            $table->boolean('show_on_home')->default(false)->after('included');
        });

        Schema::create('race_recovery_items', function (Blueprint $table) {
            $table->id();

            $table->foreignId('race_id')
                ->constrained()
                ->cascadeOnDelete();

            $table->string('name', 120);
            $table->string('description')->nullable();
            $table->string('icon', 40)->nullable();
            $table->string('image')->nullable();
            $table->boolean('show_on_home')->default(false);
            $table->unsignedInteger('sort_order')->default(0);

            $table->timestamps();

            $table->index(['race_id', 'sort_order']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('race_recovery_items');

        Schema::table('race_inclusions', function (Blueprint $table) {
            $table->dropColumn(['icon', 'image', 'show_on_home']);
        });
    }
};
