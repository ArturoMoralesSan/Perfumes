<?php

namespace Database\Seeders;

use App\Models\Banner;
use App\Models\Branch;
use App\Models\Club;
use App\Models\Product;
use App\Models\Race;
use App\Models\Route;
use App\Models\Sponsor;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

/**
 * Contenido de demostración para revisar el sitio público.
 *
 * Todo lleva "(demo)" en el nombre y, si tiene slug, empieza con "demo-".
 * Solo crea o actualiza esos registros; no toca los demás. Se puede
 * ejecutar varias veces. No se incluye en DatabaseSeeder; se ejecuta a mano:
 *   php artisan db:seed --class=DemoContentSeeder
 *
 * Fotos: Pexels (licencia libre).
 */
class DemoContentSeeder extends Seeder
{
    private const COLORS = ['#249edb', '#1769a8', '#6477b6', '#652283', '#8d276f', '#d94c9a', '#b02758', '#e02132'];

    public function run(): void
    {
        if (app()->isProduction()) {
            throw new RuntimeException('Los datos de demostración no se cargan en producción.');
        }

        DB::transaction(function () {
            $this->races();
            $this->products();
            $this->clubs();
            $this->sponsors();
            $this->banners();
            $this->branches();
        });

        // Rutas 5K y 10K, y una más con dos distancias y fotos.
        $this->call(RouteDemoSeeder::class);
        DB::transaction(fn () => $this->routes());
    }

