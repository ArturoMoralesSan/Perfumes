<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Expense extends Model
{
    protected $fillable = ['branch_id', 'expense_type_id', 'user_id', 'person_name', 'amount', 'date', 'cancelled_at', 'cancelled_by'];

    protected $casts = ['amount' => 'decimal:2', 'date' => 'date:Y-m-d', 'cancelled_at' => 'datetime'];

    /** Gastos vigentes: los cancelados se conservan en la lista, pero no cuentan. */
    public function scopeActive(Builder $query): Builder
    {
        return $query->whereNull('expenses.cancelled_at');
    }

    public function cancellationRequests(): HasMany
    {
        return $this->hasMany(SaleCancellationRequest::class);
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function type(): BelongsTo
    {
        return $this->belongsTo(ExpenseType::class, 'expense_type_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
