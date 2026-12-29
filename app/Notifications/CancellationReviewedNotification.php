<?php

namespace App\Notifications;

use App\Models\SaleCancellationRequest;
use Illuminate\Notifications\Notification;

/**
 * Respuesta a quien pidió la cancelación (aprobada o rechazada).
 */
class CancellationReviewedNotification extends Notification
{
    public function __construct(public SaleCancellationRequest $request) {}

    public function via(object $notifiable): array
    {
        return ['database'];
    }

    public function databaseType(object $notifiable): string
    {
        return 'cancellation_reviewed';
    }

    public function toArray(object $notifiable): array
    {
        $r = $this->request->loadMissing(['sale:id,folio', 'expense.type:id,name', 'reviewer:id,name']);
        $approved = $r->status === 'approved';

        return [
            'title' => $approved ? 'Cancelación aprobada' : 'Cancelación rechazada',
            'message' => "La cancelación de {$r->subject} fue "
                .($approved ? 'aprobada' : 'rechazada')
                .($r->reviewer ? " por {$r->reviewer->name}" : '').'.',
            'review_notes' => $r->review_notes,
            'request_id' => $r->id,
            'sale_id' => $r->sale_id,
            'expense_id' => $r->expense_id,
            'status' => $r->status,
            'url' => $r->expense_id ? '/admin/expenses' : '/admin/sales/'.$r->sale_id,
        ];
    }
}
