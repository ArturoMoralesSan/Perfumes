<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Obsequios (muestras gratis, cortesías): líneas de venta en $0 que sí descuentan inventario y fragancia.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sale_items', function (Blueprint $table) {
            $table->boolean('is_gift')->default(false)->after('subtotal');
            $table->string('gift_reason')->nullable()->after('is_gift');
        });

        // Se agrega aquí (y no solo en el seeder) para no volver a sincronizar los roles ya configurados.
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $permission = Permission::firstOrCreate(['name' => 'sales.gift', 'guard_name' => 'web']);

        Role::query()
            ->whereIn('name', ['encargado', 'vendedor'])
            ->where('guard_name', 'web')
            ->get()
            ->each(fn (Role $role) => $role->givePermissionTo($permission));

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        Permission::query()->where('name', 'sales.gift')->where('guard_name', 'web')->first()?->delete();

        Schema::table('sale_items', function (Blueprint $table) {
            $table->dropColumn(['is_gift', 'gift_reason']);
        });
    }
};
