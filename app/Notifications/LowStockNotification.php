<?php

namespace App\Notifications;

use Illuminate\Notifications\Notification;

/**
 * La existencia de un producto en una sucursal llegó (o bajó) a su mínimo.
 */
class LowStockNotification extends Notification
{
    public function __construct(
        public int $branchId,
        public string $branchName,
        public int $productId,
        public string $productName,
        public ?string $productCode,
        public int $stock,
        public int $minStock,
        public string $cause,
    ) {}

    public function via(object $notifiable): array
    {
        return ['database'];
    }

    public function databaseType(object $notifiable): string
    {
        return 'low_stock';
    }

    public function toArray(object $notifiable): array
    {
        $title = $this->stock <= 0 ? 'Producto agotado' : 'Existencia baja';

        return [
            'title' => $title,
            'message' => "{$this->productName} en {$this->branchName}: quedan {$this->stock} (mínimo {$this->minStock}).",
            'cause' => $this->cause,
            'branch_id' => $this->branchId,
            'product_id' => $this->productId,
            'product_code' => $this->productCode,
            'stock' => $this->stock,
            'min_stock' => $this->minStock,
            'url' => '/admin/inventory?branch_id='.$this->branchId.'&search='.urlencode($this->productCode ?? $this->productName),
        ];
    }
}
