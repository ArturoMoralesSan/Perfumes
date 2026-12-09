<?php

namespace App\Notifications;

use App\Models\StockTransfer;
use Illuminate\Notifications\Notification;

/**
 * Una sucursal solicitó un traspaso de mercancía: requiere aprobación.
 */
class TransferRequestedNotification extends Notification
{
    public function __construct(public StockTransfer $transfer) {}

    public function via(object $notifiable): array
    {
        return ['database'];
    }

    public function databaseType(object $notifiable): string
    {
        return 'transfer_requested';
    }

    public function toArray(object $notifiable): array
    {
        $t = $this->transfer->loadMissing(['fromBranch:id,name', 'toBranch:id,name', 'requester:id,name', 'items']);

        return [
            'title' => 'Solicitud de traspaso',
            'message' => "{$t->requester?->name} solicita el traspaso {$t->folio}: {$t->fromBranch?->name} → {$t->toBranch?->name}.",
            'detail' => $t->items->count().' producto(s), '.$t->items->sum('quantity').' pieza(s).',
            'reason' => $t->notes,
            'transfer_id' => $t->id,
            'folio' => $t->folio,
            'url' => '/admin/transfers/'.$t->id,
        ];
    }
}
