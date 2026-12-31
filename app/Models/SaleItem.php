<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SaleItem extends Model
{
    use HasFactory;

    protected $fillable = [
        'sale_id',
        'product_id',
        'aroma_id',
        'fragrance_grams',
        'quantity',
        'unit_price',
        'subtotal',
        'is_gift',
        'gift_reason',
    ];

    protected $casts = [
        'quantity' => 'integer',
        'unit_price' => 'decimal:2',
        'subtotal' => 'decimal:2',
        'is_gift' => 'boolean',
    ];

    /**
     * Obsequios de un conjunto de ventas, agrupados por producto, fragancia y vendedor.
     *
     * @param  mixed  $saleIds  Colección de ids o subconsulta.
     */
    public static function giftSummary($saleIds): array
    {
        return self::query()
            ->whereIn('sale_items.sale_id', $saleIds)
            ->where('sale_items.is_gift', true)
            ->join('sales', 'sales.id', '=', 'sale_items.sale_id')
            ->join('products', 'products.id', '=', 'sale_items.product_id')
            ->leftJoin('aromas', 'aromas.id', '=', 'sale_items.aroma_id')
            ->leftJoin('users', 'users.id', '=', 'sales.seller_id')
            ->select('products.name as product', 'products.unit', 'aromas.code as aroma_code', 'aromas.name as aroma', 'users.name as seller')
            ->selectRaw('SUM(sale_items.quantity) as quantity, SUM(sale_items.fragrance_grams) as grams')
            ->groupBy('products.id', 'products.name', 'products.unit', 'aromas.id', 'aromas.code', 'aromas.name', 'users.id', 'users.name')
            ->orderByDesc('quantity')
            ->toBase()
            ->get()
            ->map(fn ($r) => [
                'product' => $r->product,
                'unit' => $r->unit,
                'aroma' => $r->aroma ? "{$r->aroma_code} · {$r->aroma}" : null,
                'aroma_pdf' => $r->aroma ? "{$r->aroma_code} - {$r->aroma}" : null,
                'seller' => $r->seller ?? 'Sin vendedor',
                'quantity' => (int) $r->quantity,
                'grams' => round((float) $r->grams, 2),
            ])
            ->all();
    }

    public function sale(): BelongsTo
    {
        return $this->belongsTo(Sale::class);
    }

    public function aroma(): BelongsTo
    {
        return $this->belongsTo(Aroma::class);
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class)->withTrashed();
    }
}
