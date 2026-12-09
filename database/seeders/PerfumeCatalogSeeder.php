<?php

namespace Database\Seeders;

use App\Models\Branch;
use App\Models\Product;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

/**
 * Sucursal matriz y catálogo inicial de productos.
 * Los productos con precio 0 deben capturarse en Inventario > Productos antes de venderse.
 */
class PerfumeCatalogSeeder extends Seeder
{
    public function run(): void
    {
        Branch::firstOrCreate(
            ['slug' => 'matriz'],
            [
                'name' => 'Matriz',
                'code' => 'MTZ',
                'street' => 'Por definir',
                'exterior_number' => 'S/N',
                'neighborhood' => 'Centro',
                'postal_code' => '34000',
                'city' => 'Durango',
                'state' => 'Durango',
                'is_active' => true,
            ]
        );

        // [nombre, categoría, unidad, precio, lleva inventario]
        // Precios tomados de las notas de venta de noviembre 2026. En 0 los que aún no tienen precio.
        // Envases (Carlos, Imelda, Teens…) llevan inventario; rellenos y gramos no.
        $products = [
            ['CARLOS 40ML', 'Perfume Carlos', 'pza', 209, true],
            ['CARLOS 70ML', 'Perfume Carlos', 'pza', 305, true],
            ['CARLOS 120ML', 'Perfume Carlos', 'pza', 385, true],
            ['IMELDA 40ML', 'Perfume Imelda', 'pza', 209, true],
            ['IMELDA 70ML', 'Perfume Imelda', 'pza', 305, true],
            ['IMELDA 120ML', 'Perfume Imelda', 'pza', 385, true],
            ['TEENS 60ML', 'Perfume Teens', 'pza', 269, true],
            ['ESENCIEROS', 'Esencias', 'pza', 135, true],
            ['AFTERSHAVE', 'Cuidado personal', 'pza', 0, true],
            ['DESODORANTE DAMA', 'Desodorantes', 'pza', 55, true],
            ['DESODORANTE CAB', 'Desodorantes', 'pza', 55, true],
            ['FEROMONAS DAMA', 'Feromonas', 'pza', 130, true],
            ['FEROMONAS CAB', 'Feromonas', 'pza', 130, true],
            ['RELLENO 9ML', 'Rellenos', 'pza', 55, false],
            ['RELLENO 12ML', 'Rellenos', 'pza', 70, false],
            ['RELLENO 25ML', 'Rellenos', 'pza', 115, false],
            ['RELLENO 30ML', 'Rellenos', 'pza', 135, false],
            ['RELLENO 40ML', 'Rellenos', 'pza', 178, false],
            ['RELLENO 60ML', 'Rellenos', 'pza', 188, false],
            ['RELLENO 70ML', 'Rellenos', 'pza', 226, false],
            ['RELLENO 100ML', 'Rellenos', 'pza', 276, false],
            ['RELLENO 120ML', 'Rellenos', 'pza', 320, false],
            ['ATOMIZADOR AZUL', 'Atomizadores', 'pza', 24, true],
            ['ATOMIZADOR ROJO', 'Atomizadores', 'pza', 24, true],
            ['GRAMOS EXTRAS', 'Esencias', 'g', 14, false],
            ['BIG POCKET', 'Perfume', 'pza', 0, true],
            ['MUESTRA 25ML', 'Muestras', 'pza', 0, true],
            ['CREMA CORPORAL', 'Cremas', 'pza', 0, true],
            ['CREMA MANOS', 'Cremas', 'pza', 40, true],
            ['BOLSA NEGRA', 'Empaque', 'pza', 0, true],
            ['BALON 100ML', 'Envases', 'pza', 0, true],
            ['BODY MIST', 'Body mist', 'pza', 99, true],
            ['BODY WASH', 'Cuidado personal', 'pza', 0, true],
            ['AUTOS', 'Aromatizantes', 'pza', 0, true],
        ];

        foreach ($products as $i => [$name, $category, $unit, $price, $trackStock]) {
            $product = Product::withTrashed()->firstOrNew(['slug' => Str::slug($name)]);

            $product->fill([
                'code' => $product->code ?: 'P'.str_pad((string) ($i + 1), 3, '0', STR_PAD_LEFT),
                'name' => $name,
                'category' => $category,
                'unit' => $unit,
                'track_stock' => $trackStock,
                'is_active' => true,
            ]);

            // No pisar un precio ya capturado en el sistema.
            if (! $product->exists || (float) $product->price <= 0) {
                $product->price = $price;
            }

            $product->deleted_at = null;
            $product->save();
        }
    }
}
