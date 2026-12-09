<?php

namespace App\Support;

use App\Models\Sale;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;

/**
 * Filtros de ventas compartidos por el Panel, el CSV y los PDF:
 * sucursal, vendedor y rango de fechas (por defecto hoy).
 * Sin permiso de reportes solo se consulta el día de hoy y sin filtro de vendedor.
 */
class SalesFilters
{
    public static function fromRequest(Request $request): array
    {
        $full = $request->user()->can('reports.view');
        $from = $full ? $request->date('from')?->toDateString() : null;
        $to = $full ? $request->date('to')?->toDateString() : null;
        $from ??= today()->toDateString();
        $to ??= today()->toDateString();

        if ($from > $to) {
            [$from, $to] = [$to, $from];
        }

        return [
            'branch_id' => BranchAccess::filterId($request),
            'seller_id' => $full ? ($request->integer('seller_id') ?: null) : null,
            'from' => $from,
            'to' => $to,
        ];
    }

    /** Ventas vigentes (no canceladas) que cumplen los filtros. */
    public static function sales(array $filters): Builder
    {
        return self::apply(Sale::query()->where('sales.status', '!=', 'cancelled'), $filters);
    }

    public static function cancelled(array $filters): Builder
    {
        return self::apply(Sale::query()->where('sales.status', 'cancelled'), $filters);
    }

    private static function apply(Builder $q, array $filters): Builder
    {
        return $q->whereNotNull('sales.branch_id')
            ->when($filters['branch_id'] !== null, fn ($q) => $q->where('sales.branch_id', $filters['branch_id']))
            ->when($filters['seller_id'], fn ($q, $id) => $q->where('sales.seller_id', $id))
            ->whereDate('sales.sold_at', '>=', $filters['from'])
            ->whereDate('sales.sold_at', '<=', $filters['to']);
    }
}
