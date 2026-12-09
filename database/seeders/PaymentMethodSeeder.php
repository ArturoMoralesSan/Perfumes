<?php

namespace Database\Seeders;

use App\Models\PaymentMethod;
use Illuminate\Database\Seeder;

class PaymentMethodSeeder extends Seeder
{
    public function run(): void
    {
        $methods = [
            ['name' => 'Efectivo', 'code' => 'cash', 'description' => 'Pago en efectivo en mostrador.', 'is_active' => true, 'sort_order' => 1],
            ['name' => 'Tarjeta', 'code' => 'card', 'description' => 'Tarjeta de débito o crédito (terminal física).', 'is_active' => true, 'sort_order' => 2],
            ['name' => 'Transferencia', 'code' => 'transfer', 'description' => 'Transferencia bancaria / SPEI.', 'is_active' => true, 'sort_order' => 3],
        ];

        foreach ($methods as $method) {
            PaymentMethod::updateOrCreate(['code' => $method['code']], $method);
        }

        // No hay pagos en línea: la tarjeta se cobra en mostrador (terminal Mercado Pago Point u otra).
        PaymentMethod::query()->where('code', 'mercadopago')->delete();
    }
}
