<?php

namespace App\Support;

use App\Models\Branch;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;

/**
 * Reglas de visibilidad por sucursal:
 * - Usuarios con "branches.all" (SuperAdmin) ven todas y pueden filtrar.
 * - El resto solo ve su propia sucursal.
 */
class BranchAccess
{
    public static function all(User $user): bool
    {
        return $user->canAccessAllBranches();
    }

    /**
     * Sucursal a usar como filtro. null = todas (solo para quien puede verlas).
     */
    public static function filterId(Request $request): ?int
    {
        $user = $request->user();

        if (self::all($user)) {
            return $request->filled('branch_id') ? (int) $request->input('branch_id') : null;
        }

        return $user->branch_id ?? 0; // 0 = no ve nada si no tiene sucursal
    }

    /**
     * Sucursal obligatoria para operar (vender, cerrar, ajustar).
     */
    public static function operatingId(Request $request, ?int $requested = null): ?int
    {
        $user = $request->user();

        if (self::all($user)) {
            return $requested ?: ($user->branch_id ?: Branch::query()->where('is_active', true)->orderBy('id')->value('id'));
        }

        return $user->branch_id;
    }

    public static function ensure(User $user, ?int $branchId): void
    {
        if (self::all($user)) {
            return;
        }

        abort_if(! $branchId || $user->branch_id !== $branchId, 403, 'No tienes acceso a esta sucursal.');
    }

    public static function scope(Builder $query, ?int $branchId, string $column = 'branch_id'): Builder
    {
        return $branchId === null ? $query : $query->where($column, $branchId);
    }

    /**
     * Sucursales que el usuario puede elegir en filtros.
     */
    public static function branches(User $user): Collection
    {
        return Branch::query()
            ->when(! self::all($user), fn ($q) => $q->whereKey($user->branch_id ?? 0))
            ->orderBy('name')
            ->get(['id', 'name', 'code', 'is_active']);
    }
}
