<?php

namespace App\Services;

use App\Models\Expense;
use App\Models\SalePayment;
use App\Support\BranchAccess;
use App\Support\SalesFilters;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Balance: ventas vigentes menos gastos. Los gastos salen del efectivo.
 */
class BalanceService
{
    /** @param array{branch_id: ?int, seller_id: ?int, from: string, to: string} $filters */
    public function summary(array $filters): array
    {
        $sales = SalesFilters::sales($filters);

        $salesByDay = (clone $sales)
            ->select(DB::raw('DATE(sales.sold_at) AS day'), DB::raw('COUNT(CASE WHEN sales.total > 0 THEN 1 END) AS sales_count'), DB::raw('SUM(sales.total) AS total'))
            ->groupBy(DB::raw('DATE(sales.sold_at)'))
            ->get()->keyBy('day');

        $paidByDay = SalePayment::query()
            ->whereIn('sale_payments.sale_id', (clone $sales)->select('sales.id'))
            ->join('sales', 'sales.id', '=', 'sale_payments.sale_id')
            ->join('payment_methods', 'payment_methods.id', '=', 'sale_payments.payment_method_id')
            ->select(DB::raw('DATE(sales.sold_at) AS day'), 'payment_methods.code', DB::raw('SUM(sale_payments.amount) AS total'))
            ->groupBy(DB::raw('DATE(sales.sold_at)'), 'payment_methods.code')
            ->get()->groupBy('day');

        $expensesByDay = $this->expenses($filters)
            ->select(DB::raw('DATE(expenses.date) AS day'), DB::raw('SUM(expenses.amount) AS total'))
            ->groupBy(DB::raw('DATE(expenses.date)'))
            ->pluck('total', 'day');

        $days = $salesByDay->keys()->merge($expensesByDay->keys());

        // Un solo día siempre se muestra, aunque vaya en ceros.
        if ($filters['from'] === $filters['to']) {
            $days->push($filters['from']);
        }

        $rows = $days->unique()->sortDesc()->values()->map(function (string $day) use ($salesByDay, $paidByDay, $expensesByDay) {
            $paid = fn (string $code) => round((float) $paidByDay->get($day, collect())->where('code', $code)->sum('total'), 2);
            $sold = round((float) ($salesByDay->get($day)?->total ?? 0), 2);
            $spent = round((float) ($expensesByDay[$day] ?? 0), 2);

            return [
                'date' => $day,
                'sales_count' => (int) ($salesByDay->get($day)?->sales_count ?? 0),
                'cash' => $paid('cash'),
                'card' => $paid('card'),
                'transfer' => $paid('transfer'),
                'sales' => $sold,
                'expenses' => $spent,
                'total' => round($sold - $spent, 2),
                'cash_left' => round($paid('cash') - $spent, 2),
            ];
        });

        $sum = fn (string $key) => round((float) $rows->sum($key), 2);

        return [
            'days' => $rows->all(),
            'totals' => [
                'sales_count' => (int) $rows->sum('sales_count'),
                ...collect(['cash', 'card', 'transfer', 'sales', 'expenses', 'total', 'cash_left'])->mapWithKeys(fn ($k) => [$k => $sum($k)])->all(),
            ],
            'byType' => $this->expenses($filters)
                ->join('expense_types', 'expense_types.id', '=', 'expenses.expense_type_id')
                ->select('expense_types.id', 'expense_types.name', DB::raw('COUNT(*) AS count'), DB::raw('SUM(expenses.amount) AS total'))
                ->groupBy('expense_types.id', 'expense_types.name')
                ->orderByDesc('total')
                ->toBase()->get()
                ->map(fn ($r) => ['id' => $r->id, 'name' => $r->name, 'count' => (int) $r->count, 'total' => round((float) $r->total, 2)])
                ->all(),
        ];
    }

    /** Ventas por vendedor del periodo. */
    public function sellers(array $filters): Collection
    {
        return SalesFilters::sales($filters)
            ->leftJoin('users', 'users.id', '=', 'sales.seller_id')
            ->select(DB::raw("COALESCE(users.name, 'Sin vendedor') AS name"), DB::raw('SUM(sales.total) AS total'))
            ->groupBy('sales.seller_id', 'users.name')
            ->orderByDesc('total')
            ->toBase()->get();
    }

    public function expenses(array $filters): Builder
    {
        return Expense::query()->active()
            ->tap(fn ($q) => BranchAccess::scope($q, $filters['branch_id'], 'expenses.branch_id'))
            ->whereBetween('expenses.date', [$filters['from'], $filters['to']]);
    }
}
