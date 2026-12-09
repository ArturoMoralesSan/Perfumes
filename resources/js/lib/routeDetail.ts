/**
 * "Detalle de la ruta": tipos y utilidades compartidas entre el
 * formulario del admin (RouteDetailEditor) y la vista pública (RouteDetail).
 */

export type RoutePointType =
    | 'salida'
    | 'kilometro'
    | 'hidratacion'
    | 'retorno'
    | 'meta'
    | 'otro';

export interface RoutePoint {
    km: number | null;
    type: RoutePointType;
    title: string;
    description: string | null;
    /** Posición sobre la imagen del mapa, en % (0-100). */
    x?: number | null;
    y?: number | null;
}

export interface RouteDistance {
    label: string;
    points: RoutePoint[];
    /** Camino dibujado sobre el mapa, en %: "12.5,40 13.1,41.2". */
    path?: string | null;
    /** Archivo GPX guardado y su distancia real. */
    gpx?: string | null;
    gpx_km?: number | null;
    /** Nombre con el que se descarga el GPX (sin ".gpx"). */
    gpx_name?: string | null;
}

/** Campos de detalle tal como llegan del servidor. */
export interface RouteDetailFields {
    location?: string | null;
    activation_time?: string | null;
    start_time?: string | null;
    map_image?: string | null;
    map_embed_url?: string | null;
    maps_url?: string | null;
    distances?: RouteDistance[] | null;
}

export const POINT_TYPES: { value: RoutePointType; label: string }[] = [
    { value: 'salida', label: 'Salida' },
    { value: 'kilometro', label: 'Kilómetro' },
    { value: 'hidratacion', label: 'Hidratación' },
    { value: 'retorno', label: 'Retorno' },
    { value: 'meta', label: 'Meta' },
    { value: 'otro', label: 'Otro punto' },
];

export const pointTypeLabel = (type: RoutePointType): string =>
    POINT_TYPES.find((item) => item.value === type)?.label ?? 'Punto';

/** 2 → "2K" (vacío si no hay kilómetro). */
export const kmShort = (km: number | '' | null | undefined): string =>
    km === '' || km === null || km === undefined ? '' : `${Number(km)}K`;

/** "06:40:00" → "06:40" (para <input type="time">). */
export const toTimeInput = (value: string | null | undefined): string => {
    const match = String(value ?? '').match(/^(\d{1,2}):(\d{2})/);

    return match ? `${match[1].padStart(2, '0')}:${match[2]}` : '';
};

/** "06:40:00" → "6:40 a. m." */
export const formatTime = (value: string | null | undefined): string | null => {
    const match = String(value ?? '').match(/^(\d{1,2}):(\d{2})/);

    if (!match) {
        return null;
    }

    const hours = Number(match[1]);
    const suffix = hours < 12 ? 'a. m.' : 'p. m.';
    const hours12 = hours % 12 === 0 ? 12 : hours % 12;

    return `${hours12}:${match[2]} ${suffix}`;
};

/** [2.5, 4, 7.5] → "2.5, 4 y 7.5" */
export const joinKm = (values: number[]): string => {
    const list = values.map((value) => String(value));

    if (list.length <= 1) {
        return list.join('');
    }

    return `${list.slice(0, -1).join(', ')} y ${list[list.length - 1]}`;
};

/*
|--------------------------------------------------------------------------
| Formulario (admin)
|--------------------------------------------------------------------------
*/

export interface RouteDetailForm {
    location: string;
    activation_time: string;
    start_time: string;
    maps_url: string;
    map_embed_url: string;
    /** Ruta guardada en storage (para la vista previa). */
    current_map_image: string | null;
    map_image: File | null;
    remove_map_image: boolean;
    distances: {
        label: string;
        path: string;
        /** GPX guardado ('' si no hay o se quitó). */
        gpx: string;
        gpx_km: number | null;
        gpx_file: File | null;
        /** Nombre del archivo al descargarlo ('' = el automático). */
        gpx_name: string;
        points: {
            km: number | '' | null;
            type: RoutePointType;
            title: string;
            description: string;
            x: number | null;
            y: number | null;
        }[];
    }[];
}

