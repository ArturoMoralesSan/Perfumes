<?php

namespace App\Services;

use App\Models\Branch;
use App\Models\StockTransfer;
use App\Notifications\TransferRequestedNotification;
use App\Notifications\TransferReviewedNotification;
use App\Support\Notify;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;

/**
 * Avisos de traspasos. Solo operan con dos o más sucursales activas.
 */
class TransferNotifier
{
    public function requested(StockTransfer $transfer): void
    {
        if (! Branch::transfersEnabled()) {
            return;
        }

        $recipients = Notify::transferApprovers()->reject(fn ($u) => $u->id === $transfer->requested_by);

        Notification::send($recipients, new TransferRequestedNotification($transfer));
    }

    /**
     * El traspaso fue atendido: retira los avisos pendientes y responde a quien lo pidió.
     * Si se aprobó, avisa también a la sucursal destino que la mercancía ya está en su inventario.
     */
    public function reviewed(StockTransfer $transfer): void
    {
        DB::table('notifications')
            ->where('type', 'transfer_requested')
            ->where('data->transfer_id', $transfer->id)
            ->whereNull('read_at')
            ->update(['read_at' => now()]);

        if (! Branch::transfersEnabled()) {
            return;
        }

        $recipients = collect([$transfer->requester])->filter();

        if ($transfer->status === 'approved') {
            $recipients = $recipients->merge(Notify::branchStaff($transfer->to_branch_id));
        }

        $recipients = $recipients
            ->unique('id')
            ->reject(fn ($u) => $u->id === $transfer->reviewed_by)
            ->values();

        Notification::send($recipients, new TransferReviewedNotification($transfer));
    }
}
