<?php

namespace App\Services;

use App\Models\Expense;
use App\Models\Sale;
use App\Models\SaleCancellationRequest;
use App\Models\User;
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
     * Solicita cancelar una venta o un gasto. Si quien la pide puede aprobar, se cancela de inmediato.
     */
    public function request(Sale|Expense $subject, User $user, string $reason): void
    {
        DB::transaction(function () use ($subject, $user, $reason) {
            // Se bloquea el registro para que no se creen dos solicitudes a la vez.
            $subject = $subject->newQuery()->lockForUpdate()->findOrFail($subject->id);
            $isSale = $subject instanceof Sale;

            if ($isSale ? $subject->status === 'cancelled' : $subject->cancelled_at !== null) {
                throw new RuntimeException($isSale ? 'La venta ya está cancelada.' : 'El gasto ya está cancelado.');
            }

            if ($subject->cancellationRequests()->where('status', 'pending')->exists()) {
                throw new RuntimeException('Ya existe una solicitud pendiente para '.($isSale ? 'esta venta.' : 'este gasto.'));
            }

            $request = $subject->cancellationRequests()->create([
                'branch_id' => $subject->branch_id,
                'requested_by' => $user->id,
                'reason' => $reason,
                'status' => 'pending',
            ]);

            if ($user->can('cancellations.approve')) {
                $this->approve($request, $user->id, 'Aprobada directamente por quien la solicitó.');
            } else {
                DB::afterCommit(fn () => $this->notifyRequested($request));
            }
        });
    }

    /**
     * Aprueba la solicitud: cancela el gasto, o la venta regresando las piezas y los gramos de fragancia al inventario.
     */
    public function approve(SaleCancellationRequest $request, int $reviewerId, ?string $notes = null): void
    {
        DB::transaction(function () use ($request, $reviewerId, $notes) {
            $request = SaleCancellationRequest::query()->lockForUpdate()->findOrFail($request->id);

            if ($request->status !== 'pending') {
                throw new RuntimeException('La solicitud ya fue atendida.');
            }

            if ($request->expense_id) {
                $this->cancelExpense($request, $reviewerId);
            } else {
                $this->cancelSale($request, $reviewerId);
            }

            $request->update([
                'status' => 'approved',
                'reviewed_by' => $reviewerId,
                'reviewed_at' => now(),
                'review_notes' => $notes,
            ]);

            DB::afterCommit(fn () => $this->notifyReviewed($request));
        });
    }

    private function cancelExpense(SaleCancellationRequest $request, int $reviewerId): void
    {
        $expense = $request->expense()->lockForUpdate()->firstOrFail();

        if ($expense->cancelled_at) {
            throw new RuntimeException('El gasto ya estaba cancelado.');
        }

        $expense->update(['cancelled_at' => now(), 'cancelled_by' => $reviewerId]);
    }

    private function cancelSale(SaleCancellationRequest $request, int $reviewerId): void
    {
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

            // Los gramos de fragancia regresan a los frascos de donde salieron.
            $this->fragrances->restore($sale, "Cancelación de venta {$sale->folio}", $reviewerId);
        }

        $sale->update([
            'status' => 'cancelled',
            'cancelled_at' => now(),
            'cancelled_by' => $reviewerId,
        ]);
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
    private function notifyRequested(SaleCancellationRequest $request): void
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
