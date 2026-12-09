<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Sale extends Model
{
    use HasFactory;

    protected $fillable = [
        'folio',
        'branch_id',
        'seller_id',
        'created_by',
        'cash_closing_id',
        'customer_id',
        'customer_name',
        'customer_email',
        'subtotal',
        'discount',
        'total',
        'cash_received',
        'change_given',
        'sales_channel',
        'status',
        'notes',
        'sold_at',
        'cancelled_at',
        'cancelled_by',
    ];

    protected $casts = [
        'subtotal' => 'decimal:2',
        'discount' => 'decimal:2',
        'total' => 'decimal:2',
        'cash_received' => 'decimal:2',
        'change_given' => 'decimal:2',
        'sold_at' => 'datetime',
        'cancelled_at' => 'datetime',
    ];

    public const STATUS_LABELS = [
        'completed' => 'Completada',
        'paid' => 'Pagada',
        'pending' => 'Pendiente',
        'partially_paid' => 'Pago parcial',
        'cancelled' => 'Cancelada',
        'refunded' => 'Reembolsada',
    ];

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function seller(): BelongsTo
    {
        return $this->belongsTo(User::class, 'seller_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function canceller(): BelongsTo
    {
        return $this->belongsTo(User::class, 'cancelled_by');
    }

    public function cashClosing(): BelongsTo
    {
        return $this->belongsTo(CashClosing::class);
    }

    public function cancellationRequests(): HasMany
    {
        return $this->hasMany(SaleCancellationRequest::class);
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'customer_id');
    }

    public function items(): HasMany
    {
        return $this->hasMany(SaleItem::class);
    }

    public function payments(): HasMany
    {
        return $this->hasMany(SalePayment::class);
    }

    public function deliveryAddress(): HasOne
    {
        return $this->hasOne(DeliveryAddress::class);
    }
}
