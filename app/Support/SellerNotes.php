<?php

namespace App\Support;

use App\Models\SaleItem;
use Illuminate\Support\Collection;

/**
 * Ventas agrupadas por vendedor y nota para los PDF de vendedores y de cierre.
 * Los obsequios se muestran en su nota, pero no cuentan como venta ni como piezas.
 */
class SellerNotes
{
    public const RELATIONS = [
        'sale:id,folio,sold_at,seller_id,branch_id,discount,total',
        'sale.seller:id,name',
        'sale.payments.paymentMethod:id,name',
        'product:id,code,name,category,unit',
        'aroma:id,code,name',
    ];

    /**
     * @param  Collection<int, SaleItem>  $items  Con RELATIONS cargadas y en orden de venta.
     * @param  bool  $complete  false si solo vienen algunos productos de cada nota: no se aplica el descuento ni se suman pagos.
     */
    public static function group(Collection $items, bool $complete = true): Collection
    {
        return $items->groupBy(fn ($i) => $i->sale->seller?->name ?? 'Sin vendedor')
            ->map(function ($rows, $name) use ($complete) {
                $notes = $rows->groupBy('sale_id')->map(fn ($lines) => self::note($lines, $complete))->values();

                return [
                    'name' => $name,
                    'sales' => $notes->where('total', '>', 0)->count(),
                    'gifts' => $notes->where('total', '<=', 0)->count(), // notas en $0
                    'units' => $rows->where('is_gift', false)->sum('quantity'),
                    'total' => round($notes->sum('total'), 2),
                    'payments' => $complete ? self::payments($rows) : collect(),
                    'notes' => $notes,
                ];
            })
            ->sortByDesc('total')
            ->values();
    }

    /** Total cobrado por forma de pago (una vez por nota). */
    public static function payments(Collection $items): Collection
    {
        return $items->pluck('sale')->unique('id')
            ->flatMap(fn ($sale) => $sale->payments)
            ->groupBy(fn ($p) => $p->paymentMethod?->name ?? 'Otro')
            ->map(fn ($r) => round($r->sum('amount'), 2))
            ->sortDesc();
    }

    private static function note(Collection $lines, bool $complete): array
    {
        $sale = $lines->first()->sale;
        $discount = $complete ? (float) $sale->discount : 0.0;

        return [
            'at' => $sale->sold_at,
            'folio' => $sale->folio,
            'discount' => $discount,
            'total' => round($lines->sum('subtotal') - $discount, 2),
            'payments' => $sale->payments->map(fn ($p) => [
                'name' => $p->paymentMethod?->name ?? 'Otro',
                'amount' => $p->amount,
            ]),
            'lines' => $lines->map(fn ($i) => [
                'product' => $i->product?->name,
                'aroma' => $i->aroma?->label(),
                'unit' => $i->product?->unit,
                'units' => $i->quantity,
                'total' => $i->subtotal,
                'gift' => $i->is_gift,
            ])->values(),
        ];
    }
}
