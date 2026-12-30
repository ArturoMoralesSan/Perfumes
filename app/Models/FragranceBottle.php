<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Un frasco de fragancia de la sucursal, con los gramos que le quedan.
 */
class FragranceBottle extends Model
{
    /** Lugares donde se guardan los frascos (columnas del conteo). */
    public const LOCATIONS = [
        'en_uso' => 'En uso',
        'centro' => 'Centro',
        'super' => 'Al súper',
        'viejos' => 'Viejos',
        'nuevos' => 'Nuevos',
        'terminado' => 'Terminado', // se vació al vender; ya no cuenta como frasco disponible
    ];

    /** Gramos de un frasco: lo máximo que pasa a "En uso" cada vez. */
    public const IN_USE_GRAMS = 240.0;

    protected $fillable = ['branch_id', 'aroma_id', 'location', 'grams', 'notes'];

    protected $casts = ['grams' => 'float'];

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function aroma(): BelongsTo
    {
        return $this->belongsTo(Aroma::class);
    }

    public function movements(): HasMany
    {
        return $this->hasMany(FragranceMovement::class);
    }
}
