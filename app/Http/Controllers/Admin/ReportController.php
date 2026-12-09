<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\SalePayment;
use App\Models\User;
use App\Support\BranchAccess;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Reportes de ventas: por vendedor, producto, forma de pago, sucursal y día.
 */
class ReportController extends Controller
{
    public function index(Request $request): Response
    {
        $user = $request->user();
        [$filters, $sales] = $this->base($request);

        $saleIds = (clone $sales)->select('sales.id');

        $bySeller = (clone $sales)
            ->leftJoin('users', 'users.id', '=', 'sales.seller_id')
            ->leftJoin(
                DB::raw('(SELECT sale_id, SUM(quantity) AS units FROM sale_items GROUP BY sale_id) si'),
                'si.sale_id', '=', 'sales.id'
            )
            ->select(
                'sales.seller_id',
                DB::raw("COALESCE(users.name, 'Sin vendedor') AS name"),
                DB::raw('COUNT(sales.id) AS sales_count'),
                DB::raw('COALESCE(SUM(si.units), 0) AS units'),
                DB::raw('SUM(sales.total) AS total'),
            )
            ->groupBy('sales.seller_id', 'users.name')
            ->orderByDesc('total')
            ->get();

        $byProduct = SaleItem::query()
            ->whereIn('sale_id', $saleIds)
            ->join('products', 'products.id', '=', 'sale_items.product_id')
            ->select('products.id', 'products.code', 'products.name', 'products.category',
                DB::raw('SUM(sale_items.quantity) AS units'), DB::raw('SUM(sale_items.subtotal) AS total'))
            ->groupBy('products.id', 'products.code', 'products.name', 'products.category')
            ->orderByDesc('units')
            ->get();

        // Fragancias: piezas por envase y gramos extras vendidos de cada fragancia.
        $byAroma = SaleItem::query()
            ->whereIn('sale_id', $saleIds)
            ->whereNotNull('sale_items.aroma_id')
            ->join('aromas', 'aromas.id', '=', 'sale_items.aroma_id')
            ->join('products', 'products.id', '=', 'sale_items.product_id')
            ->select(
                'aromas.id', 'aromas.code', 'aromas.name', 'aromas.gender',
                DB::raw("SUM(CASE WHEN products.unit = 'g' THEN 0 ELSE sale_items.quantity END) AS units"),
                DB::raw("SUM(CASE WHEN products.unit = 'g' THEN sale_items.quantity ELSE 0 END) AS grams"),
                DB::raw('SUM(CASE WHEN sale_items.is_concentrated THEN sale_items.quantity ELSE 0 END) AS concentrated'),
                DB::raw('SUM(sale_items.subtotal) AS total'),
            )
            ->groupBy('aromas.id', 'aromas.code', 'aromas.name', 'aromas.gender')
            ->orderByDesc('units')
            ->orderByDesc('grams')
            ->get()
            ->map(fn ($r) => [...$r->toArray(), 'units' => (int) $r->units, 'grams' => (int) $r->grams, 'concentrated' => (int) $r->concentrated, 'total' => round((float) $r->total, 2)]);

        $byPayment = SalePayment::query()
            ->whereIn('sale_id', $saleIds)
            ->join('payment_methods', 'payment_methods.id', '=', 'sale_payments.payment_method_id')
            ->select('payment_methods.name', 'payment_methods.code', DB::raw('COUNT(*) AS count'), DB::raw('SUM(sale_payments.amount) AS total'))
            ->groupBy('payment_methods.name', 'payment_methods.code')
            ->orderByDesc('total')
            ->get();

        $byBranch = (clone $sales)
            ->join('branches', 'branches.id', '=', 'sales.branch_id')
            ->select('branches.name', DB::raw('COUNT(sales.id) AS sales_count'), DB::raw('SUM(sales.total) AS total'))
            ->groupBy('branches.name')
            ->orderByDesc('total')
            ->get();

        $byDay = (clone $sales)
            ->select(DB::raw('DATE(sold_at) AS day'), DB::raw('COUNT(id) AS sales_count'), DB::raw('SUM(total) AS total'))
            ->groupBy(DB::raw('DATE(sold_at)'))
            ->orderBy('day')
            ->get();

        return Inertia::render('admin/pos/reports/Index', [
            'filters' => $filters,
            'totals' => [
                'sales' => (clone $sales)->count(),
                'total' => round((float) (clone $sales)->sum('total'), 2),
                'discount' => round((float) (clone $sales)->sum('discount'), 2),
                'units' => (int) SaleItem::query()->whereIn('sale_id', $saleIds)->sum('quantity'),
                'cancelled' => $this->cancelledQuery($filters)->count(),
            ],
            'bySeller' => $bySeller,
            'byProduct' => $byProduct,
            'byPayment' => $byPayment,
            'byAroma' => $byAroma,
            'byBranch' => $byBranch,
            'byDay' => $byDay,
            'branches' => BranchAccess::branches($user),
            'canAllBranches' => BranchAccess::all($user),
            'sellers' => User::query()
                ->whereIn('id', Sale::query()->whereNotNull('seller_id')->tap(fn ($q) => BranchAccess::scope($q, $filters['branch_id']))->select('seller_id'))
                ->orderBy('name')
                ->get(['id', 'name']),
        ]);
    }