export const makeDetailForm = (
    route?: RouteDetailFields | null,
): RouteDetailForm => ({
    location: route?.location ?? '',
    activation_time: toTimeInput(route?.activation_time),
    start_time: toTimeInput(route?.start_time),
    maps_url: route?.maps_url ?? '',
    map_embed_url: route?.map_embed_url ?? '',
    current_map_image: route?.map_image ?? null,
    map_image: null,
    remove_map_image: false,
    distances: (route?.distances ?? []).map((distance) => ({
        label: distance.label,
        path: distance.path ?? '',
        gpx: distance.gpx ?? '',
        gpx_km: distance.gpx_km ?? null,
        gpx_file: null,
        gpx_name: distance.gpx_name ?? '',
        points: (distance.points ?? []).map((point) => ({
            km: point.km ?? '',
            type: point.type,
            title: point.title,
            description: point.description ?? '',
            x: point.x ?? null,
            y: point.y ?? null,
        })),
    })),
});

/** Datos a enviar junto con el formulario de la ruta (FormData). */
export const detailPayload = (detail: RouteDetailForm) => ({
    location: detail.location,
    activation_time: detail.activation_time,
    start_time: detail.start_time,
    maps_url: detail.maps_url,
    map_embed_url: detail.map_embed_url,
    map_image: detail.map_image,
    remove_map_image: detail.remove_map_image,
    distances: detail.distances.map((distance) => ({
        label: distance.label,
        // Un solo punto todavía no es un camino.
        path: distance.path.includes(' ') ? distance.path : '',
        gpx: distance.gpx,
        gpx_file: distance.gpx_file,
        gpx_name: distance.gpx_name.trim(),
        points: distance.points.map((point) => ({
            km: point.km === null ? '' : point.km,
            type: point.type,
            title: point.title,
            description: point.description,
            x: point.x === null ? '' : point.x,
            y: point.y === null ? '' : point.y,
        })),
    })),
});

/** El punto tiene posición sobre la imagen del mapa. */
export const isPlaced = (point: { x?: number | null; y?: number | null }): boolean =>
    typeof point.x === 'number' && typeof point.y === 'number';

/** Coordenadas (en %) del camino dibujado. */
export const parsePath = (
    path: string | null | undefined,
): { x: number; y: number }[] =>
    (path ?? '')
        .split(' ')
        .filter(Boolean)
        .map((pair) => {
            const [x, y] = pair.split(',').map(Number);

            return { x, y };
        });

/** La distancia tiene algo que mostrar sobre el mapa. */
export const hasMapContent = (distance: RouteDistance): boolean =>
    !!distance.path || (distance.points ?? []).some(isPlaced);

interface Position {
    x: number;
    y: number;
}

/** Distancia de un punto al tramo a-b. */
const distanceToSegment = (point: Position, a: Position, b: Position): number => {
    const dx = b.x - a.x;
    const dy = b.y - a.y;
    const length = dx * dx + dy * dy;
    const along = length
        ? Math.min(1, Math.max(0, ((point.x - a.x) * dx + (point.y - a.y) * dy) / length))
        : 0;

    return Math.hypot(point.x - a.x - dx * along, point.y - a.y - dy * along);
};

/**
 * Quita el temblor de un trazo: endereza los tramos y conserva las
 * vueltas (Ramer-Douglas-Peucker).
 */
export const simplifyLine = (line: Position[], tolerance: number): Position[] => {
    if (line.length < 3) {
        return line;
    }

    const last = line.length - 1;
    let farthest = 0;
    let distance = 0;

    for (let i = 1; i < last; i++) {
        const value = distanceToSegment(line[i], line[0], line[last]);

        if (value > distance) {
            farthest = i;
            distance = value;
        }
    }

    if (distance <= tolerance) {
        return [line[0], line[last]];
    }

    return [
        ...simplifyLine(line.slice(0, farthest + 1), tolerance).slice(0, -1),
        ...simplifyLine(line.slice(farthest), tolerance),
    ];
};
