<?php

namespace Database\Seeders;

use App\Models\Branch;
use App\Models\Product;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

/**
 * Sucursal matriz y catálogo inicial de productos.
 * Los precios se dejan en 0: deben capturarse en Inventario > Productos antes de vender.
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

        $products = [
            // [nombre, categoría, unidad]
            ['CARLOS 40ML', 'Perfume Carlos', 'pza'],
            ['CARLOS 70ML', 'Perfume Carlos', 'pza'],
            ['CARLOS 120ML', 'Perfume Carlos', 'pza'],
            ['IMELDA 40ML', 'Perfume Imelda', 'pza'],
            ['IMELDA 70ML', 'Perfume Imelda', 'pza'],
            ['IMELDA 120ML', 'Perfume Imelda', 'pza'],
            ['TEENS 60ML', 'Perfume Teens', 'pza'],
            ['ESENCIEROS', 'Esencias', 'pza'],
            ['AFTERSHAVE', 'Cuidado personal', 'pza'],
            ['DESODORANTE DAMA', 'Desodorantes', 'pza'],
            ['DESODORANTE CAB', 'Desodorantes', 'pza'],
            ['FEROMONAS DAMA', 'Feromonas', 'pza'],
            ['FEROMONAS CAB', 'Feromonas', 'pza'],
            ['RELLENO 9ML', 'Rellenos', 'pza'],
            ['RELLENO 12ML', 'Rellenos', 'pza'],
            ['RELLENO 25ML', 'Rellenos', 'pza'],
            ['RELLENO 30ML', 'Rellenos', 'pza'],
            ['RELLENO 40ML', 'Rellenos', 'pza'],
            ['RELLENO 60ML', 'Rellenos', 'pza'],
            ['RELLENO 70ML', 'Rellenos', 'pza'],
            ['RELLENO 100ML', 'Rellenos', 'pza'],
            ['RELLENO 120ML', 'Rellenos', 'pza'],
            ['ATOMIZADOR AZUL', 'Atomizadores', 'pza'],
            ['ATOMIZADOR ROJO', 'Atomizadores', 'pza'],
            ['GRAMOS EXTRAS', 'Esencias', 'g'],
            ['BIG POCKET', 'Perfume', 'pza'],
            ['MUESTRA 25ML', 'Muestras', 'pza'],
            ['CREMA CORPORAL', 'Cremas', 'pza'],
            ['CREMA MANOS', 'Cremas', 'pza'],
            ['BOLSA NEGRA', 'Empaque', 'pza'],
            ['BALON 100ML', 'Envases', 'pza'],
            ['BODY MIST', 'Body mist', 'pza'],
        ];

        foreach ($products as $i => [$name, $category, $unit]) {
            Product::withTrashed()->updateOrCreate(
                ['slug' => Str::slug($name)],
                [
                    'code' => 'P'.str_pad((string) ($i + 1), 3, '0', STR_PAD_LEFT),
                    'name' => $name,
                    'category' => $category,
                    'unit' => $unit,
                    'is_active' => true,
                    'deleted_at' => null,
                ]
            );
        }
    }
}
