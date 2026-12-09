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
        $r = $this->request->loadMissing(['sale:id,folio', 'reviewer:id,name']);
        $approved = $r->status === 'approved';

        return [
            'title' => $approved ? 'Cancelación aprobada' : 'Cancelación rechazada',
            'message' => "La cancelación de la venta {$r->sale?->folio} fue "
                .($approved ? 'aprobada' : 'rechazada')
                .($r->reviewer ? " por {$r->reviewer->name}" : '').'.',
            'review_notes' => $r->review_notes,
            'request_id' => $r->id,
            'sale_id' => $r->sale_id,
            'status' => $r->status,
            'url' => '/admin/sales/'.$r->sale_id,
        ];
    }
}
