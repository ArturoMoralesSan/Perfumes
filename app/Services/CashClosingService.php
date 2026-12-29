<?php

namespace App\Services;

use App\Models\Expense;
use App\Models\PaymentMethod;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\SalePayment;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;

/**
 * Calcula el resumen de ventas de una sucursal en un día.
 */
class CashClosingService
{
    public function summary(int $branchId, CarbonInterface $date): array
    {
        $start = $date->copy()->startOfDay();
        $end = $date->copy()->endOfDay();

        $base = Sale::query()
            ->where('sales.branch_id', $branchId)
            ->whereBetween('sales.sold_at', [$start, $end]);

        $completed = (clone $base)->where('sales.status', '!=', 'cancelled');

        $saleIds = (clone $completed)->pluck('sales.id');

        $payments = SalePayment::query()
            ->whereIn('sale_id', $saleIds)
            ->select('payment_method_id', DB::raw('SUM(amount) as total'), DB::raw('COUNT(*) as count'))
            ->groupBy('payment_method_id')
            ->get()
            ->keyBy('payment_method_id');

        $methods = PaymentMethod::query()->orderBy('sort_order')->get(['id', 'name', 'code']);

        $paymentTotals = $methods
            ->map(fn ($m) => [
                'payment_method_id' => $m->id,
                'name' => $m->name,
                'code' => $m->code,
                'count' => (int) ($payments[$m->id]->count ?? 0),
                'total' => round((float) ($payments[$m->id]->total ?? 0), 2),
            ])
            ->filter(fn ($row) => $row['count'] > 0 || in_array($row['code'], ['cash', 'card', 'transfer'], true))
            ->values()
            ->all();

        $byCode = collect($paymentTotals)->keyBy('code');
        $cash = (float) ($byCode['cash']['total'] ?? 0);
        $card = (float) ($byCode['card']['total'] ?? 0);
        $transfer = (float) ($byCode['transfer']['total'] ?? 0);
        $paidTotal = collect($paymentTotals)->sum('total');

        $sellerTotals = (clone $completed)
            ->leftJoin('users', 'users.id', '=', 'sales.seller_id')
            ->leftJoin(
                DB::raw('(SELECT sale_id, SUM(quantity) AS units FROM sale_items WHERE is_gift = 0 GROUP BY sale_id) si'),
                'si.sale_id', '=', 'sales.id'
            )
            ->select(
                'sales.seller_id',
                DB::raw("COALESCE(users.name, 'Sin vendedor') as name"),
                DB::raw('COUNT(CASE WHEN sales.total > 0 THEN 1 END) as sales_count'),
                DB::raw('COALESCE(SUM(si.units), 0) as units'),
                DB::raw('SUM(sales.total) as total'),
            )
            ->groupBy('sales.seller_id', 'users.name')
            ->orderByDesc('total')
            ->get()
            ->map(fn ($row) => [
                'seller_id' => $row->seller_id,
                'name' => $row->name,
                'sales_count' => (int) $row->sales_count,
                'items_count' => (int) $row->units,
                'total' => round((float) $row->total, 2),
            ])
            ->all();

        // Los obsequios van aparte: no cuentan como piezas vendidas.
        $products = SaleItem::query()
            ->whereIn('sale_id', $saleIds)
            ->where('sale_items.is_gift', false)
            ->join('products', 'products.id', '=', 'sale_items.product_id')
            ->select('products.id', 'products.name', 'products.unit', DB::raw('SUM(sale_items.quantity) as quantity'), DB::raw('SUM(sale_items.subtotal) as total'))
            ->groupBy('products.id', 'products.name', 'products.unit')
            ->orderByDesc('quantity')
            ->get()
            ->map(fn ($r) => ['id' => $r->id, 'name' => $r->name, 'unit' => $r->unit, 'quantity' => (int) $r->quantity, 'total' => round((float) $r->total, 2)])
            ->all();

        // Los gastos salen del efectivo de la caja.
        $expenses = Expense::query()->active()
            ->where('branch_id', $branchId)
            ->whereDate('date', $date)
            ->with(['type:id,name', 'user:id,name'])
            ->orderBy('id')
            ->get()
            ->map(fn (Expense $e) => [
                'id' => $e->id,
                'type' => $e->type?->name,
                'person_name' => $e->person_name,
                'user' => $e->user?->name,
                'amount' => (float) $e->amount,
            ]);

        return [
            'date' => $date->toDateString(),
            'sales_count' => (clone $completed)->where('sales.total', '>', 0)->count(),
            'cancelled_count' => (clone $base)->where('sales.status', 'cancelled')->count(),
            'items_count' => (int) SaleItem::query()->whereIn('sale_id', $saleIds)->where('is_gift', false)->sum('quantity'),
            'total_sales' => round((float) (clone $completed)->sum('sales.total'), 2),
            'total_discount' => round((float) (clone $completed)->sum('sales.discount'), 2),
            'cash_total' => round($cash, 2),
            'card_total' => round($card, 2),
            'transfer_total' => round($transfer, 2),
            'other_total' => round($paidTotal - $cash - $card - $transfer, 2),
            'expenses_total' => round((float) $expenses->sum('amount'), 2),
            'expenses' => $expenses->all(),
            'payment_totals' => $paymentTotals,
            'seller_totals' => $sellerTotals,
            'products' => $products,
            'gifts' => SaleItem::giftSummary($saleIds),
        ];
    }
}
