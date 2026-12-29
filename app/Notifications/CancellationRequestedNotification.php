<?php

namespace App\Notifications;

use App\Models\SaleCancellationRequest;
use Illuminate\Notifications\Notification;

/**
 * Una sucursal pidió cancelar una venta o un gasto: requiere aprobación.
 */
class CancellationRequestedNotification extends Notification
{
    public function __construct(public SaleCancellationRequest $request) {}

    public function via(object $notifiable): array
    {
        return ['database'];
    }

    public function databaseType(object $notifiable): string
    {
        return 'cancellation_requested';
    }

    public function toArray(object $notifiable): array
    {
        $r = $this->request->loadMissing(['sale:id,folio,total', 'expense.type:id,name', 'branch:id,name', 'requester:id,name']);

        return [
            'title' => 'Solicitud de cancelación',
            'message' => "{$r->requester?->name} pide cancelar {$r->subject}"
                .($r->branch ? " ({$r->branch->name})" : '').'.',
            'reason' => $r->reason,
            'request_id' => $r->id,
            'sale_id' => $r->sale_id,
            'expense_id' => $r->expense_id,
            'folio' => $r->sale?->folio ?? $r->subject,
            'total' => (float) ($r->sale?->total ?? $r->expense?->amount),
            'url' => $r->expense_id ? '/admin/cancellations?status=pending' : '/admin/sales/'.$r->sale_id,
        ];
    }
}
