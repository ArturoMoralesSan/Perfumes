<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Aroma extends Model
{
    public const GENDERS = ['M' => 'Caballero', 'F' => 'Dama', 'MF' => 'Unisex'];

    protected $fillable = ['code', 'name', 'gender', 'is_active'];

    protected $casts = ['is_active' => 'boolean'];

    /** Precios especiales por producto. */
    public function prices(): HasMany
    {
        return $this->hasMany(AromaPrice::class);
    }

    public function saleItems(): HasMany
    {
        return $this->hasMany(SaleItem::class);
    }
}
