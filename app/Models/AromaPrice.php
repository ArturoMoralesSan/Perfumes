<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Precio especial de un producto cuando se vende con cierta fragancia. */
class AromaPrice extends Model
{
    protected $fillable = ['aroma_id', 'product_id', 'price'];

    protected $casts = ['price' => 'float'];
}
