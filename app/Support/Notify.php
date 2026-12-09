<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Support\Collection;
use Spatie\Permission\Exceptions\PermissionDoesNotExist;
use Spatie\Permission\Models\Role;

/**
 * Destinatarios de las notificaciones internas.
 */
class Notify
{
    /**
     * Quienes aprueban cancelaciones: SuperAdmin y cualquier rol con "cancellations.approve".
     */
    public static function approvers(): Collection
    {
        return self::active(self::withPermission('cancellations.approve'));
    }

    /**
     * Responsables del inventario de una sucursal: SuperAdmin, quien ve todas las
     * sucursales y el personal de la sucursal que puede dar entradas.
     */
    public static function inventoryManagers(int $branchId): Collection
    {
        $all = self::withPermission('branches.all');
        $branch = self::withPermission('inventory.entry')->where('branch_id', $branchId);

        return self::active($all->merge($branch));
    }

    /**
     * Quienes aprueban traspasos entre sucursales.
     */
    public static function transferApprovers(): Collection
    {
        return self::active(self::withPermission('transfers.approve'));
    }

    /**
     * Personal de la sucursal que maneja inventario (sin contar a quien ve todas).
     */
    public static function branchStaff(int $branchId): Collection
    {
        try {
            $users = User::permission('inventory.entry')->where('branch_id', $branchId)->get();
        } catch (PermissionDoesNotExist) {
            $users = new Collection;
        }

        return self::active($users);
    }

    private static function withPermission(string $permission): Collection
    {
        $users = self::superAdmins();

        try {
            $users = $users->merge(User::permission($permission)->get());
        } catch (PermissionDoesNotExist) {
            // permiso aún no sembrado
        }

        return $users;
    }

    private static function superAdmins(): Collection
    {
        if (! Role::query()->where('name', 'SuperAdmin')->exists()) {
            return new Collection;
        }

        return User::role('SuperAdmin')->get();
    }

    private static function active(Collection $users): Collection
    {
        return $users->unique('id')->filter(fn (User $u) => $u->is_active)->values();
    }
}
