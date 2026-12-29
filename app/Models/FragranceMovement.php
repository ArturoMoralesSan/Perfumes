<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

/**
 * Historial de gramos de cada frasco de fragancia.
 */
class FragranceMovement extends Model
{
    public const TYPES = [
        'venta' => 'Venta',
        'cancelacion' => 'Cancelación de venta',
        'entrada' => 'Frasco nuevo',
        'ajuste' => 'Ajuste de gramos',
        'baja' => 'Frasco dado de baja',
        'lugar' => 'Cambio de lugar',
    ];

    protected $fillable = [
        'branch_id', 'aroma_id', 'fragrance_bottle_id', 'user_id', 'type',
        'grams', 'grams_before', 'grams_after', 'reference_type', 'reference_id', 'notes',
    ];

    protected $casts = [
        'grams' => 'float',
        'grams_before' => 'float',
        'grams_after' => 'float',
    ];

    protected $appends = ['type_label'];

    public function getTypeLabelAttribute(): string
    {
        return self::TYPES[$this->type] ?? $this->type;
    }

    public function bottle(): BelongsTo
    {
        return $this->belongsTo(FragranceBottle::class, 'fragrance_bottle_id');
    }

    public function aroma(): BelongsTo
    {
        return $this->belongsTo(Aroma::class);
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
