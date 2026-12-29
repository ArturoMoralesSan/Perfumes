<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Solicitud de cancelación de una venta (sale_id) o de un gasto (expense_id). */
class SaleCancellationRequest extends Model
{
    protected $fillable = [
        'sale_id', 'expense_id', 'branch_id', 'requested_by', 'reason',
        'status', 'reviewed_by', 'reviewed_at', 'review_notes',
    ];

    protected $casts = ['reviewed_at' => 'datetime'];

    public function sale(): BelongsTo
    {
        return $this->belongsTo(Sale::class);
    }

    public function expense(): BelongsTo
    {
        return $this->belongsTo(Expense::class);
    }

    /** "la venta V-001" o "el gasto de Gasolina (Juan)". */
    public function getSubjectAttribute(): string
    {
        return $this->expense_id
            ? "el gasto de {$this->expense?->type?->name} ({$this->expense?->person_name})"
            : "la venta {$this->sale?->folio}";
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by');
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }
}
