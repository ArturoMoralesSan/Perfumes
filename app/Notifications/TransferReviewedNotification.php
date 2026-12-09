<?php

namespace App\Notifications;

use App\Models\StockTransfer;
use Illuminate\Notifications\Notification;

/**
 * Resultado de un traspaso (aprobado, rechazado o cancelado).
 */
class TransferReviewedNotification extends Notification
{
    private const LABELS = ['approved' => 'aprobado', 'rejected' => 'rechazado', 'cancelled' => 'cancelado'];

    public function __construct(public StockTransfer $transfer) {}

    public function via(object $notifiable): array
    {
        return ['database'];
    }

    public function databaseType(object $notifiable): string
    {
        return 'transfer_reviewed';
    }

    public function toArray(object $notifiable): array
    {
        $t = $this->transfer->loadMissing(['fromBranch:id,name', 'toBranch:id,name', 'reviewer:id,name']);
        $label = self::LABELS[$t->status] ?? $t->status;

        return [
            'title' => 'Traspaso '.$label,
            'message' => "El traspaso {$t->folio} ({$t->fromBranch?->name} → {$t->toBranch?->name}) fue {$label}"
                .($t->reviewer ? " por {$t->reviewer->name}" : '').'.',
            'review_notes' => $t->review_notes,
            'transfer_id' => $t->id,
            'status' => $t->status,
            'url' => '/admin/transfers/'.$t->id,
        ];
    }
}
