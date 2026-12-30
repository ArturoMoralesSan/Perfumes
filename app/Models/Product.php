<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Product extends Model
{
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'code',
        'name',
        'slug',
        'description',
        'category',
        'unit',
        'is_refillable',
        'fragrance_grams',
        'perfumol_grams',
        'track_stock',
        'image',
        'type',
        'year',
        'price',
        'stock',
        'min_stock',
        'is_active',
    ];

    protected $casts = [
        'year' => 'integer',
        'price' => 'decimal:2',
        'stock' => 'integer',
        'min_stock' => 'integer',
        'is_active' => 'boolean',
        'is_refillable' => 'boolean',
        'fragrance_grams' => 'float',
        'perfumol_grams' => 'float',
        'track_stock' => 'boolean',
    ];

    public function branchStocks(): HasMany
    {
        return $this->hasMany(BranchStock::class);
    }

    public function movements(): HasMany
    {
        return $this->hasMany(InventoryMovement::class);
    }
}
