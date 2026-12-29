<?php

namespace Database\Seeders;

use App\Models\Link;
use App\Models\Menu;
use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Permission;

class MenuSeeder extends Seeder
{
    public function run(): void
    {
        // Se reconstruye el menú completo del sistema de perfumería.
        Link::query()->delete();
        Menu::query()->delete();

        Menu::create([
            'name' => 'Panel',
            'icon' => 'LayoutDashboard',
            'order' => 1,
            'route' => 'admin.dashboard',
            'is_submenu' => false,
        ]);

        $this->menu('Ventas', 'ShoppingCart', 2, [
            ['Punto de venta', 'ScanBarcode', 'admin.pos.index', 'sales.create'],
            ['Ventas realizadas', 'Receipt', 'admin.sales.index', 'sales.view'],
            ['Cierres del día', 'Calculator', 'admin.closings.index', 'closings.view'],
            ['Cancelaciones', 'Ban', 'admin.cancellations.index', 'cancellations.view'],
        ]);

        $this->menu('Gastos', 'Wallet', 3, [
            ['Registrar gasto', 'FilePlus', 'admin.expenses.create', 'expenses.create'],
            ['Lista de gastos', 'Receipt', 'admin.expenses.index', 'expenses.view'],
            ['Balance', 'Scale', 'admin.balance.index', 'expenses.view'],
            ['Tipos de gasto', 'Tag', 'admin.expense-types.index', 'expense-types.manage'],
        ]);

        $this->menu('Inventario', 'Boxes', 4, [
            ['Existencias', 'Package', 'admin.inventory.index', 'inventory.view'],
            ['Fragancias', 'Droplets', 'admin.fragrance-stock.index', 'inventory.view'],
            ['Entradas y ajustes', 'PackagePlus', 'admin.inventory.entry', 'inventory.entry'],
            ['Movimientos', 'History', 'admin.inventory.movements', 'inventory.movements'],
            ['Traspasos', 'ArrowLeftRight', 'admin.transfers.index', 'transfers.view'],
            ['Productos / envases', 'SprayCan', 'admin.products.index', 'products.view'],
        ]);

        $this->menu('Administración', 'Settings', 5, [
            ['Sucursales', 'Store', 'admin.branches.index', 'branches.view'],
            ['Formas de pago', 'CreditCard', 'admin.payment-methods.index', 'payment-methods.view'],
            ['Usuarios', 'Users', 'admin.users.index', 'users.view'],
            ['Roles', 'Shield', 'admin.roles.index', 'roles.view'],
            ['Permisos', 'KeyRound', 'admin.permissions.index', 'permissions.view'],
        ]);
    }

    private function menu(string $name, string $icon, int $order, array $links): void
    {
        $menu = Menu::create([
            'name' => $name,
            'icon' => $icon,
            'order' => $order,
            'route' => null,
            'is_submenu' => true,
        ]);

        foreach ($links as $i => [$label, $linkIcon, $route, $permission]) {
            Link::create([
                'menu_id' => $menu->id,
                'name' => $label,
                'icon' => $linkIcon,
                'order' => $i + 1,
                'route' => $route,
                'permission_id' => Permission::where('name', $permission)->where('guard_name', 'web')->value('id'),
            ]);
        }
    }
}
