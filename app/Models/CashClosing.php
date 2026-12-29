<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class CashClosing extends Model
{
    protected $fillable = [
        'branch_id', 'closing_date', 'closed_by',
        'sales_count', 'cancelled_count', 'items_count',
        'total_sales', 'total_discount', 'cash_total', 'card_total', 'transfer_total', 'other_total', 'expenses_total',
        'payment_totals', 'seller_totals',
        'opening_cash', 'cash_expected', 'cash_counted', 'difference', 'notes',
    ];

    protected $casts = [
        'closing_date' => 'date:Y-m-d',
        'payment_totals' => 'array',
        'seller_totals' => 'array',
        'total_sales' => 'decimal:2',
        'total_discount' => 'decimal:2',
        'cash_total' => 'decimal:2',
        'card_total' => 'decimal:2',
        'transfer_total' => 'decimal:2',
        'other_total' => 'decimal:2',
        'expenses_total' => 'decimal:2',
        'opening_cash' => 'decimal:2',
        'cash_expected' => 'decimal:2',
        'cash_counted' => 'decimal:2',
        'difference' => 'decimal:2',
    ];

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function closedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'closed_by');
    }

    public function sales(): HasMany
    {
        return $this->hasMany(Sale::class);
    }
}
