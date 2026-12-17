<?php

namespace App\Services;

use App\Models\SaleCancellationRequest;
use App\Notifications\CancellationRequestedNotification;
use App\Notifications\CancellationReviewedNotification;
use App\Support\Notify;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use RuntimeException;

class SaleCancellationService
{
    public function __construct(private InventoryService $inventory, private FragranceStockService $fragrances) {}

    /**
     * Aprueba la solicitud: cancela la venta y regresa las piezas y los gramos de fragancia al inventario.
     */
    public function approve(SaleCancellationRequest $request, int $reviewerId, ?string $notes = null): void
    {
        DB::transaction(function () use ($request, $reviewerId, $notes) {
            $request = SaleCancellationRequest::query()->lockForUpdate()->findOrFail($request->id);

            if ($request->status !== 'pending') {
                throw new RuntimeException('La solicitud ya fue atendida.');
            }

            $sale = $request->sale()->lockForUpdate()->firstOrFail();

            if ($sale->status === 'cancelled') {
                throw new RuntimeException("La venta {$sale->folio} ya estaba cancelada.");
            }

            $sale->load('items');

            if ($sale->branch_id) {
                foreach ($sale->items as $item) {
                    $this->inventory->move(
                        $sale->branch_id,
                        $item->product_id,
                        (int) $item->quantity,
                        'cancelacion',
                        $sale,
                        "Cancelación de venta {$sale->folio}",
                        $reviewerId,
                        location: 'vitrina', // la pieza regresa a la vitrina
                    );
                }

                // Los gramos de fragancia regresan a los frascos de donde salieron.
                $this->fragrances->restore($sale, "Cancelación de venta {$sale->folio}", $reviewerId);
            }

            $sale->update([
                'status' => 'cancelled',
                'cancelled_at' => now(),
                'cancelled_by' => $reviewerId,
            ]);

            $request->update([
                'status' => 'approved',
                'reviewed_by' => $reviewerId,
                'reviewed_at' => now(),
                'review_notes' => $notes,
            ]);

            DB::afterCommit(fn () => $this->notifyReviewed($request));
        });
    }

    public function reject(SaleCancellationRequest $request, int $reviewerId, ?string $notes = null): void
    {
        if ($request->status !== 'pending') {
            throw new RuntimeException('La solicitud ya fue atendida.');
        }

        $request->update([
            'status' => 'rejected',
            'reviewed_by' => $reviewerId,
            'reviewed_at' => now(),
            'review_notes' => $notes,
        ]);

        $this->notifyReviewed($request);
    }

    /**
     * Avisa a quienes aprueban que hay una solicitud pendiente.
     */
    public function notifyRequested(SaleCancellationRequest $request): void
    {
        Notification::send(Notify::approvers(), new CancellationRequestedNotification($request));
    }

    /**
     * Marca como leídos los avisos de la solicitud (ya fue atendida) y responde a quien la pidió.
     */
    private function notifyReviewed(SaleCancellationRequest $request): void
    {
        DB::table('notifications')
            ->where('type', 'cancellation_requested')
            ->where('data->request_id', $request->id)
            ->whereNull('read_at')
            ->update(['read_at' => now()]);

        $requester = $request->requester;

        if ($requester && $requester->id !== $request->reviewed_by) {
            $requester->notify(new CancellationReviewedNotification($request));
        }
    }
}
