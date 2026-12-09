<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Elemento del "Kit de recuperación" de una carrera (agua, plátano…).
 */
class RaceRecoveryItem extends Model
{
    protected $fillable = [
        'race_id',
        'name',
        'description',
        'icon',
        'image',
        'show_on_home',
        'sort_order',
    ];

    protected $casts = [
        'show_on_home' => 'boolean',
        'sort_order' => 'integer',
    ];

    public function race(): BelongsTo
    {
        return $this->belongsTo(Race::class);
    }
}
