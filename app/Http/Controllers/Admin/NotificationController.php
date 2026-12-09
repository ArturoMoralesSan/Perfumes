<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Branch;
use App\Models\SaleCancellationRequest;
use App\Models\StockTransfer;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Notificaciones internas (campana del encabezado).
 */
class NotificationController extends Controller
{
    /**
     * Datos compartidos con todas las páginas: no leídas + últimas 15.
     */
    public static function summary(User $user): array
    {
        $transfersEnabled = Branch::transfersEnabled();

        // Con una sola sucursal los avisos de traspasos no aplican.
        $items = $user->notifications()
            ->when(! $transfersEnabled, fn ($q) => $q->whereNotIn('type', ['transfer_requested', 'transfer_reviewed']))
            ->latest()
            ->limit(15)
            ->get();

        // Estado actual de las solicitudes de cancelación, para saber si aún se pueden aprobar.
        $requestIds = $items->where('type', 'cancellation_requested')->pluck('data.request_id')->filter()->unique();
        $statuses = $requestIds->isEmpty() ? collect() : SaleCancellationRequest::query()
            ->whereIn('id', $requestIds)
            ->pluck('status', 'id');

        $transferIds = $items->where('type', 'transfer_requested')->pluck('data.transfer_id')->filter()->unique();
        $transferStatuses = $transferIds->isEmpty() ? collect() : StockTransfer::query()
            ->whereIn('id', $transferIds)
            ->pluck('status', 'id');

        return [
            'unread' => $user->unreadNotifications()
                ->when(! $transfersEnabled, fn ($q) => $q->whereNotIn('type', ['transfer_requested', 'transfer_reviewed']))
                ->count(),
            'canApprove' => $user->can('cancellations.approve'),
            'canApproveTransfers' => $transfersEnabled && $user->can('transfers.approve'),
            'items' => $items->map(function ($n) use ($statuses, $transferStatuses) {
                $data = $n->data;

                if ($n->type === 'cancellation_requested') {
                    $data['request_status'] = $statuses[$data['request_id'] ?? 0] ?? null;
                }

                if ($n->type === 'transfer_requested') {
                    $data['request_status'] = $transferStatuses[$data['transfer_id'] ?? 0] ?? null;
                }

                return [
                    'id' => $n->id,
                    'type' => $n->type,
                    'data' => $data,
                    'read_at' => $n->read_at,
                    'created_at' => $n->created_at,
                ];
            })->values(),
        ];
    }

    public function read(Request $request, string $id): RedirectResponse
    {
        $notification = $request->user()->notifications()->findOrFail($id);
        $notification->markAsRead();

        $url = $notification->data['url'] ?? null;

        return $request->boolean('go') && $url ? redirect($url) : back();
    }

    public function readAll(Request $request): RedirectResponse
    {
        $request->user()->unreadNotifications()->update(['read_at' => now()]);

        return back();
    }
}
