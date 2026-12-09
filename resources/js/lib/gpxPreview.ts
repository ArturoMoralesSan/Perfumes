/**
 * Lectura ligera de un GPX en el navegador, solo para la miniatura del
 * recorrido (el servidor vuelve a validarlo al guardar).
 */

export interface GpxPreview {
    /** Puntos [lat, lon] del recorrido. */
    points: [number, number][];
    km: number;
}

const toRad = (deg: number) => (deg * Math.PI) / 180;

const haversine = (a: [number, number], b: [number, number]) => {
    const dLat = toRad(b[0] - a[0]);
    const dLon = toRad(b[1] - a[1]);
    const h =
        Math.sin(dLat / 2) ** 2 +
        Math.cos(toRad(a[0])) * Math.cos(toRad(b[0])) * Math.sin(dLon / 2) ** 2;

    return 2 * 6371008.8 * Math.asin(Math.sqrt(h));
};

export const parseGpx = (content: string): GpxPreview | null => {
    const doc = new DOMParser().parseFromString(content, 'application/xml');

    if (doc.getElementsByTagName('parsererror').length) {
        return null;
    }

    // Track; si no hay, ruta.
    let nodes = Array.from(doc.getElementsByTagNameNS('*', 'trkpt'));

    if (nodes.length < 2) {
        nodes = Array.from(doc.getElementsByTagNameNS('*', 'rtept'));
    }

    const points = nodes
        .map((node): [number, number] => [
            Number(node.getAttribute('lat')),
            Number(node.getAttribute('lon')),
        ])
        .filter(
            ([lat, lon]) =>
                Number.isFinite(lat) && Number.isFinite(lon) && Math.abs(lat) <= 90 && Math.abs(lon) <= 180,
        );

    if (points.length < 2) {
        return null;
    }

    let meters = 0;

    for (let i = 1; i < points.length; i++) {
        meters += haversine(points[i - 1], points[i]);
    }

    return { points, km: Math.round(meters / 10) / 100 };
};

/**
 * Proyecta los puntos a un "viewBox" de ancho x alto con margen, sin
 * deformar el recorrido. Devuelve el atributo "points" de un <polyline>.
 */
export const gpxPolyline = (
    points: [number, number][],
    width: number,
    height: number,
    padding = 8,
): string => {
    const meanLat = toRad(points.reduce((sum, [lat]) => sum + lat, 0) / points.length);
    const xy = points.map(([lat, lon]) => [lon * Math.cos(meanLat), -lat]);

    const xs = xy.map(([x]) => x);
    const ys = xy.map(([, y]) => y);
    const minX = Math.min(...xs);
    const minY = Math.min(...ys);
    const spanX = Math.max(...xs) - minX || 1e-9;
    const spanY = Math.max(...ys) - minY || 1e-9;

    const scale = Math.min((width - padding * 2) / spanX, (height - padding * 2) / spanY);
    const offsetX = (width - spanX * scale) / 2;
    const offsetY = (height - spanY * scale) / 2;

    return xy
        .map(([x, y]) => `${((x - minX) * scale + offsetX).toFixed(1)},${((y - minY) * scale + offsetY).toFixed(1)}`)
        .join(' ');
};
