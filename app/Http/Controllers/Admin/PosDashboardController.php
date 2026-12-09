<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\BranchStock;
use App\Models\CashClosing;
use App\Models\SaleCancellationRequest;
use App\Models\StockTransfer;
use App\Services\CashClosingService;
use App\Support\BranchAccess;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Panel principal: ventas del día y alertas.
 */
class PosDashboardController extends Controller
{
    public function index(Request $request, CashClosingService $service): Response
    {
        $user = $request->user();
        $branchId = BranchAccess::filterId($request);
        $branches = BranchAccess::branches($user)->where('is_active', true)->values();
        $visible = $branchId === null ? $branches : $branches->where('id', $branchId)->values();

        $today = today()->toImmutable();

        // Resumen del día por sucursal y combinado
        $perBranch = $visible->map(function ($branch) use ($service, $today) {
            $s = $service->summary($branch->id, $today);

            return [
                'id' => $branch->id,
                'name' => $branch->name,
                'closed' => CashClosing::query()->where('branch_id', $branch->id)->whereDate('closing_date', $today)->exists(),
                ...$s,
            ];
        });

        $sellers = $perBranch->flatMap(fn ($b) => collect($b['seller_totals'])->map(fn ($s) => [...$s, 'branch' => $b['name']]))
            ->sortByDesc('total')->values();

        $products = $perBranch->flatMap(fn ($b) => $b['products'])
            ->groupBy('id')
            ->map(fn ($g) => ['name' => $g->first()['name'], 'quantity' => $g->sum('quantity'), 'total' => $g->sum('total')])
            ->sortByDesc('quantity')->take(8)->values();

        $lowStock = BranchStock::query()
            ->whereIn('branch_stocks.branch_id', $visible->pluck('id'))
            ->join('products', 'products.id', '=', 'branch_stocks.product_id')
            ->join('branches', 'branches.id', '=', 'branch_stocks.branch_id')
            ->where('products.is_active', true)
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

        return Inertia::render('admin/pos/Dashboard', [
            'today' => $today->toDateString(),
            'totals' => [
                'total_sales' => round($perBranch->sum('total_sales'), 2),
                'sales_count' => $perBranch->sum('sales_count'),
                'items_count' => $perBranch->sum('items_count'),
                'cancelled_count' => $perBranch->sum('cancelled_count'),
                'cash_total' => round($perBranch->sum('cash_total'), 2),
                'card_total' => round($perBranch->sum('card_total'), 2),
                'transfer_total' => round($perBranch->sum('transfer_total'), 2),
                'other_total' => round($perBranch->sum('other_total'), 2),
            ],
            'perBranch' => $perBranch->map(fn ($b) => collect($b)->only(['id', 'name', 'closed', 'total_sales', 'sales_count', 'items_count', 'cash_total', 'card_total', 'transfer_total']))->values(),
            'sellers' => $sellers,
            'products' => $products,
            'lowStock' => $lowStock,
            'pending' => ['cancellations' => $pendingCancellations, 'transfers' => $pendingTransfers],
            'branches' => $branches,
            'canAllBranches' => BranchAccess::all($user),
            'filters' => ['branch_id' => $branchId],
            'hasBranch' => BranchAccess::all($user) || (bool) $user->branch_id,
        ]);
    }
}
