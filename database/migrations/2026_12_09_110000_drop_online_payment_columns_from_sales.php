<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Sin pagos en línea: se quita la columna del checkout en línea de Mercado Pago
 * (heredada del sitio anterior). Los cobros con tarjeta en la terminal Point viven en point_payments.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasColumn('sales', 'mercadopago_order_id')) {
            Schema::table('sales', function (Blueprint $table) {
                $table->dropColumn('mercadopago_order_id');
            });
        }
    }

    public function down(): void
    {
        Schema::table('sales', function (Blueprint $table) {
            $table->string('mercadopago_order_id')->nullable()->unique()->after('folio');
        });
    }
};