    private function races(): void
    {
        $terms = "La inscripción es personal e intransferible.\nEl corredor declara estar en buen estado de salud.\nNo hay reembolsos ni cambios de distancia después del cierre.";
        $notes = "Entrega de kits un día antes, de 10:00 a 18:00 h.\nHabrá guardarropa, hidratación y servicio médico en la ruta.";

        $this->race('demo-carrera-navidena', [
            'name' => 'Carrera Navideña (demo)',
            'description' => "Corre con gorro, con tu familia y con la mejor actitud. Una mañana para cerrar el año sonriendo por las calles del centro.\n\nHabrá música en vivo, zona de fotos y rifa de regalos para todos los corredores.",
            'event_date' => now()->addDays(4)->toDateString(),
            'start_time' => '07:30',
            'end_time' => '11:00',
            'location' => 'Parque Guadiana',
            'address' => 'Boulevard Guadiana s/n',
            'registration_opens_at' => now()->subDays(30),
            'registration_closes_at' => now()->addDays(3),
            'status' => 'registration_open',
            'banner' => '2168292',
            'terms_and_conditions' => $terms,
            'notes' => $notes,
        ], [
            ['5K', 5, '07:30', 600, 320, true],
            ['10K', 10, '07:00', 400, 420, true],
        ], ['2168292', '1571939', '2402777', '2526878', '2654902', '2524739', '5319375', '3755440']);

        $this->race('demo-carrera-con-causa', [
            'name' => 'Carrera con Causa (demo)',
            'description' => 'Cada kilómetro suma. Lo recaudado se destina a programas deportivos para niñas y niños.',
            'event_date' => now()->addDays(67)->toDateString(),
            'start_time' => '07:00',
            'end_time' => '10:30',
            'location' => 'Plaza de Armas',
            'address' => 'Centro Histórico',
            'registration_opens_at' => now()->subDays(60),
            'registration_closes_at' => now()->subDay(),
            'status' => 'registration_closed',
            'banner' => '2654902',
            'terms_and_conditions' => $terms,
            'notes' => $notes,
        ], [
            ['3K', 3, '08:00', 300, 180, true],
            ['5K', 5, '07:30', 500, 280, true],
            ['10K', 10, '07:00', 300, 380, true],
        ], ['2654902', '2402777', '3755440', '2774546']);

        $this->race('demo-medio-maraton', [
            'name' => 'Medio Maratón Durango (demo)',
            'description' => 'El reto del año: 21 kilómetros certificados por las avenidas principales de la ciudad.',
            'event_date' => now()->addDays(102)->toDateString(),
            'start_time' => '06:30',
            'end_time' => '10:30',
            'location' => 'Estadio Francisco Zarco',
            'address' => 'Avenida Universidad',
            'registration_opens_at' => now()->addDays(39),
            'registration_closes_at' => now()->addDays(95),
            'status' => 'published',
            'banner' => '1571939',
            'terms_and_conditions' => $terms,
            'notes' => $notes,
        ], [
            ['10K', 10, '07:00', 800, 450, true],
            ['21K', 21.1, '06:30', 1000, 650, true],
        ], ['1571939', '2526878', '3621185', '2803158']);

        $this->race('demo-carrera-rosa', [
            'name' => 'Carrera Rosa (demo)',
            'description' => 'Gracias a todas las personas que pintaron de rosa las calles. ¡Nos vemos el próximo año!',
            'event_date' => now()->subDays(45)->toDateString(),
            'start_time' => '07:00',
            'end_time' => '10:00',
            'location' => 'Las Alamedas',
            'address' => 'Boulevard Dolores del Río',
            'registration_opens_at' => now()->subDays(120),
            'registration_closes_at' => now()->subDays(50),
            'status' => 'finished',
            'results_url' => 'https://example.com/resultados-demo',
            'banner' => '2402777',
            'terms_and_conditions' => $terms,
        ], [
            ['5K', 5, '07:00', 700, 250, false],
        ], ['2402777', '2524739', '1571939', '2654902', '3755440', '3764011', '2526878', '2168292', '5319375']);
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  array<int, array{0: string, 1: int|float, 2: string, 3: int, 4: int, 5: bool}>  $distances  nombre, distancia, salida, cupo, precio, ¿vigente?
     * @param  array<int, string>  $photos
     */
    private function race(string $slug, array $data, array $distances, array $photos): void
    {
        $race = Race::withTrashed()->updateOrCreate(['slug' => $slug], [
            ...$data,
            'city' => 'Durango',
            'state' => 'Durango',
            'country' => 'México',
            'banner' => $this->photo($data['banner'], 'races'),
        ]);
        $race->restore();

        $race->distances()->get()->each->delete();
        $race->gallery()->delete();
        $race->kitImages()->delete();
        $race->recoveryItems()->delete();

        foreach ($distances as $order => [$name, $length, $start, $capacity, $price, $active]) {
            $distance = $race->distances()->create([
                'name' => $name,
                'distance' => $length,
                'unit' => 'km',
                'start_time' => $start,
                'capacity' => $capacity,
                'sort_order' => $order,
                'is_active' => true,
            ]);

            if ($active) {
                $distance->prices()->create([
                    'name' => 'Venta',
                    'price' => $price,
                    'registration_url' => 'https://example.com/inscripcion-demo',
                    'starts_at' => $data['registration_opens_at'],
                    'ends_at' => $data['registration_closes_at'],
                    'sort_order' => 0,
                    'is_active' => true,
                ]);
            }

            $inclusions = [
                ['Playera oficial', 'Tela dry-fit con el diseño de la edición.', 'Shirt'],
                ['Número y chip', 'Tiempo oficial desde la salida.', 'Timer'],
                ['Medalla finisher', 'Para todos los que crucen la meta.', 'Medal'],
            ];

            if ($length >= 10) {
                $inclusions[] = ['Morral deportivo', 'Exclusivo de las distancias largas.', 'Backpack'];
            }

            foreach ($inclusions as $index => [$title, $description, $icon]) {
                $distance->inclusions()->create([
                    'name' => $title,
                    'description' => $description,
                    'type' => 'benefit',
                    'icon' => $icon,
                    'included' => true,
                    'show_on_home' => true,
                    'sort_order' => $index,
                ]);
            }

            foreach ([['Juvenil', 15, 19], ['Libre', 20, 39], ['Máster', 40, 59], ['Veteranos', 60, null]] as $index => [$title, $min, $max]) {
                $distance->categories()->create([
                    'name' => $title,
                    'min_age' => $min,
                    'max_age' => $max,
                    'gender' => 'mixed',
                    'sort_order' => $index,
                    'is_active' => true,
                ]);
            }
        }

        foreach ($photos as $index => $photo) {
            $race->gallery()->create([
                'image' => $this->photo($photo, 'races/gallery'),
                'sort_order' => $index,
                'is_active' => true,
            ]);
        }

        foreach (['8532616', '1188649', '4498482', '6311387'] as $index => $photo) {
            $race->kitImages()->create([
                'image' => $this->photo($photo, 'races/kits'),
                'sort_order' => $index,
                'is_active' => true,
            ]);
        }

        foreach ([['Agua', 'GlassWater'], ['Plátano', 'Banana'], ['Naranja', 'Citrus'], ['Barrita', 'Cookie'], ['Bebida isotónica', 'Milk']] as $index => [$name, $icon]) {
            $race->recoveryItems()->create([
                'name' => $name,
                'icon' => $icon,
                'show_on_home' => true,
                'sort_order' => $index,
            ]);
        }
    }

    private function products(): void
    {
        $products = [
            ['demo-playera-negra', 'Playera Sonríe negra (demo)', 'Playera', 249, 40, '8532616', 'Playera de algodón con caída ligera, ideal para entrenar o para el día a día.'],
            ['demo-playera-rosa', 'Playera Sonríe rosa (demo)', 'Playera', 249, 25, '9558699', 'Edición especial de la Carrera Rosa.'],
            ['demo-playera-blanca', 'Playera Sonríe blanca (demo)', 'Playera', 229, 30, '428340', 'Corte recto y tela fresca.'],
            ['demo-sudadera', 'Sudadera con capucha (demo)', 'Sudadera', 599, 12, '6311387', 'Felpa suave por dentro para los entrenamientos fríos.'],
            ['demo-termo', 'Termo de acero (demo)', 'Accesorio', 320, 50, '1188649', 'Mantiene tu bebida fría durante 12 horas.'],
            ['demo-reloj', 'Reloj deportivo (demo)', 'Accesorio', 1499, 6, '4498482', 'Mide ritmo, distancia y frecuencia cardiaca.'],
            ['demo-tenis', 'Tenis para correr (demo)', 'Calzado', 1890, 3, '1464625', 'Amortiguación ligera para distancias de 5K a 21K.'],
            ['demo-kit-entrenamiento', 'Kit de entrenamiento (demo)', 'Accesorio', 450, 18, '4397840', 'Liga de resistencia y par de mancuernas.'],
            ['demo-agotado', 'Tenis edición limitada (demo)', 'Calzado', 2290, 0, '2529148', 'Producto agotado, para revisar cómo se muestra.'],
        ];

        foreach ($products as [$slug, $name, $type, $price, $stock, $photo, $description]) {
            Product::withTrashed()->updateOrCreate(['slug' => $slug], [
                'name' => $name,
                'description' => $description,
                'image' => $this->photo($photo, 'products'),
                'type' => $type,
                'year' => (int) now()->format('Y'),
                'price' => $price,
                'stock' => $stock,
                'is_active' => true,
            ])->restore();
        }
    }

    private function clubs(): void
    {
        foreach (['Correcaminos', 'Zancada Libre', 'Alacranes Runners', 'Pasos al Amanecer', 'Trote y Café', 'Kilómetro Cero'] as $index => $name) {
            $slug = 'demo-'.str($name)->slug();

            Club::query()->updateOrCreate(['slug' => $slug], [
                'name' => "{$name} (demo)",
                'description' => 'Entrenamos juntos de lunes a viernes, para todos los niveles. Ven a tu primera sesión sin costo.',
                'logo' => $this->logo("clubs/{$slug}.svg", $name, $index, true),
                'responsible' => 'Responsable de ejemplo',
                'phone' => '618 000 0000',
                'email' => 'club@example.com',
                'website' => 'https://example.com',
                'city' => 'Durango',
                'address' => 'Parque Guadiana',
                'is_active' => true,
            ]);
        }
    }

    private function sponsors(): void
    {
        foreach (['Hidrata+', 'Nutri Sport', 'Café del Centro', 'Gimnasio Norte', 'Óptica Clara', 'Farmacia Vida', 'Ruta Bikes', 'Agua Sierra'] as $index => $name) {
            $slug = 'demo-'.str($name)->slug();

            Sponsor::query()->updateOrCreate(['slug' => $slug], [
                'name' => "{$name} (demo)",
                'logo' => $this->logo("sponsors/{$slug}.svg", $name, $index, false),
                'description' => 'Patrocinador de ejemplo.',
                'contact_name' => 'Contacto de ejemplo',
                'email' => 'patrocinador@example.com',
                'website' => 'https://example.com',
                'is_active' => true,
            ]);
        }
    }

    private function banners(): void
    {
        $banners = [
            ['home', '2654902', 'Corre, vive y Sonríe', 'Tu próxima carrera te espera. Participa, vive la experiencia y sé parte de algo más grande.', 'Ver eventos', '/carreras'],
            ['eventos', '2168292', 'Nuestros eventos', 'Encuentra tu próximo reto.', null, null],
            ['galeria', '2524739', 'Galería', 'Revive los mejores momentos.', null, null],
            ['productos', '4498482', 'Tienda', 'Lleva contigo la experiencia.', null, null],
        ];

        foreach ($banners as [$page, $photo, $title, $description, $button, $url]) {
            $image = $this->photo($photo, 'banners');

            Banner::query()->updateOrCreate(['name' => "Banner {$page} (demo)"], [
                'page' => $page,
                'title' => $title,
                'description' => $description,
                'image' => $image,
                'mobile_image' => $image,
                'button_text' => $button,
                'button_url' => $url,
                'is_active' => true,
                'sort_order' => 99,
            ]);
        }
    }

    private function branches(): void
    {
        foreach ([['Centro', 'Calle 20 de Noviembre', '100'], ['Guadiana', 'Boulevard Guadiana', '250']] as [$name, $street, $number]) {
            Branch::query()->updateOrCreate(['slug' => 'demo-sucursal-'.str($name)->slug()], [
                'name' => "Sucursal {$name} (demo)",
                'street' => $street,
                'exterior_number' => $number,
                'neighborhood' => 'Centro',
                'postal_code' => '34000',
                'city' => 'Durango',
                'state' => 'Durango',
                'phone' => '618 000 0000',
                'opening_time' => '10:00',
                'closing_time' => '19:00',
                'is_active' => true,
            ]);
        }
    }

    private function routes(): void
    {
        foreach (['Ruta 5K (demo)' => ['3601094', '2803158', '5319375'], 'Ruta 10K (demo)' => ['2526878', '3621185', '5038880']] as $title => $photos) {
            $this->routePhotos(Route::query()->where('title', $title)->firstOrFail(), $photos);
        }

        $long = Route::query()->where('title', 'Ruta 10K (demo)')->firstOrFail();

        // 5K: la primera mitad del 10K, sobre el mismo mapa.
        $half = $long->distances[0]['points'];
        $half = array_slice($half, 0, 6);
        $half[5] = [...$half[5], 'type' => 'meta', 'title' => 'Meta'];

        $circuit = Route::query()->updateOrCreate(['title' => 'Circuito 5K y 10K (demo)'], [
            'description' => 'Dos distancias sobre el mismo parque, para revisar el cambio entre recorridos.',
            'location' => 'Parque Guadiana, Durango',
            'activation_time' => '06:30',
            'start_time' => '07:00',
            'map_image' => $long->map_image,
            'maps_url' => 'https://www.google.com/maps/search/?api=1&query=Parque+Guadiana+Durango',
            'distances' => [['label' => '5 km', 'points' => $half], ...$long->distances],
            'is_active' => true,
            'sort_order' => 99,
        ]);

        $this->routePhotos($circuit, ['5038880', '3601094', '2803158', '3621185']);
    }

    /**
     * @param  array<int, string>  $photos
     */
    private function routePhotos(Route $route, array $photos): void
    {
        foreach ($photos as $index => $photo) {
            $route->media()->updateOrCreate(
                ['file' => $this->photo($photo, "routes/{$route->id}/images")],
                ['type' => 'image', 'title' => null, 'sort_order' => $index + 1],
            );
        }
    }

    /** Copia una foto de demostración al disco público. */
    private function photo(string $name, string $directory): string
    {
        $path = "{$directory}/demo-{$name}.jpg";

        Storage::disk('public')->put(
            $path,
            (string) file_get_contents(database_path("seeders/assets/demo/{$name}.jpg")),
        );

        return $path;
    }

    /** Logotipo sencillo en los colores del sitio. */
    private function logo(string $path, string $name, int $index, bool $round): string
    {
        $from = self::COLORS[$index % count(self::COLORS)];
        $to = self::COLORS[($index + 2) % count(self::COLORS)];
        $label = htmlspecialchars($name, ENT_XML1);
        $initials = htmlspecialchars(
            collect(explode(' ', $name))->map(fn (string $word) => mb_substr($word, 0, 1))->take(2)->implode(''),
            ENT_XML1,
        );

        $gradient = "<defs><linearGradient id=\"g\" x1=\"0\" y1=\"0\" x2=\"1\" y2=\"1\"><stop stop-color=\"{$from}\"/><stop offset=\"1\" stop-color=\"{$to}\"/></linearGradient></defs>";

        $svg = $round
            ? "<svg xmlns=\"http://www.w3.org/2000/svg\" width=\"400\" height=\"400\" viewBox=\"0 0 400 400\">{$gradient}<circle cx=\"200\" cy=\"200\" r=\"190\" fill=\"url(#g)\"/><text x=\"200\" y=\"252\" font-family=\"Arial, sans-serif\" font-size=\"150\" font-weight=\"800\" fill=\"#fff\" text-anchor=\"middle\">{$initials}</text></svg>"
            : "<svg xmlns=\"http://www.w3.org/2000/svg\" width=\"520\" height=\"200\" viewBox=\"0 0 520 200\">{$gradient}<circle cx=\"85\" cy=\"100\" r=\"55\" fill=\"url(#g)\"/><text x=\"85\" y=\"120\" font-family=\"Arial, sans-serif\" font-size=\"54\" font-weight=\"800\" fill=\"#fff\" text-anchor=\"middle\">{$initials}</text><text x=\"160\" y=\"117\" font-family=\"Arial, sans-serif\" font-size=\"46\" font-weight=\"800\" fill=\"#123d72\" textLength=\"340\" lengthAdjust=\"spacingAndGlyphs\">{$label}</text></svg>";

        Storage::disk('public')->put($path, $svg);

        return $path;
    }
}
