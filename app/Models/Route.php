<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Route extends Model
{
    use HasFactory;

    /** Tipos de punto que se pueden marcar en el recorrido. */
    public const POINT_TYPES = [
        'salida',
        'kilometro',
        'hidratacion',
        'retorno',
        'meta',
        'otro',
    ];

    /** Camino dibujado: al menos dos pares "x,y" (0-100) separados por espacio. */
    public const PATH_PATTERN = '/^(?:100|\d{1,2}(?:\.\d{1,2})?),(?:100|\d{1,2}(?:\.\d{1,2})?)(?: (?:100|\d{1,2}(?:\.\d{1,2})?),(?:100|\d{1,2}(?:\.\d{1,2})?))++$/D';

    protected $fillable = [
        'title',
        'description',
        'is_active',
        'sort_order',
        'location',
        'activation_time',
        'start_time',
        'map_image',
        'map_embed_url',
        'maps_url',
        'distances',
    ];

    /**
     * distances: [
     *   {
     *     label: "10 km",
     *     path: "12.5,40 13.1,41.2" (camino dibujado, opcional),
     *     gpx: "routes/1/gpx/abc.gpx", gpx_name: "Sonríe Corriendo 5K",
     *     gpx_km: 10.02 (opcionales),
     *     points: [
     *       { km: 2.5, type: "hidratacion", title: "Hidratación", description: "Cerca de Balcones" },
     *     ],
     *   },
     * ]
     */
    protected $casts = [
        'is_active' => 'boolean',
        'sort_order' => 'integer',
        'distances' => 'array',
    ];

    public function media(): HasMany
    {
        return $this->hasMany(RouteMedia::class)
            ->orderBy('sort_order');
    }

    /**
     * Convierte un enlace de Google My Maps (viewer/edit) en su URL
     * de "embed" para mostrarlo en un iframe. Acepta también un
     * <iframe> pegado completo. Solo se permiten dominios de Google Maps.
     */
    /**
     * Nombre del GPX al descargarlo, sin ".gpx": quita los caracteres que
     * no admiten los sistemas de archivos. Null si queda vacío.
     */
    public static function gpxFileName(?string $value): ?string
    {
        $name = preg_replace('/\.gpx$/i', '', trim((string) $value));
        $name = preg_replace('/[\x00-\x1F\x7F\/\\\\:*?"<>|]+/u', ' ', (string) $name);
        $name = trim((string) preg_replace('/\s+/u', ' ', (string) $name), ' .');

        return $name === '' ? null : mb_substr($name, 0, 80);
    }

    public static function normalizeEmbedUrl(?string $value): ?string
    {
        $value = trim((string) $value);

        if ($value === '') {
            return null;
        }

        if (preg_match('/src=["\']([^"\']+)["\']/i', $value, $match)) {
            $value = html_entity_decode($match[1]);
        }

        $host = strtolower((string) parse_url($value, PHP_URL_HOST));

        if (
            parse_url($value, PHP_URL_SCHEME) !== 'https' ||
            ! in_array($host, ['www.google.com', 'google.com', 'maps.google.com'], true)
        ) {
            return null;
        }

        // Google My Maps: /maps/d/viewer?mid=... o /maps/d/edit?mid=...
        if (preg_match('#/maps/d/(?:u/\d+/)?(?:viewer|edit)#', $value)) {
            parse_str((string) parse_url($value, PHP_URL_QUERY), $query);

            return isset($query['mid'])
                ? 'https://www.google.com/maps/d/embed?mid='.urlencode($query['mid'])
                : null;
        }

        // Ya es un embed (My Maps o "Insertar un mapa" de Google Maps).
        if (str_contains($value, '/maps/d/embed') || str_contains($value, '/maps/embed')) {
            return $value;
        }

        return null;
    }
}
