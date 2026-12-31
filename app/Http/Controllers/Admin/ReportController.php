<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Branch;
use App\Models\Product;
use App\Models\SaleItem;
use App\Models\User;
use App\Support\SalesFilters;
use App\Support\SellerNotes;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response as HttpResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Descargas de ventas (CSV y PDF) con los filtros del Panel.
 */
class ReportController extends Controller
{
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
            fputcsv($out, ['Folio', 'Fecha', 'Sucursal', 'Vendedor', 'Código', 'Producto', 'Clave fragancia', 'Fragancia', 'Cantidad', 'Precio', 'Importe', 'Total venta', 'Formas de pago', 'Obsequio', 'Motivo del obsequio']);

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
                    $item->quantity,
                    $item->unit_price,
                    $item->subtotal,
                    $sale->total,
                    $sale->payments->map(fn ($p) => $p->paymentMethod?->name.' '.$p->amount)->implode(' | '),
                    $item->is_gift ? 'Sí' : '',
                    $item->gift_reason,
                ]);
            }

            fclose($out);
        }, $name, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /**
     * Reporte PDF de vendedores o de lo más vendido.
     * Respeta los filtros del reporte; product_id limita el reporte a un producto.
     */
    public function pdf(Request $request): HttpResponse
    {
        $type = $request->input('type') === 'products' ? 'products' : 'sellers';
        [$filters, $sales] = $this->base($request);
        $productId = $request->integer('product_id') ?: null;

        $allItems = SaleItem::query()
            ->whereIn('sale_id', (clone $sales)->select('sales.id'))
            ->when($productId, fn ($q, $id) => $q->where('product_id', $id))
            ->with([...SellerNotes::RELATIONS, 'sale.branch:id,name'])
            ->get()
            ->sortBy(fn ($i) => $i->sale->sold_at)
            ->values();
        // Los obsequios no cuentan como venta; solo se muestran dentro de las notas por vendedor.
        $items = $allItems->where('is_gift', false)->values();

        // Por vendedor: cada nota con sus productos. Con un solo producto, la nota solo suma ese producto.
        $sellers = SellerNotes::group($allItems, ! $productId);

        // Lo más vendido: ranking por producto y cada venta con su fecha y hora.
        $products = $items->groupBy('product_id')
            ->map(fn ($rows) => [
                'code' => $rows->first()->product?->code,
                'name' => $rows->first()->product?->name,
                'category' => $rows->first()->product?->category,
                'unit' => $rows->first()->product?->unit,
                'units' => $rows->sum('quantity'),
                'total' => $rows->sum('subtotal'),
                'first' => $rows->first()->sale->sold_at,
                'last' => $rows->last()->sale->sold_at,
                'days' => $rows->groupBy(fn ($i) => $i->sale->sold_at->toDateString())->map(fn ($r, $day) => [
                    'day' => $day,
                    'units' => $r->sum('quantity'),
                    'total' => $r->sum('subtotal'),
                ])->values(),
                'lines' => $rows->map(fn ($i) => [
                    'at' => $i->sale->sold_at,
                    'folio' => $i->sale->folio,
                    'seller' => $i->sale->seller?->name ?? 'Sin vendedor',
                    'branch' => $i->sale->branch?->name,
                    'aroma' => $i->aroma?->label(),
                    'units' => $i->quantity,
                    'total' => $i->subtotal,
                ]),
            ])
            ->sortByDesc('units')
            ->values();

        $pdf = Pdf::loadView('pos.report', [
            'appName' => config('app.name'),
            'type' => $type,
            'filters' => $filters,
            'branch' => $filters['branch_id'] ? Branch::find($filters['branch_id'])?->name : 'Todas las sucursales',
            'seller' => $filters['seller_id'] ? User::find($filters['seller_id'])?->name : null,
            'product' => $productId ? Product::find($productId)?->name : null,
            'totals' => [
                'sales' => $type === 'sellers' ? $sellers->sum('sales') : $items->pluck('sale_id')->unique()->count(),
                'gifts' => $sellers->sum('gifts'),
                'units' => $items->sum('quantity'),
                'total' => $type === 'sellers' ? $sellers->sum('total') : $items->sum('subtotal'),
            ],
            'sellers' => $sellers,
            'payments' => $productId ? collect() : SellerNotes::payments($allItems),
            'products' => $products,
            'showLines' => $type === 'products' && ($productId || $filters['from'] === $filters['to']),
        ])->setPaper('letter');

        $name = ($type === 'products' ? 'mas_vendido' : 'vendedores')."_{$filters['from']}_{$filters['to']}.pdf";

        return $request->boolean('download') ? $pdf->download($name) : $pdf->stream($name);
    }

    private function base(Request $request): array
    {
        $filters = SalesFilters::fromRequest($request);

        return [$filters, SalesFilters::sales($filters)];
    }
}
