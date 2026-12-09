<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Cobro enviado a una terminal Mercado Pago Point (Orders API, type=point).
 */
class PointPayment extends Model
{
    /** Estados finales: ya no cambian en la terminal. */
    public const FINAL = ['processed', 'failed', 'expired', 'canceled', 'refunded'];

    public const LABELS = [
        'created' => 'Enviado a la terminal',
        'at_terminal' => 'Esperando tarjeta en la terminal',
        'action_required' => 'Revisa la terminal',
        'processed' => 'Pago aprobado',
        'failed' => 'Pago rechazado',
        'expired' => 'El cobro expiró',
        'canceled' => 'Cobro cancelado',
        'refunded' => 'Pago devuelto',
    ];

    protected $fillable = [
        'branch_id',
        'user_id',
        'sale_id',
        'terminal_id',
        'external_reference',
        'order_id',
        'payment_id',
        'amount',
        'status',
        'status_detail',
        'payment_method',
        'payload',
        'paid_at',
    ];

    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2',
            'payload' => 'array',
            'paid_at' => 'datetime',
        ];
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function sale(): BelongsTo
    {
        return $this->belongsTo(Sale::class);
    }

    public function isFinal(): bool
    {
        return in_array($this->status, self::FINAL, true);
    }

    public function isApproved(): bool
    {
        return $this->status === 'processed';
    }

    /**
     * Actualiza el cobro con una orden de Mercado Pago (respuesta de la API o del webhook).
     *
     * @param  array<string, mixed>  $order
     */
    public function applyOrder(array $order): void
    {
        $payment = $order['transactions']['payments'][0] ?? [];
        $status = (string) ($order['status'] ?? $this->status);

        // Un estado final nunca regresa a uno intermedio (los webhooks pueden llegar desordenados),
        // salvo la devolución de un pago aprobado.
        if ($this->isFinal() && ! ($this->status === 'processed' && $status === 'refunded')) {
            return;
        }

        $method = $payment['payment_method'] ?? null;

        $this->fill([
            'order_id' => $order['id'] ?? $this->order_id,
            'payment_id' => $payment['id'] ?? $this->payment_id,
            'status' => $status,
            'status_detail' => $payment['status_detail'] ?? $order['status_detail'] ?? null,
            'payment_method' => is_array($method)
                ? trim(($method['type'] ?? '').' '.($method['id'] ?? ''))
                : $this->payment_method,
            'payload' => $order,
        ]);

        if ($status === 'processed' && ! $this->paid_at) {
            $this->paid_at = now();
        }

        $this->save();
    }

    /** Lo que necesita la pantalla del punto de venta. */
    public function toPos(): array
    {
        return [
            'id' => $this->id,
            'amount' => (float) $this->amount,
            'status' => $this->status,
            'status_detail' => $this->status_detail,
            'label' => self::LABELS[$this->status] ?? $this->status,
            'final' => $this->isFinal(),
            'approved' => $this->isApproved(),
            'reference' => $this->payment_id ?: $this->order_id,
        ];
    }
}
