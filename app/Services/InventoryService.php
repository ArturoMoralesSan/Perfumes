<?php

namespace App\Services;

use App\Models\Branch;
use App\Models\BranchStock;
use App\Models\InventoryMovement;
use App\Models\Product;
use App\Notifications\LowStockNotification;
use App\Support\Notify;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use RuntimeException;

/**
 * Único punto donde cambia la existencia de una sucursal.
 * Cada cambio deja un registro en inventory_movements (historial).
 * Debe llamarse dentro de una transacción.
 */
class InventoryService
{
    /**
     * Mueve existencias (cantidad con signo) y registra el movimiento.
     *
     * - Productos sin inventario (rellenos, gramos): no se mueve nada y devuelve null.
     */
    public function move(
        int $branchId,
        int $productId,
        int $quantity,
        string $type,
        ?Model $reference = null,
        ?string $notes = null,
        ?int $userId = null,
        bool $allowNegative = false,
    ): ?InventoryMovement {
        if (DB::transactionLevel() === 0) {
            throw new RuntimeException('InventoryService::move debe ejecutarse dentro de una transacción.');
        }

        if (! $this->tracksStock($productId)) {
            return null;
        }

        $stock = $this->lockedStock($branchId, $productId);

        $before = $stock->stock;
        $after = $before + $quantity;

        if ($after < 0 && ! $allowNegative) {
            $product = Product::withTrashed()->find($productId);

            throw new RuntimeException(
                'Existencia insuficiente de "'.($product?->name ?? $productId)."\". Disponible: {$before}, requerido: ".abs($quantity).'.'
            );
        }

        $stock->update(['stock' => $after]);

        if ($quantity < 0) {
            $this->notifyIfLow($branchId, $productId, $before, $after, $type);
        }

        return $this->record($branchId, $productId, $type, $quantity, $before, $after, $reference, $notes, $userId);
    }

    /**
     * Conteo físico: deja la existencia de la sucursal en lo contado.
     * Devuelve null si no hubo diferencia.
     */
    public function setTo(int $branchId, int $productId, int $count, ?string $notes = null): ?InventoryMovement
    {
        if (! $this->tracksStock($productId)) {
            return null;
        }

        $stock = $this->lockedStock($branchId, $productId);
        $before = $stock->stock;

        if ($count === $before) {
            return null;
        }

        $stock->update(['stock' => $count]);

        if ($count < $before) {
            $this->notifyIfLow($branchId, $productId, $before, $count, 'ajuste');
        }

        return $this->record($branchId, $productId, 'ajuste', $count - $before, $before, $count, null, $notes, null);
    }

    /**
     * Quita piezas capturadas de más. Queda en el historial como ajuste.
     */
    public function remove(int $branchId, int $productId, int $quantity, ?string $notes = null): ?InventoryMovement
    {
        if ($quantity <= 0 || ! $this->tracksStock($productId)) {
            return null;
        }

        $available = max($this->lockedStock($branchId, $productId)->stock, 0);

        if ($quantity > $available) {
            $product = Product::withTrashed()->find($productId);

            throw new RuntimeException("No se pueden quitar {$quantity} piezas de \"{$product?->name}\": hay {$available}.");
        }

        return $this->setTo($branchId, $productId, $available - $quantity, $notes);
    }

    public function tracksStock(int $productId): bool
    {
        return (bool) Product::withTrashed()->whereKey($productId)->value('track_stock');
    }

    private function record(
        int $branchId,
        int $productId,
        string $type,
        int $quantity,
        int $before,
        int $after,
        ?Model $reference,
        ?string $notes,
        ?int $userId,
    ): InventoryMovement {
        return InventoryMovement::create([
            'branch_id' => $branchId,
            'product_id' => $productId,
            'user_id' => $userId ?? auth()->id(),
            'type' => $type,
            'quantity' => $quantity,
            'stock_before' => $before,
            'stock_after' => $after,
            'reference_type' => $reference?->getMorphClass(),
            'reference_id' => $reference?->getKey(),
            'notes' => $notes,
        ]);
    }

    /**
     * Avisa cuando la existencia cruza el mínimo (o se agota) por una salida.
     * Solo al cruzar: no se repite con cada venta mientras siga baja.
     */
    private function notifyIfLow(int $branchId, int $productId, int $before, int $after, string $type): void
    {
        $product = Product::withTrashed()->find($productId, ['id', 'code', 'name', 'min_stock']);
        $min = (int) ($product?->min_stock ?? 0);

        $crossedMin = $min > 0 && $before > $min && $after <= $min;
        $ranOut = $before > 0 && $after <= 0;

        if (! $product || ! ($crossedMin || $ranOut)) {
            return;
        }

        $cause = match ($type) {
            'venta' => 'Venta',
            'merma' => 'Merma',
            'ajuste' => 'Ajuste de inventario',
            'traspaso_salida' => 'Traspaso a otra sucursal',
            default => ucfirst(str_replace('_', ' ', $type)),
        };

        $branchName = (string) Branch::query()->whereKey($branchId)->value('name');

        DB::afterCommit(function () use ($branchId, $branchName, $product, $after, $min, $cause) {
            Notification::send(
                Notify::inventoryManagers($branchId),
                new LowStockNotification($branchId, $branchName, $product->id, $product->name, $product->code, $after, $min, $cause),
            );
        });
    }

    public function currentStock(int $branchId, int $productId): int
    {
        return (int) BranchStock::query()
            ->where('branch_id', $branchId)
            ->where('product_id', $productId)
            ->value('stock');
    }

    private function lockedStock(int $branchId, int $productId): BranchStock
    {
        BranchStock::query()->insertOrIgnore([
            'branch_id' => $branchId,
            'product_id' => $productId,
            'stock' => 0,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return BranchStock::query()
            ->where('branch_id', $branchId)
            ->where('product_id', $productId)
            ->lockForUpdate()
            ->firstOrFail();
    }
}
