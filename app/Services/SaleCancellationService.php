<?php

namespace App\Services;

use App\Models\SaleCancellationRequest;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class SaleCancellationService
{
    public function __construct(private InventoryService $inventory) {}

    /**
     * Aprueba la solicitud: cancela la venta y regresa las piezas al inventario.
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
                    );
                }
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
    }
}