    /**
     * Exporta el detalle de ventas (una fila por producto vendido) a CSV.
     */
    public function export(Request $request): StreamedResponse
    {
        [$filters, $sales] = $this->base($request);

        $rows = SaleItem::query()
            ->whereIn('sale_id', (clone $sales)->select('sales.id'))
            ->with(['sale.branch:id,name', 'sale.seller:id,name', 'sale.payments.paymentMethod:id,name', 'product:id,code,name', 'aroma:id,code,name'])
            ->orderBy('sale_id')
            ->get();

        $name = "ventas_{$filters['from']}_{$filters['to']}.csv";

        return response()->streamDownload(function () use ($rows) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF"); // BOM para Excel
            fputcsv($out, ['Folio', 'Fecha', 'Sucursal', 'Vendedor', 'Código', 'Producto', 'Clave fragancia', 'Fragancia', 'Concentrado', 'Cantidad', 'Precio', 'Importe', 'Total venta', 'Formas de pago']);

            foreach ($rows as $item) {
                $sale = $item->sale;
                fputcsv($out, [
                    $sale->folio,
                    $sale->sold_at?->format('Y-m-d H:i'),
                    $sale->branch?->name,
                    $sale->seller?->name,
                    $item->product?->code,
                    $item->product?->name,
                    $item->aroma?->code,
                    $item->aroma?->name,
                    $item->is_concentrated ? 'Sí' : '',
                    $item->quantity,
                    $item->unit_price,
                    $item->subtotal,
                    $sale->total,
                    $sale->payments->map(fn ($p) => $p->paymentMethod?->name.' '.$p->amount)->implode(' | '),
                ]);
            }

            fclose($out);
        }, $name, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    private function base(Request $request): array
    {
        $filters = [
            'branch_id' => BranchAccess::filterId($request),
            'seller_id' => $request->integer('seller_id') ?: null,
            'from' => $request->input('from', today()->startOfMonth()->toDateString()),
            'to' => $request->input('to', today()->toDateString()),
        ];

        $sales = Sale::query()
            ->whereNotNull('sales.branch_id')
            ->where('sales.status', '!=', 'cancelled')
            ->tap(fn ($q) => $this->apply($q, $filters));

        return [$filters, $sales];
    }

    private function cancelledQuery(array $filters): Builder
    {
        return Sale::query()
            ->whereNotNull('sales.branch_id')
            ->where('sales.status', 'cancelled')
            ->tap(fn ($q) => $this->apply($q, $filters));
    }

    private function apply(Builder $q, array $filters): void
    {
        $q->when($filters['branch_id'] !== null, fn ($q) => $q->where('sales.branch_id', $filters['branch_id']))
            ->when($filters['seller_id'], fn ($q, $id) => $q->where('sales.seller_id', $id))
            ->whereDate('sales.sold_at', '>=', $filters['from'])
            ->whereDate('sales.sold_at', '<=', $filters['to']);
    }
}
