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
     * - Salidas: se toman primero de la vitrina y lo que falte del cajón.
     * - Entradas: van al cajón, salvo que se indique la vitrina ($location).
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
        string $location = 'cajon',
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

        $showcaseBefore = $stock->showcase;
        $showcase = $quantity < 0
            ? max($showcaseBefore + $quantity, 0)
            : $showcaseBefore + ($location === 'vitrina' ? $quantity : 0);
        $showcase = min($showcase, max($after, 0));

        $stock->update(['stock' => $after, 'showcase' => $showcase]);

        if ($quantity < 0) {
            $this->notifyIfLow($branchId, $productId, $before, $after, $type);
        }

        return $this->record($branchId, $productId, $type, $quantity, $before, $after, $showcase - $showcaseBefore, $reference, $notes, $userId);
    }

    /**
     * Conteo físico: deja la existencia en lo contado en vitrina y cajón.
     * Devuelve null si no hubo diferencia.
     */
    public function setTo(int $branchId, int $productId, int $showcase, int $drawer, ?string $notes = null): ?InventoryMovement
    {
        if (! $this->tracksStock($productId)) {
            return null;
        }

        $stock = $this->lockedStock($branchId, $productId);
        $before = $stock->stock;
        $showcaseBefore = $stock->showcase;
        $after = $showcase + $drawer;

        if ($after === $before && $showcase === $showcaseBefore) {
            return null;
        }

        $stock->update(['stock' => $after, 'showcase' => $showcase]);

        if ($after < $before) {
            $this->notifyIfLow($branchId, $productId, $before, $after, 'ajuste');
        }

        return $this->record($branchId, $productId, 'ajuste', $after - $before, $before, $after, $showcase - $showcaseBefore, null, $notes, null);
    }

    /**
     * Pasa piezas entre cajón y vitrina (no cambia el total de la sucursal).
     */
    public function relocate(int $branchId, int $productId, int $quantity, string $to, ?string $notes = null): ?InventoryMovement
    {
        if ($quantity <= 0 || ! $this->tracksStock($productId)) {
            return null;
        }

        $stock = $this->lockedStock($branchId, $productId);
        $available = $to === 'vitrina' ? $stock->stock - $stock->showcase : $stock->showcase;

        if ($quantity > $available) {
            $product = Product::withTrashed()->find($productId);
            $from = $to === 'vitrina' ? 'el cajón' : 'la vitrina';

            throw new RuntimeException("No hay suficientes piezas de \"{$product?->name}\" en {$from}. Disponible: {$available}.");
        }

        $change = $to === 'vitrina' ? $quantity : -$quantity;
        $stock->update(['showcase' => $stock->showcase + $change]);

        return $this->record($branchId, $productId, $to === 'vitrina' ? 'a_vitrina' : 'a_cajon', 0, $stock->stock, $stock->stock, $change, null, $notes, null);
    }

    /**
     * Quita piezas capturadas de más, del lugar indicado. Queda en el historial como ajuste.
     */
    public function remove(int $branchId, int $productId, int $quantity, string $from, ?string $notes = null): ?InventoryMovement
    {
        if ($quantity <= 0 || ! $this->tracksStock($productId)) {
            return null;
        }

        $stock = $this->lockedStock($branchId, $productId);
        $showcase = $stock->showcase;
        $drawer = $stock->stock - $showcase;
        $available = max($from === 'vitrina' ? $showcase : $drawer, 0);

        if ($quantity > $available) {
            $product = Product::withTrashed()->find($productId);
            $place = $from === 'vitrina' ? 'la vitrina' : 'el cajón';

            throw new RuntimeException("No se pueden quitar {$quantity} piezas de \"{$product?->name}\": en {$place} hay {$available}.");
        }

        return $from === 'vitrina'
            ? $this->setTo($branchId, $productId, $showcase - $quantity, $drawer, $notes)
            : $this->setTo($branchId, $productId, $showcase, $drawer - $quantity, $notes);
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
        int $showcaseChange,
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
            'showcase_change' => $showcaseChange,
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
