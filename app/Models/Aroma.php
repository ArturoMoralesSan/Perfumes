<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Aroma extends Model
{
    public const GENDERS = ['M' => 'Caballero', 'F' => 'Dama', 'MF' => 'Unisex', self::FIXATIVE => 'Fijador'];

    /** Tipo fijador (perfumol): lleva frascos como una fragancia, pero no se elige al vender; se descuenta solo. */
    public const FIXATIVE = 'X';

    protected $fillable = ['code', 'name', 'gender', 'is_active'];

    protected $casts = ['is_active' => 'boolean'];

    public function isFixative(): bool
    {
        return $this->gender === self::FIXATIVE;
    }

    /** Clave y nombre, como sale en los PDF de reportes y cierre: "M1092 - EROS". */
    public function label(): string
    {
        return "{$this->code} - {$this->name}";
    }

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
