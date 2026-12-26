<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\BranchStock;
use App\Models\CashClosing;
use App\Models\Sale;
use App\Models\SaleCancellationRequest;
use App\Models\SaleItem;
use App\Models\SalePayment;
use App\Models\StockTransfer;
use App\Models\User;
use App\Support\BranchAccess;
use App\Support\SalesFilters;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Panel principal (Resumen del día): ventas del periodo por vendedor, producto,
 * fragancia, forma de pago y sucursal, gráfica de ventas y alertas.
 * Sin permiso de reportes solo se ve el día de hoy.
 */
class PosDashboardController extends Controller
{
    public function index(Request $request): Response
    {
        $user = $request->user();
        $filters = SalesFilters::fromRequest($request);
        $sales = SalesFilters::sales($filters);
        $saleIds = (clone $sales)->select('sales.id');
        $branchId = $filters['branch_id'];
        $branches = BranchAccess::branches($user)->where('is_active', true)->values();
        $singleDay = $filters['from'] === $filters['to'];

        $bySeller = (clone $sales)
            ->leftJoin('users', 'users.id', '=', 'sales.seller_id')
            ->leftJoin(
                DB::raw('(SELECT sale_id, SUM(quantity) AS units FROM sale_items WHERE is_gift = 0 GROUP BY sale_id) si'),
                'si.sale_id', '=', 'sales.id'
            )
            ->select(
                'sales.seller_id',
                DB::raw("COALESCE(users.name, 'Sin vendedor') AS name"),
                DB::raw('COUNT(CASE WHEN sales.total > 0 THEN 1 END) AS sales_count'),
                DB::raw('COALESCE(SUM(si.units), 0) AS units'),
                DB::raw('SUM(sales.total) AS total'),
            )
            ->groupBy('sales.seller_id', 'users.name')
            ->orderByDesc('total')
            ->get();

        // Los obsequios se reportan aparte: no cuentan como piezas vendidas.
        $byProduct = SaleItem::query()
            ->whereIn('sale_id', $saleIds)
            ->where('sale_items.is_gift', false)
            ->join('products', 'products.id', '=', 'sale_items.product_id')
            ->select('products.id', 'products.code', 'products.name', 'products.category', 'products.unit',
                DB::raw('SUM(sale_items.quantity) AS units'), DB::raw('SUM(sale_items.subtotal) AS total'))
            ->groupBy('products.id', 'products.code', 'products.name', 'products.category', 'products.unit')
            ->orderByDesc('units')
            ->get();

        // Fragancias: piezas por envase y gramos vendidos en báscula de cada fragancia.
        $byAroma = SaleItem::query()
            ->whereIn('sale_id', $saleIds)
            ->where('sale_items.is_gift', false)
            ->whereNotNull('sale_items.aroma_id')
            ->join('aromas', 'aromas.id', '=', 'sale_items.aroma_id')
            ->join('products', 'products.id', '=', 'sale_items.product_id')
            ->select(
                'aromas.id', 'aromas.code', 'aromas.name', 'aromas.gender',
                DB::raw("SUM(CASE WHEN products.unit = 'g' THEN 0 ELSE sale_items.quantity END) AS units"),
                DB::raw("SUM(CASE WHEN products.unit = 'g' THEN sale_items.quantity ELSE 0 END) AS grams"),
                DB::raw('SUM(sale_items.subtotal) AS total'),
            )
            ->groupBy('aromas.id', 'aromas.code', 'aromas.name', 'aromas.gender')
            ->orderByDesc('units')
            ->orderByDesc('grams')
            ->get()
            ->map(fn ($r) => [...$r->toArray(), 'units' => (int) $r->units, 'grams' => (int) $r->grams, 'total' => round((float) $r->total, 2)]);

        $byPayment = SalePayment::query()
            ->whereIn('sale_id', $saleIds)
            ->join('payment_methods', 'payment_methods.id', '=', 'sale_payments.payment_method_id')
            ->select('payment_methods.name', 'payment_methods.code', DB::raw('COUNT(*) AS count'), DB::raw('SUM(sale_payments.amount) AS total'))
            ->groupBy('payment_methods.name', 'payment_methods.code', 'payment_methods.sort_order')
            ->orderBy('payment_methods.sort_order')
            ->get();
        $paid = fn (string $code) => round((float) ($byPayment->firstWhere('code', $code)?->total ?? 0), 2);

        // Por sucursal: ventas, piezas, formas de pago y (si es un solo día) si ya hizo su cierre.
        $branchPayments = SalePayment::query()
            ->whereIn('sale_id', $saleIds)
            ->join('sales', 'sales.id', '=', 'sale_payments.sale_id')
            ->join('payment_methods', 'payment_methods.id', '=', 'sale_payments.payment_method_id')
            ->select('sales.branch_id', 'payment_methods.code', DB::raw('SUM(sale_payments.amount) AS total'))
            ->groupBy('sales.branch_id', 'payment_methods.code')
            ->get()
            ->groupBy('branch_id');
        $closedIds = $singleDay
            ? CashClosing::query()->whereDate('closing_date', $filters['from'])->pluck('branch_id')->all()
            : [];
        $perBranch = (clone $sales)
            ->join('branches', 'branches.id', '=', 'sales.branch_id')
            ->leftJoin(
                DB::raw('(SELECT sale_id, SUM(quantity) AS units FROM sale_items WHERE is_gift = 0 GROUP BY sale_id) si'),
                'si.sale_id', '=', 'sales.id'
            )
            ->select('branches.id', 'branches.name', DB::raw('COUNT(CASE WHEN sales.total > 0 THEN 1 END) AS sales_count'),
                DB::raw('COALESCE(SUM(si.units), 0) AS units'), DB::raw('SUM(sales.total) AS total'))
            ->groupBy('branches.id', 'branches.name')
            ->get()
            ->keyBy('id');
        $visible = $branchId === null ? $branches : $branches->where('id', $branchId);
        $perBranch = $visible->map(fn ($b) => $perBranch->get($b->id) ?? (object) ['id' => $b->id, 'name' => $b->name, 'sales_count' => 0, 'units' => 0, 'total' => 0])
            ->concat($perBranch->except($visible->pluck('id')->all())->values())
            ->map(function ($b) use ($branchPayments, $closedIds, $singleDay) {
                $pay = $branchPayments->get($b->id, collect());
                $sum = fn (string $code) => round((float) $pay->where('code', $code)->sum('total'), 2);

                return [
                    'id' => $b->id,
                    'name' => $b->name,
                    'sales_count' => (int) $b->sales_count,
                    'units' => (int) $b->units,
                    'total' => round((float) $b->total, 2),
                    'cash' => $sum('cash'),
                    'card' => $sum('card'),
                    'transfer' => $sum('transfer'),
                    'closed' => $singleDay ? in_array($b->id, $closedIds) : null,
                ];
            })
            ->sortByDesc('total')
            ->values();

        $lowStock = BranchStock::query()
            ->whereIn('branch_stocks.branch_id', $visible->pluck('id'))
            ->join('products', 'products.id', '=', 'branch_stocks.product_id')
            ->join('branches', 'branches.id', '=', 'branch_stocks.branch_id')
            ->where('products.is_active', true)
            ->where('products.track_stock', true)
            ->whereNull('products.deleted_at')
            ->whereColumn('branch_stocks.stock', '<=', 'products.min_stock')
            ->orderBy('branch_stocks.stock')
            ->limit(10)
            ->get(['products.name as product', 'branches.name as branch', 'branch_stocks.stock', 'products.min_stock']);

        $pendingCancellations = SaleCancellationRequest::query()
            ->where('status', 'pending')
            ->tap(fn ($q) => BranchAccess::scope($q, $branchId))
            ->count();

        $pendingTransfers = StockTransfer::query()
            ->where('status', 'pending')
            ->when($branchId !== null, fn ($q) => $q->where(fn ($q) => $q->where('from_branch_id', $branchId)->orWhere('to_branch_id', $branchId)))
            ->count();

        $total = round((float) (clone $sales)->sum('total'), 2);
        $canReports = $user->can('reports.view');

        // Periodo anterior de la misma duración (ayer, semana previa…) para comparar.
        $days = Carbon::parse($filters['from'])->diffInDays(Carbon::parse($filters['to'])) + 1;
        $prevFilters = [
            ...$filters,
            'from' => Carbon::parse($filters['from'])->subDays($days)->toDateString(),
            'to' => Carbon::parse($filters['from'])->subDay()->toDateString(),
        ];
        $isToday = $singleDay && $filters['from'] === today()->toDateString();
        // Hoy va a medias: se compara con ayer hasta la misma hora.
        $prevSales = SalesFilters::sales($prevFilters)
            ->when($isToday, fn ($q) => $q->whereTime('sales.sold_at', '<=', now()->format('H:i:s')));

        return Inertia::render('admin/pos/Dashboard', [
            'filters' => $filters,
            'isToday' => $isToday,
            'totals' => [
                'sales' => (clone $sales)->where('sales.total', '>', 0)->count(),
                'total' => $total,
                'discount' => round((float) (clone $sales)->sum('discount'), 2),
                'units' => (int) SaleItem::query()->whereIn('sale_id', $saleIds)->where('is_gift', false)->sum('quantity'),
                'cancelled' => SalesFilters::cancelled($filters)->count(),
                'cash' => $paid('cash'),
                'card' => $paid('card'),
                'transfer' => $paid('transfer'),
            ],
            'previous' => [
                'from' => $prevFilters['from'],
                'to' => $prevFilters['to'],
                'total' => round((float) (clone $prevSales)->sum('total'), 2),
                'sales' => (clone $prevSales)->where('sales.total', '>', 0)->count(),
            ],
            'chart' => $this->chart($sales, $filters),
            'bySeller' => $bySeller,
            'byProduct' => $byProduct,
            'byAroma' => $byAroma,
            'gifts' => SaleItem::giftSummary($saleIds),
            'byPayment' => $byPayment,
            'perBranch' => $perBranch,
            'lowStock' => $lowStock,
            'pending' => ['cancellations' => $pendingCancellations, 'transfers' => $pendingTransfers],
            'branches' => $branches,
            'canAllBranches' => BranchAccess::all($user),
            'canReports' => $canReports,
            'sellers' => $canReports
                ? User::query()
                    ->whereIn('id', Sale::query()->whereNotNull('seller_id')->tap(fn ($q) => BranchAccess::scope($q, $branchId))->select('seller_id'))
                    ->orderBy('name')->get(['id', 'name'])
                : [],
            'hasBranch' => BranchAccess::all($user) || (bool) $user->branch_id,
        ]);
    }

