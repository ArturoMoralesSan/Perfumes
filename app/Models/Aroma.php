<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Aroma extends Model
{
    public const GENDERS = ['M' => 'Caballero', 'F' => 'Dama', 'MF' => 'Unisex'];

    protected $fillable = ['code', 'name', 'gender', 'is_active'];

    protected $casts = ['is_active' => 'boolean'];

    public function saleItems(): HasMany
    {
        return $this->hasMany(SaleItem::class);
    }
}
