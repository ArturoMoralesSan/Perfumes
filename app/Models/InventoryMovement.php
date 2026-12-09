<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

class InventoryMovement extends Model
{
    public const TYPES = [
        'entrada' => 'Entrada de mercancía',
        'ajuste' => 'Ajuste por conteo',
        'merma' => 'Merma / salida',
        'venta' => 'Venta',
        'cancelacion' => 'Cancelación de venta',
        'traspaso_salida' => 'Traspaso (salida)',
        'traspaso_entrada' => 'Traspaso (entrada)',
        'a_vitrina' => 'Cajón → vitrina',
        'a_cajon' => 'Vitrina → cajón',
    ];

    /** Dónde quedan las piezas que entran. */
    public const LOCATIONS = ['vitrina' => 'Vitrina', 'cajon' => 'Cajón'];

    protected $fillable = [
        'branch_id', 'product_id', 'user_id', 'type', 'quantity',
        'stock_before', 'stock_after', 'showcase_change', 'reference_type', 'reference_id', 'notes',
    ];

    protected $casts = [
        'quantity' => 'integer',
        'stock_before' => 'integer',
        'stock_after' => 'integer',
        'showcase_change' => 'integer',
    ];

    protected $appends = ['type_label'];

    public function getTypeLabelAttribute(): string
    {
        return self::TYPES[$this->type] ?? $this->type;
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class)->withTrashed();
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function reference(): MorphTo
    {
        return $this->morphTo();
    }
}
