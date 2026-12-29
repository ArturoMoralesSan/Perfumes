<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

class RolesAndPermissionsSeeder extends Seeder
{
    public function run(): void
    {
        app()[PermissionRegistrar::class]->forgetCachedPermissions();

        $permissions = [
            'dashboard.view',

            // Ventas físicas
            'sales.view',
            'sales.create',          // punto de venta
            'sales.discount',        // aplicar descuentos
            'sales.gift',            // dar productos de obsequio (muestras gratis)
            'sales.assign-seller',   // registrar la venta a nombre de otro vendedor
            'sales.cancel-request',  // solicitar cancelación

            // Cancelaciones
            'cancellations.view',
            'cancellations.approve',

            // Cierres diarios
            'closings.view',
            'closings.create',
            'closings.reopen',

            // Gastos y balance
            'expenses.view', 'expenses.create', 'expenses.edit', 'expenses.delete',
            'expenses.cancel-request', // solicitar cancelación
            'expense-types.manage',

            // Inventario
            'inventory.view',
            'inventory.movements',
            'inventory.entry',       // entradas, ajustes y mermas

            // Traspasos
            'transfers.view',
            'transfers.create',
            'transfers.approve',

            // Reportes
            'reports.view',

            // Catálogos
            'products.view', 'products.create', 'products.edit', 'products.delete',
            'fragancias.view', 'fragancias.create', 'fragancias.edit', 'fragancias.delete',
            'branches.view', 'branches.create', 'branches.edit',
            'branches.all',          // ver y operar todas las sucursales
            'payment-methods.view', 'payment-methods.create', 'payment-methods.edit', 'payment-methods.delete',

            // Seguridad
            'users.view', 'users.create', 'users.edit', 'users.delete',
            'roles.view', 'roles.create', 'roles.edit', 'roles.delete',
            'permissions.view', 'permissions.create', 'permissions.edit', 'permissions.delete',
        ];

        foreach ($permissions as $permission) {
            Permission::firstOrCreate(['name' => $permission, 'guard_name' => 'web']);
        }

        // SuperAdmin: acceso total mediante Gate::before (ve todas las sucursales y aprueba).
        Role::firstOrCreate(['name' => 'SuperAdmin', 'guard_name' => 'web'])->syncPermissions([]);

        // Encargado de sucursal: opera su sucursal, solicita cancelaciones y traspasos.
        Role::firstOrCreate(['name' => 'encargado', 'guard_name' => 'web'])->syncPermissions([
            'dashboard.view',
            'sales.view', 'sales.create', 'sales.discount', 'sales.gift', 'sales.assign-seller', 'sales.cancel-request',
            'cancellations.view',
            'closings.view', 'closings.create',
            'expenses.view', 'expenses.create', 'expenses.edit', 'expenses.cancel-request',
            'inventory.view', 'inventory.movements', 'inventory.entry',
            'transfers.view', 'transfers.create',
            'reports.view',
            'products.view',
            'fragancias.view', 'fragancias.create', 'fragancias.edit',
        ]);

        // Vendedor: vende, consulta existencias de su sucursal y solicita cancelaciones.
        Role::firstOrCreate(['name' => 'vendedor', 'guard_name' => 'web'])->syncPermissions([
            'dashboard.view',
            'sales.view', 'sales.create', 'sales.gift', 'sales.cancel-request',
            'closings.view', 'closings.create',
            'expenses.view', 'expenses.create', 'expenses.cancel-request',
            'inventory.view',
        ]);

        app()[PermissionRegistrar::class]->forgetCachedPermissions();
    }
}
