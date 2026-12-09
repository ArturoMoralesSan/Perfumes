<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Se retira la integración con Mercado Pago Point: la tarjeta se cobra en la
 * terminal bancaria (Inbursa) y en el punto de venta se captura monto y referencia.
 * Limpia lo que haya quedado en bases donde ya se había instalado.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::dropIfExists('point_payments');

        foreach (['mp_terminal_enabled', 'mp_terminal_id'] as $column) {
            if (Schema::hasColumn('branches', $column)) {
                Schema::table('branches', fn (Blueprint $table) => $table->dropColumn($column));
            }
        }

        if (Schema::hasTable('links')) {
            DB::table('links')->where('route', 'admin.terminal.settings')->delete();
        }

        if (Schema::hasTable('permissions')) {
            $id = DB::table('permissions')->where('name', 'terminal.settings')->value('id');

            if ($id) {
                DB::table('role_has_permissions')->where('permission_id', $id)->delete();
                DB::table('model_has_permissions')->where('permission_id', $id)->delete();
                DB::table('permissions')->where('id', $id)->delete();
            }
        }
    }

    public function down(): void
    {
        // Sin reversa: la integración se eliminó del código.
    }
};
