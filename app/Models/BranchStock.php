<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class BranchStock extends Model
{
    /** stock = total de la sucursal; showcase = piezas en vitrina; el resto está en el cajón. */
    protected $fillable = ['branch_id', 'product_id', 'stock', 'showcase'];

    protected $casts = ['stock' => 'integer', 'showcase' => 'integer'];

    protected $appends = ['drawer'];

    /** Piezas en el cajón (bodega). */
    public function getDrawerAttribute(): int
    {
        return max((int) $this->stock - (int) $this->showcase, 0);
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }
}
