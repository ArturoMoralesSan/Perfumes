<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Orden de uso de los lugares donde se guardan los frascos.
 * "En uso" siempre va primero; los demás los acomoda el usuario en Fragancias.
 */
class FragranceLocationOrder extends Model
{
    /** Orden inicial, mientras no se cambie. */
    private const DEFAULT = ['nuevos', 'super', 'centro', 'viejos'];

    protected $fillable = ['location', 'position'];

    protected $casts = ['position' => 'integer'];

    /**
     * Lugares que se pueden ordenar, del 2 en adelante.
     *
     * @return list<string>
     */
    public static function sortable(): array
    {
        return array_values(array_diff(array_keys(FragranceBottle::LOCATIONS), ['en_uso', 'terminado']));
    }

    /**
     * Todos los lugares en el orden en que se usan, empezando por "En uso".
     *
     * @return list<string>
     */
    public static function ordered(): array
    {
        $saved = self::query()->orderBy('position')->orderBy('id')->pluck('location')->all();
        $valid = array_intersect($saved, self::sortable());

        return array_values(array_unique(['en_uso', ...$valid, ...self::DEFAULT, ...self::sortable()]));
    }
}