    /**
     * Ventas por hora (un solo día) o por día (rango), con los huecos en cero.
     */
    private function chart($sales, array $filters): array
    {
        if ($filters['from'] === $filters['to']) {
            $rows = (clone $sales)
                ->select(DB::raw('HOUR(sold_at) AS k'), DB::raw('COUNT(CASE WHEN sales.total > 0 THEN 1 END) AS sales_count'), DB::raw('SUM(total) AS total'))
                ->groupBy(DB::raw('HOUR(sold_at)'))
                ->get()->keyBy('k');
            $hours = $rows->keys()->map(fn ($h) => (int) $h);
            $keys = range(min(9, $hours->min() ?? 9), max(21, $hours->max() ?? 21));
            $label = fn ($h) => sprintf('%02d:00', $h);
        } else {
            $rows = (clone $sales)
                ->select(DB::raw('DATE(sold_at) AS k'), DB::raw('COUNT(CASE WHEN sales.total > 0 THEN 1 END) AS sales_count'), DB::raw('SUM(total) AS total'))
                ->groupBy(DB::raw('DATE(sold_at)'))
                ->get()->keyBy('k');
            $keys = collect(Carbon::parse($filters['from'])->toPeriod($filters['to']))->map->toDateString()->all();
            $label = fn ($d) => Carbon::parse($d)->format('d/m');
        }

        return [
            'by' => $filters['from'] === $filters['to'] ? 'hour' : 'day',
            'points' => collect($keys)->map(fn ($k) => [
                'label' => $label($k),
                'sales' => (int) ($rows[$k]->sales_count ?? 0),
                'total' => round((float) ($rows[$k]->total ?? 0), 2),
            ])->values(),
        ];
    }
}
