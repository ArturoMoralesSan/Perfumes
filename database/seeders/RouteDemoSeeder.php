<?php

namespace Database\Seeders;

use App\Models\Route;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Storage;

/**
 * Rutas de demostración (5K y 10K) con mapa ilustrado y puntos.
 *
 * No se incluye en DatabaseSeeder; se ejecuta a mano:
 *   php artisan db:seed --class=RouteDemoSeeder
 */
class RouteDemoSeeder extends Seeder
{
    public function run(): void
    {
        $this->createRoute('Ruta 5K (demo)', '5 km', 'ruta-5k.png', 'Un recorrido rápido alrededor del lago.', [
            [0, 'salida', 'Salida', 24, 76],
            [1, 'otro', 'Km 1', 15, 50],
            [1.7, 'hidratacion', 'Hidratación', 27, 26],
            [2.5, 'otro', 'Km 2.5', 52, 17],
            [3.2, 'retorno', 'Retorno', 80, 28],
            [3.9, 'hidratacion', 'Hidratación', 84, 56],
            [4.4, 'otro', 'Recta final', 62, 64],
            [5, 'meta', 'Meta', 42, 82],
        ]);

        $this->createRoute('Ruta 10K (demo)', '10 km', 'ruta-10k.png', 'El reto completo por todo el parque.', [
            [0, 'salida', 'Salida', 14, 82],
            [1, 'otro', 'Km 1', 12, 56],
            [2.5, 'hidratacion', 'Hidratación', 22, 30],
            [3.5, 'otro', 'Km 3.5', 38, 16],
            [4.5, 'otro', 'Km 4.5', 52, 34],
            [5, 'hidratacion', 'Hidratación', 66, 16],
            [6, 'retorno', 'Retorno', 86, 24],
            [7, 'otro', 'Km 7', 84, 50],
            [7.5, 'hidratacion', 'Hidratación', 64, 54],
            [8.5, 'otro', 'Km 8.5', 80, 78],
            [9.2, 'otro', 'Recta final', 54, 84],
            [10, 'meta', 'Meta', 32, 70],
        ]);
    }

    /**
     * @param  array<int, array{0: int|float, 1: string, 2: string, 3: int, 4: int}>  $points
     */
    private function createRoute(string $title, string $label, string $asset, string $description, array $points): void
    {
        $route = Route::query()->updateOrCreate(['title' => $title], [
            'description' => $description,
            'is_active' => true,
            'activation_time' => '06:40',
            'start_time' => '07:00',
            'distances' => [[
                'label' => $label,
                'points' => array_map(fn (array $point) => [
                    'km' => $point[0],
                    'type' => $point[1],
                    'title' => $point[2],
                    'description' => null,
                    'x' => $point[3],
                    'y' => $point[4],
                ], $points),
            ]],
        ]);

        $contents = (string) file_get_contents(database_path("seeders/assets/routes/{$asset}"));
        $map = "routes/{$route->id}/map/{$asset}";
        $image = "routes/{$route->id}/images/{$asset}";

        Storage::disk('public')->put($map, $contents);
        Storage::disk('public')->put($image, $contents);

        $route->update(['map_image' => $map]);
        $route->media()->updateOrCreate(['file' => $image], ['type' => 'image', 'title' => $title]);
    }
}
