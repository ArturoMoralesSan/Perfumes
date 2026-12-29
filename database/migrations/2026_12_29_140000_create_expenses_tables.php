<?php

use App\Models\Link;
use App\Models\Menu;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/** Gastos de la sucursal: salen del efectivo de la caja y se restan en el cierre y el balance. */
return new class extends Migration
{
    private const PERMISSIONS = ['expenses.view', 'expenses.create', 'expenses.edit', 'expenses.delete', 'expense-types.manage'];

    public function up(): void
    {
        Schema::create('expense_types', function (Blueprint $table) {
            $table->id();
            $table->string('name', 100)->unique();
            $table->timestamps();
        });

        Schema::create('expenses', function (Blueprint $table) {
            $table->id();
            $table->foreignId('branch_id')->constrained('branches')->restrictOnDelete();
            $table->foreignId('expense_type_id')->constrained('expense_types')->restrictOnDelete();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete(); // quien lo registró
            $table->string('person_name'); // persona o comercio a quien se le pagó
            $table->decimal('amount', 10, 2);
            $table->date('date');
            $table->timestamps();

            $table->index(['branch_id', 'date']);
        });

        Schema::table('cash_closings', function (Blueprint $table) {
            $table->decimal('expenses_total', 12, 2)->default(0)->after('other_total');
        });

        DB::table('expense_types')->insert(array_map(
            fn (string $name) => ['name' => $name, 'created_at' => now(), 'updated_at' => now()],
            ['Agua', 'Bolsas y empaques', 'Comisiones', 'Gasolina', 'Limpieza', 'Luz', 'Mantenimiento', 'Nómina', 'Papelería', 'Renta', 'Teléfono', 'Otro'],
        ));

        // Se agregan aquí (y no solo en los seeders) para no volver a sincronizar los roles ni el menú ya configurados.
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        foreach (self::PERMISSIONS as $name) {
            Permission::firstOrCreate(['name' => $name, 'guard_name' => 'web']);
        }

        $roles = Role::query()->where('guard_name', 'web')->get()->keyBy('name');
        $roles->get('encargado')?->givePermissionTo(['expenses.view', 'expenses.create', 'expenses.edit']);
        $roles->get('vendedor')?->givePermissionTo(['expenses.view', 'expenses.create']);

        app(PermissionRegistrar::class)->forgetCachedPermissions();

        // En una instalación nueva el menú lo crea MenuSeeder.
        if (Menu::query()->exists()) {
            Menu::query()->where('order', '>=', 3)->increment('order');
            $menu = Menu::create(['name' => 'Gastos', 'icon' => 'Wallet', 'order' => 3, 'route' => null, 'is_submenu' => true]);

            foreach ([
                ['Registrar gasto', 'FilePlus', 'admin.expenses.create', 'expenses.create'],
                ['Lista de gastos', 'Receipt', 'admin.expenses.index', 'expenses.view'],
                ['Balance', 'Scale', 'admin.balance.index', 'expenses.view'],
                ['Tipos de gasto', 'Tag', 'admin.expense-types.index', 'expense-types.manage'],
            ] as $i => [$name, $icon, $route, $permission]) {
                Link::create([
                    'menu_id' => $menu->id, 'name' => $name, 'icon' => $icon, 'order' => $i + 1, 'route' => $route,
                    'permission_id' => Permission::findByName($permission, 'web')->id,
                ]);
            }
        }
    }

    public function down(): void
    {
        $menuIds = Link::query()->where('route', 'admin.expenses.index')->pluck('menu_id');
        Link::query()->whereIn('menu_id', $menuIds)->delete();
        Menu::query()->whereKey($menuIds)->delete();
        Permission::query()->whereIn('name', self::PERMISSIONS)->where('guard_name', 'web')->get()->each->delete();

        Schema::table('cash_closings', function (Blueprint $table) {
            $table->dropColumn('expenses_total');
        });
        Schema::dropIfExists('expenses');
        Schema::dropIfExists('expense_types');
    }
};
