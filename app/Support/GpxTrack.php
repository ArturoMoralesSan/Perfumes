<?php

namespace App\Support;

use DOMDocument;
use DOMElement;
use DOMXPath;

/**
 * Recorrido leído de un archivo GPX.
 *
 * Solo conserva latitud, longitud y altura: el archivo que se publica no
 * lleva horas, pulso ni otros datos de quien grabó la ruta.
 */
class GpxTrack
{
    private const MAX_POINTS = 100000;

    /**
     * @param  array<int, array{lat: float, lon: float, ele: float|null}>  $points
     */
    private function __construct(private readonly array $points) {}

    /** Devuelve null si el contenido no es un GPX con recorrido. */
    public static function parse(string $content): ?self
    {
        if (trim($content) === '') {
            return null;
        }

        $document = new DOMDocument;
        $previous = libxml_use_internal_errors(true);
        $loaded = $document->loadXML($content, LIBXML_NONET);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        if (! $loaded || $document->doctype !== null || $document->documentElement?->localName !== 'gpx') {
            return null;
        }

        $xpath = new DOMXPath($document);

        // Track (grabado) o, si no hay, ruta planeada.
        foreach (['trkpt', 'rtept'] as $tag) {
            $nodes = $xpath->query("//*[local-name()='{$tag}']");

            if ($nodes === false || $nodes->length < 2 || $nodes->length > self::MAX_POINTS) {
                continue;
            }

            $points = [];

            foreach ($nodes as $node) {
                $point = $node instanceof DOMElement ? self::point($node) : null;

                if ($point === null) {
                    return null;
                }

                $points[] = $point;
            }

            return new self($points);
        }

        return null;
    }

    private static function isPosition(string $lat, string $lon): bool
    {
        return is_numeric($lat) && is_numeric($lon)
            && abs((float) $lat) <= 90 && abs((float) $lon) <= 180;
    }

    /** @return array{lat: float, lon: float, ele: float|null}|null */
    private static function point(DOMElement $node): ?array
    {
        $lat = $node->getAttribute('lat');
        $lon = $node->getAttribute('lon');

        if (! self::isPosition($lat, $lon)) {
            return null;
        }

        $ele = null;

        foreach ($node->childNodes as $child) {
            if ($child instanceof DOMElement && $child->localName === 'ele' && is_numeric(trim($child->textContent))) {
                $ele = (float) trim($child->textContent);
            }
        }

        return ['lat' => (float) $lat, 'lon' => (float) $lon, 'ele' => $ele];
    }

    /** Distancia del recorrido en kilómetros. */
    public function km(): float
    {
        $reached = $this->reached();

        return round(end($reached), 2);
    }

    /**
     * Kilómetros recorridos al llegar a cada punto.
     *
     * @return array<int, float>
     */
    private function reached(): array
    {
        $total = 0.0;
        $reached = [0.0];

        for ($i = 1, $count = count($this->points); $i < $count; $i++) {
            $from = $this->points[$i - 1];
            $to = $this->points[$i];
            $dLat = deg2rad($to['lat'] - $from['lat']);
            $dLon = deg2rad($to['lon'] - $from['lon']);
            $a = sin($dLat / 2) ** 2
                + cos(deg2rad($from['lat'])) * cos(deg2rad($to['lat'])) * sin($dLon / 2) ** 2;

            $total += 2 * 6371 * asin(min(1, sqrt($a)));
            $reached[] = $total;
        }

        return $reached;
    }

    public function toXml(string $name): string
    {
        $name = htmlspecialchars($name, ENT_XML1 | ENT_QUOTES | ENT_SUBSTITUTE);
        $xml = '<?xml version="1.0" encoding="UTF-8"?>'."\n"
            .'<gpx version="1.1" creator="Sonrie Corriendo" xmlns="http://www.topografix.com/GPX/1/1">'."\n"
            ."<trk><name>{$name}</name><trkseg>\n";

        foreach ($this->points as $point) {
            $xml .= sprintf('<trkpt lat="%.6F" lon="%.6F">', $point['lat'], $point['lon'])
                .($point['ele'] !== null ? sprintf('<ele>%.1F</ele>', $point['ele']) : '')
                ."</trkpt>\n";
        }

        return $xml."</trkseg></trk>\n</gpx>\n";
    }
}
