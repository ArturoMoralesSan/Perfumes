<script setup lang="ts">
/**
 * Formulario del "Detalle de la ruta": lugar, horarios, mapa y los
 * puntos del recorrido (salida, hidratación, retornos, meta) por distancia.
 */
import {
    ArrowDown,
    ArrowUp,
    Crosshair,
    FileUp,
    ImagePlus,
    Map as MapIcon,
    MapPin,
    Pencil,
    Plus,
    Route as RouteIcon,
    Trash2,
    Undo2,
    X,
} from 'lucide-vue-next';
import { computed, onBeforeUnmount, ref, watch } from 'vue';

import GpxThumbnail from '@/components/admin/GpxThumbnail.vue';
import RouteMapCanvas from '@/components/landing/RouteMapCanvas.vue';
import type { RouteDetailForm, RoutePointType } from '@/lib/routeDetail';
import { isPlaced, kmShort, POINT_TYPES, pointTypeLabel } from '@/lib/routeDetail';

const detail = defineModel<RouteDetailForm>({ required: true });

defineProps<{
    errors: Partial<Record<string, string>>;
}>();

/*
|--------------------------------------------------------------------------
| Imagen del mapa
|--------------------------------------------------------------------------
*/

const mapInput = ref<HTMLInputElement | null>(null);
const newMapPreview = ref<string | null>(null);

const mapPreview = computed(() => {
    if (newMapPreview.value) {
        return newMapPreview.value;
    }

    if (detail.value.current_map_image && !detail.value.remove_map_image) {
        return `/storage/${detail.value.current_map_image}`;
    }

    return null;
});

const revokePreview = () => {
    if (newMapPreview.value) {
        URL.revokeObjectURL(newMapPreview.value);
        newMapPreview.value = null;
    }
};

const onMapSelected = (event: Event) => {
    const file = (event.target as HTMLInputElement).files?.[0];

    if (!file) {
        return;
    }

    revokePreview();
    detail.value.map_image = file;
    detail.value.remove_map_image = false;
    newMapPreview.value = URL.createObjectURL(file);
};

const removeMap = () => {
    revokePreview();
    detail.value.map_image = null;
    detail.value.remove_map_image = !!detail.value.current_map_image;

    if (mapInput.value) {
        mapInput.value.value = '';
    }
};

onBeforeUnmount(revokePreview);

/*
|--------------------------------------------------------------------------
| Distancias y puntos
|--------------------------------------------------------------------------
*/

const activeDistance = ref(0);

watch(
    () => detail.value.distances.length,
    (length) => {
        if (activeDistance.value > length - 1) {
            activeDistance.value = Math.max(0, length - 1);
        }
    },
);

const addDistance = () => {
    const isFirst = detail.value.distances.length === 0;

    detail.value.distances.push({
        label: '',
        path: '',
        gpx: '',
        gpx_km: null,
        gpx_file: null,
        gpx_name: '',
        points: isFirst
            ? [
                  { km: 0, type: 'salida', title: 'Salida', description: '', x: null, y: null },
                  { km: '', type: 'meta', title: 'Meta', description: '', x: null, y: null },
              ]
            : [],
    });

    activeDistance.value = detail.value.distances.length - 1;
};

/** Copia los puntos de la distancia activa a una nueva (ej. 5K a partir de 10K). */
const duplicateDistance = (index: number) => {
    const source = detail.value.distances[index];

    detail.value.distances.splice(index + 1, 0, {
        label: `${source.label} (copia)`,
        path: source.path,
        // El GPX es de cada distancia: no se copia.
        gpx: '',
        gpx_km: null,
        gpx_file: null,
        gpx_name: '',
        points: source.points.map((point) => ({ ...point })),
    });

    activeDistance.value = index + 1;
};

/*
|--------------------------------------------------------------------------
| Ubicar puntos sobre el mapa
|--------------------------------------------------------------------------
| Se selecciona un punto (o se toma el siguiente sin ubicar) y se hace
| clic en la imagen. Los marcadores se pueden arrastrar para ajustar.
*/

const selectedPoint = ref<number | null>(null);

watch(activeDistance, () => {
    selectedPoint.value = null;
});

const activePoints = computed(
    () => detail.value.distances[activeDistance.value]?.points ?? [],
);

const nextUnplaced = computed(() => {
    const index = activePoints.value.findIndex((point) => !isPlaced(point));

    return index === -1 ? null : index;
});

const placementTarget = computed(() => selectedPoint.value ?? nextUnplaced.value);

const placementHint = computed(() => {
    const target = placementTarget.value;

    if (!activePoints.value.length) {
        return 'Agrega puntos abajo y luego ubícalos haciendo clic en el mapa.';
    }

    if (target === null) {
        return 'Todos los puntos están ubicados. Arrástralos para ajustar, o selecciona uno y haz clic donde va.';
    }

    const point = activePoints.value[target];

    return `Haz clic en el mapa para ubicar el punto ${target + 1}: «${point.title || pointTypeLabel(point.type)}».`;
});

const onPlace = (x: number, y: number) => {
    const target = placementTarget.value;

    if (target === null) {
        selectedPoint.value = null;

        return;
    }

    const point = activePoints.value[target];
    point.x = x;
    point.y = y;

    // Después de ubicar uno, pasa al siguiente sin ubicar.
    selectedPoint.value = null;
};

const onMove = (index: number, x: number, y: number) => {
    const point = activePoints.value[index];

    if (point) {
        point.x = x;
        point.y = y;
        selectedPoint.value = index;
    }
};

const toggleSelect = (index: number) => {
    selectedPoint.value = selectedPoint.value === index ? null : index;
};

const clearPosition = (index: number) => {
    const point = activePoints.value[index];
    point.x = null;
    point.y = null;
    selectedPoint.value = index;
};

/*
|--------------------------------------------------------------------------
| Dibujar el camino
|--------------------------------------------------------------------------
*/

const isDrawing = ref(false);

/** Caminos anteriores de la distancia activa, para deshacer. */
const pathHistory = ref<string[]>([]);

watch(
    () => detail.value.distances[activeDistance.value],
    () => {
        pathHistory.value = [];
    },
);

const setDrawing = (value: boolean) => {
    isDrawing.value = value;
    selectedPoint.value = null;
};

const setPath = (path: string) => {
    const distance = detail.value.distances[activeDistance.value];

    pathHistory.value.push(distance.path);
    distance.path = path;
};

const onStroke = (stroke: string) => {
    const { path } = detail.value.distances[activeDistance.value];

    setPath(path ? `${path} ${stroke}` : stroke);
};

const undoPath = () => {
    const previous = pathHistory.value.pop();

    if (previous !== undefined) {
        detail.value.distances[activeDistance.value].path = previous;
    }
};

const removeDistance = (index: number) => {
    detail.value.distances.splice(index, 1);
};

/** Archivo GPX de la distancia. */
const onGpxSelected = (event: Event, distanceIndex: number) => {
    const input = event.target as HTMLInputElement;
    const file = input.files?.[0];

    if (file) {
        const distance = detail.value.distances[distanceIndex];

        distance.gpx_file = file;

        // Sugiere el nombre del archivo; la persona lo puede cambiar.
        if (!distance.gpx_name.trim()) {
            distance.gpx_name = file.name.replace(/\.gpx$/i, '');
        }
    }

    // Permite volver a elegir el mismo archivo.
    input.value = '';
};

const removeGpx = (distanceIndex: number) => {
    const distance = detail.value.distances[distanceIndex];

    // Primero descarta el archivo nuevo; si no hay, el guardado.
    if (distance.gpx_file) {
        distance.gpx_file = null;
    } else {
        distance.gpx = '';
        distance.gpx_km = null;
    }

    if (!distance.gpx && !distance.gpx_file) {
        distance.gpx_name = '';
    }
};

type FormPoint = RouteDetailForm['distances'][number]['points'][number];

/** Título sugerido: "2K" para los kilómetros, el nombre del tipo en los demás. */
const defaultTitle = (point: Pick<FormPoint, 'type' | 'km'>) =>
    (point.type === 'kilometro' && kmShort(point.km)) || pointTypeLabel(point.type);

/** El título sigue siendo el sugerido (no lo escribió la persona). */
const hasDefaultTitle = (point: FormPoint) =>
    !point.title.trim() || point.title === defaultTitle(point);

const addPoint = (distanceIndex: number, type: RoutePointType = 'hidratacion') => {
    const points = detail.value.distances[distanceIndex].points;
    let km: FormPoint['km'] = '';
    let index = points.length;

    if (type === 'kilometro') {
        // Sigue la numeración y entra en su lugar: 1K, 2K… antes de la meta.
        const next =
            Math.max(
                0,
                ...points
                    .filter((point) => point.type === 'kilometro')
                    .map((point) => Math.floor(Number(point.km) || 0)),
            ) + 1;
        const after = points.findIndex(
            (point) =>
                point.type === 'meta' ||
                (point.km !== '' && point.km !== null && Number(point.km) > next),
        );

        km = next;
        index = after === -1 ? points.length : after;
    }

    points.splice(index, 0, {
        km,
        type,
        title: defaultTitle({ type, km }),
        description: '',
        x: null,
        y: null,
    });

    selectedPoint.value = index;
};

const removePoint = (distanceIndex: number, pointIndex: number) => {
    detail.value.distances[distanceIndex].points.splice(pointIndex, 1);
    selectedPoint.value = null;
};

const movePoint = (distanceIndex: number, pointIndex: number, offset: -1 | 1) => {
    const points = detail.value.distances[distanceIndex].points;
    const target = pointIndex + offset;

    if (target < 0 || target >= points.length) {
        return;
    }

    [points[pointIndex], points[target]] = [points[target], points[pointIndex]];
    selectedPoint.value = null;
};

/** Ordena por km (los puntos sin km se quedan al final). */
const sortByKm = (distanceIndex: number) => {
    detail.value.distances[distanceIndex].points.sort((a, b) => {
        const kmA = a.km === '' || a.km === null ? Infinity : Number(a.km);
        const kmB = b.km === '' || b.km === null ? Infinity : Number(b.km);

        return kmA - kmB;
    });
};

const toKm = (value: string): FormPoint['km'] =>
    value === '' ? '' : Number(value);

/** Cambia tipo o km; si el título era el sugerido, también se actualiza. */
const updatePoint = (point: FormPoint, change: Partial<FormPoint>) => {
    const suggested = hasDefaultTitle(point);

    Object.assign(point, change);

    if (suggested) {
        point.title = defaultTitle(point);
    }
};

const hasDistanceErrors = (errors: Partial<Record<string, string>>, index: number) =>
    Object.keys(errors).some((key) => key.startsWith(`distances.${index}.`));
</script>

<template>
    <section class="admin-form-card">
        <div class="show-card-header">
            <div>
                <p class="show-card-eyebrow">Recorrido</p>

                <h2 class="show-card-title">Detalle de la ruta</h2>

                <p class="show-card-description">
                    Lugar, horarios, mapa y los puntos importantes del
                    recorrido (salida, hidratación, retornos y meta) por
                    cada distancia. Todo es opcional.
                </p>
            </div>

            <div class="show-card-icon">
                <RouteIcon :size="17" :stroke-width="2" />
            </div>
        </div>

        <div class="show-card-body">
            <!-- LUGAR Y HORARIOS -->
            <div class="form-grid form-grid-3">
                <div class="form-field form-field-full">
                    <label for="route_location" class="form-label">
                        Lugar / punto de encuentro
                    </label>

                    <input
                        id="route_location"
                        v-model="detail.location"
                        type="text"
                        class="form-input"
                        maxlength="255"
                        placeholder="Ej. Parque Guadiana · entrada principal"
                    />

                    <p v-if="errors.location" class="form-error">
                        {{ errors.location }}
                    </p>
                </div>

                <div class="form-field">
                    <label for="route_activation" class="form-label">
                        Activación (calentamiento)
                    </label>

                    <input
                        id="route_activation"
                        v-model="detail.activation_time"
                        type="time"
                        class="form-input"
                    />

                    <p v-if="errors.activation_time" class="form-error">
                        {{ errors.activation_time }}
                    </p>
                </div>

                <div class="form-field">
                    <label for="route_start" class="form-label">
                        Salida
                    </label>

                    <input
                        id="route_start"
                        v-model="detail.start_time"
                        type="time"
                        class="form-input"
                    />

                    <p v-if="errors.start_time" class="form-error">
                        {{ errors.start_time }}
                    </p>
                </div>
            </div>

            <!-- MAPA -->
            <div class="detail-block">
                <h3 class="detail-block-title">
                    <MapIcon :size="15" />
                    Mapa del recorrido
                </h3>

                <div class="form-grid">
                    <div class="form-field">
                        <span class="form-label">Imagen del mapa</span>

                        <div class="map-upload">
                            <img
                                v-if="mapPreview"
                                :src="mapPreview"
                                alt="Vista previa del mapa"
                                class="map-preview"
                            />

                            <button
                                v-else
                                type="button"
                                class="map-dropzone"
                                @click="mapInput?.click()"
                            >
                                <ImagePlus :size="22" />
                                Subir imagen (JPG, PNG o WEBP, máx. 10 MB)
                            </button>

                            <div v-if="mapPreview" class="map-actions">
                                <button
                                    type="button"
                                    class="admin-btn admin-btn-secondary"
                                    @click="mapInput?.click()"
                                >
                                    Cambiar
                                </button>

                                <button
                                    type="button"
                                    class="admin-btn admin-btn-secondary"
                                    @click="removeMap"
                                >
                                    <Trash2 :size="14" />
                                    Quitar
                                </button>
                            </div>

                            <input
                                ref="mapInput"
                                type="file"
                                accept="image/jpeg,image/png,image/webp"
                                hidden
                                @change="onMapSelected"
                            />
                        </div>

                        <p class="form-hint">
                            Puede ser una captura de Strava, Garmin o un
                            diseño con el recorrido marcado.
                        </p>

                        <p v-if="errors.map_image" class="form-error">
                            {{ errors.map_image }}
                        </p>
                    </div>

                    <div class="form-field map-links">
                        <div>
                            <label for="route_embed" class="form-label">
                                Mapa interactivo (Google My Maps)
                            </label>

                            <textarea
                                id="route_embed"
                                v-model="detail.map_embed_url"
                                class="form-textarea form-textarea-sm"
                                rows="3"
                                placeholder="https://www.google.com/maps/d/viewer?mid=..."
                            ></textarea>

                            <p class="form-hint">
                                Opcional. Pega el enlace de tu mapa de
                                Google My Maps (debe ser público) o el
                                código «Insertar mapa». Si lo pones, se
                                muestra en lugar de la imagen.
                            </p>

                            <p v-if="errors.map_embed_url" class="form-error">
                                {{ errors.map_embed_url }}
                            </p>
                        </div>

                        <div>
                            <label for="route_maps_url" class="form-label">
                                Enlace «Abrir en Maps»
                            </label>

                            <input
                                id="route_maps_url"
                                v-model="detail.maps_url"
                                type="url"
                                class="form-input"
                                placeholder="https://maps.app.goo.gl/..."
                            />

                            <p class="form-hint">
                                Enlace del punto de salida en Google Maps.
                            </p>

                            <p v-if="errors.maps_url" class="form-error">
                                {{ errors.maps_url }}
                            </p>
                        </div>
                    </div>
                </div>
            </div>

            <!-- DISTANCIAS -->
            <div class="detail-block">
                <div class="detail-block-head">
                    <h3 class="detail-block-title">
                        <RouteIcon :size="15" />
                        Puntos del recorrido por distancia
                    </h3>

                    <button
                        type="button"
                        class="admin-btn admin-btn-secondary"
                        @click="addDistance"
                    >
                        <Plus :size="14" />
                        Agregar distancia
                    </button>
                </div>

                <p v-if="!detail.distances.length" class="detail-empty">
                    Agrega una distancia (ej. «5 km», «10 km») para
                    marcar salida, hidratación, retornos y meta.
                </p>

                <template v-else>
                    <div class="distance-tabs" role="tablist">
                        <button
                            v-for="(distance, index) in detail.distances"
                            :key="index"
                            type="button"
                            role="tab"
                            class="distance-tab"
                            :class="{
                                'is-active': index === activeDistance,
                                'has-error': hasDistanceErrors(errors, index),
                            }"
                            :aria-selected="index === activeDistance"
                            @click="activeDistance = index"
                        >
                            {{ distance.label || `Distancia ${index + 1}` }}
                            <small>{{ distance.points.length }}</small>
                        </button>
                    </div>

                    <template
                        v-for="(distance, dIndex) in detail.distances"
                        :key="dIndex"
                    >
                        <div v-if="dIndex === activeDistance" class="distance-panel">
                            <div class="distance-panel-head">
                                <div class="form-field">
                                    <label
                                        :for="`distance_label_${dIndex}`"
                                        class="form-label"
                                    >
                                        Nombre de la distancia
                                        <span class="required">*</span>
                                    </label>

                                    <input
                                        :id="`distance_label_${dIndex}`"
                                        v-model="distance.label"
                                        type="text"
                                        class="form-input"
                                        maxlength="50"
                                        placeholder="Ej. 10 km"
                                    />

                                    <p
                                        v-if="errors[`distances.${dIndex}.label`]"
                                        class="form-error"
                                    >
                                        {{ errors[`distances.${dIndex}.label`] }}
                                    </p>
                                </div>

                                <div class="distance-panel-actions">
                                    <button
                                        type="button"
                                        class="admin-btn admin-btn-secondary"
                                        title="Crear otra distancia con estos mismos puntos"
                                        @click="duplicateDistance(dIndex)"
                                    >
                                        Duplicar
                                    </button>

                                    <button
                                        type="button"
                                        class="admin-btn admin-btn-secondary is-danger"
                                        @click="removeDistance(dIndex)"
                                    >
                                        <Trash2 :size="14" />
                                        Eliminar
                                    </button>
                                </div>
                            </div>

                            <!-- AGREGAR PUNTOS -->
                            <div class="points-add">
                                <span class="points-add-label">Agregar punto:</span>

                                <button
                                    v-for="type in POINT_TYPES"
                                    :key="type.value"
                                    type="button"
                                    class="chip-btn"
                                    @click="addPoint(dIndex, type.value)"
                                >
                                    <Plus :size="13" />
                                    {{ type.label }}
                                </button>

                                <button
                                    v-if="distance.points.length > 1"
                                    type="button"
                                    class="chip-btn chip-btn-ghost"
                                    @click="sortByKm(dIndex)"
                                >
                                    Ordenar por km
                                </button>
                            </div>

                            <div v-if="distance.points.length" class="points-table">
                                <div class="points-row points-row-head">
                                    <span>#</span>
                                    <span>Km</span>
                                    <span>Tipo</span>
                                    <span>Título</span>
                                    <span>Descripción</span>
                                    <span></span>
                                </div>

                                <div
                                    v-for="(point, pIndex) in distance.points"
                                    :key="pIndex"
                                    class="points-row"
                                    :class="{ 'is-selected': selectedPoint === pIndex }"
                                >
                                    <button
                                        type="button"
                                        class="point-locate"
                                        :class="[
                                            `is-${point.type}`,
                                            { 'is-placed': isPlaced(point) },
                                        ]"
                                        :title="
                                            isPlaced(point)
                                                ? 'Ubicado en el mapa. Clic para seleccionarlo y moverlo.'
                                                : 'Sin ubicar. Clic para seleccionarlo y luego clic en el mapa.'
                                        "
                                        :aria-pressed="selectedPoint === pIndex"
                                        @click="toggleSelect(pIndex)"
                                    >
                                        {{ pIndex + 1 }}
                                    </button>

                                    <div>
                                        <input
                                            :value="point.km"
                                            type="number"
                                            min="0"
                                            step="0.1"
                                            class="form-input"
                                            placeholder="2.5"
                                            aria-label="Kilómetro"
                                            @input="
                                                updatePoint(point, {
                                                    km: toKm(($event.target as HTMLInputElement).value),
                                                })
                                            "
                                        />
                                        <p
                                            v-if="errors[`distances.${dIndex}.points.${pIndex}.km`]"
                                            class="form-error"
                                        >
                                            {{ errors[`distances.${dIndex}.points.${pIndex}.km`] }}
                                        </p>
                                    </div>

                                    <select
                                        :value="point.type"
                                        class="form-input"
                                        aria-label="Tipo de punto"
                                        @change="
                                            updatePoint(point, {
                                                type: ($event.target as HTMLSelectElement).value as RoutePointType,
                                            })
                                        "
                                    >
                                        <option
                                            v-for="type in POINT_TYPES"
                                            :key="type.value"
                                            :value="type.value"
                                        >
                                            {{ type.label }}
                                        </option>
                                    </select>

                                    <div>
                                        <input
                                            v-model="point.title"
                                            type="text"
                                            class="form-input"
                                            maxlength="120"
                                            placeholder="Retorno 5 km"
                                            aria-label="Título"
                                        />
                                        <p
                                            v-if="errors[`distances.${dIndex}.points.${pIndex}.title`]"
                                            class="form-error"
                                        >
                                            {{ errors[`distances.${dIndex}.points.${pIndex}.title`] }}
                                        </p>
                                    </div>

                                    <input
                                        v-model="point.description"
                                        type="text"
                                        class="form-input"
                                        maxlength="255"
                                        placeholder="Cerca de Balcones"
                                        aria-label="Descripción"
                                    />

                                    <div class="point-actions">
                                        <button
                                            type="button"
                                            class="icon-btn"
                                            :disabled="!isPlaced(point)"
                                            aria-label="Quitar del mapa"
                                            title="Quitar del mapa"
                                            @click="clearPosition(pIndex)"
                                        >
                                            <X :size="14" />
                                        </button>

                                        <button
                                            type="button"
                                            class="icon-btn"
                                            :disabled="pIndex === 0"
                                            aria-label="Subir"
                                            @click="movePoint(dIndex, pIndex, -1)"
                                        >
                                            <ArrowUp :size="14" />
                                        </button>

                                        <button
                                            type="button"
                                            class="icon-btn"
                                            :disabled="pIndex === distance.points.length - 1"
                                            aria-label="Bajar"
                                            @click="movePoint(dIndex, pIndex, 1)"
                                        >
                                            <ArrowDown :size="14" />
                                        </button>

                                        <button
                                            type="button"
                                            class="icon-btn is-danger"
                                            aria-label="Eliminar punto"
                                            @click="removePoint(dIndex, pIndex)"
                                        >
                                            <Trash2 :size="14" />
                                        </button>
                                    </div>
                                </div>
                            </div>

                            <!-- MAPA CON PUNTOS -->
                            <div v-if="mapPreview" class="map-placer">
                                <div class="map-tools">
                                    <button
                                        type="button"
                                        class="chip-btn"
                                        :class="{ 'is-on': !isDrawing }"
                                        :aria-pressed="!isDrawing"
                                        @click="setDrawing(false)"
                                    >
                                        <MapPin :size="13" />
                                        Ubicar puntos
                                    </button>

                                    <button
                                        type="button"
                                        class="chip-btn"
                                        :class="{ 'is-on': isDrawing }"
                                        :aria-pressed="isDrawing"
                                        @click="setDrawing(true)"
                                    >
                                        <Pencil :size="13" />
                                        Dibujar camino
                                    </button>

                                    <template v-if="isDrawing">
                                        <button
                                            type="button"
                                            class="chip-btn"
                                            :disabled="!pathHistory.length"
                                            @click="undoPath"
                                        >
                                            <Undo2 :size="13" />
                                            Deshacer
                                        </button>

                                        <button
                                            type="button"
                                            class="chip-btn"
                                            :disabled="!distance.path"
                                            @click="setPath('')"
                                        >
                                            <Trash2 :size="13" />
                                            Borrar camino
                                        </button>
                                    </template>
                                </div>

                                <p class="map-placer-hint">
                                    <component
                                        :is="isDrawing ? Pencil : Crosshair"
                                        :size="15"
                                    />
                                    {{
                                        isDrawing
                                            ? 'Arrastra sobre el mapa para trazar el camino, o haz clic para agregarlo tramo por tramo. El temblor se corrige solo; puedes soltar y continuar.'
                                            : placementHint
                                    }}
                                </p>

                                <p
                                    v-if="errors[`distances.${dIndex}.path`]"
                                    class="form-error"
                                >
                                    {{ errors[`distances.${dIndex}.path`] }}
                                </p>

                                <RouteMapCanvas
                                    :image="mapPreview"
                                    :points="distance.points"
                                    :path="distance.path"
                                    :drawing="isDrawing"
                                    editable
                                    :active="selectedPoint"
                                    @place="onPlace"
                                    @move="onMove"
                                    @select="selectedPoint = $event"
                                    @stroke="onStroke"
                                />

                                <p v-if="isDrawing" class="form-hint">
                                    Si no dibujas un camino, la página une los
                                    puntos en orden. Recuerda guardar la ruta.
                                </p>

                                <p v-else class="form-hint">
                                    Arrastra los puntos para moverlos. Con un
                                    punto seleccionado también puedes usar las
                                    flechas del teclado (Shift = más rápido).
                                </p>
                            </div>

                            <p v-else class="detail-empty">
                                <MapPin :size="15" />
                                Sube una imagen del mapa (arriba) para poder
                                ubicar estos puntos encima.
                            </p>

                            <!-- GPX -->
                            <div class="form-field">
                                <span class="form-label">
                                    Archivo GPX
                                </span>

                                <div class="map-tools">
                                    <label class="chip-btn">
                                        <FileUp :size="13" />
                                        {{
                                            distance.gpx || distance.gpx_file
                                                ? 'Cambiar GPX'
                                                : 'Subir GPX'
                                        }}
                                        <input
                                            type="file"
                                            class="gpx-input"
                                            accept=".gpx,application/gpx+xml,application/xml,text/xml,application/octet-stream"
                                            @change="onGpxSelected($event, dIndex)"
                                        />
                                    </label>

                                    <span
                                        v-if="distance.gpx || distance.gpx_file"
                                        class="gpx-status"
                                    >
                                        <template v-if="distance.gpx_file">
                                            {{ distance.gpx_file.name }} (se sube al guardar)
                                        </template>
                                        <template v-else>
                                            GPX guardado
                                            <template v-if="distance.gpx_km">
                                                · {{ distance.gpx_km }} km
                                            </template>
                                        </template>

                                        <button
                                            type="button"
                                            class="icon-btn is-danger"
                                            aria-label="Quitar GPX"
                                            title="Quitar GPX"
                                            @click="removeGpx(dIndex)"
                                        >
                                            <X :size="14" />
                                        </button>
                                    </span>
                                </div>

                                <div
                                    v-if="distance.gpx || distance.gpx_file"
                                    class="gpx-preview"
                                >
                                    <GpxThumbnail
                                        :file="distance.gpx_file"
                                        :src="distance.gpx ? `/storage/${distance.gpx}` : null"
                                    />

                                    <label class="gpx-name">
                                        <span class="form-label">
                                            Nombre del archivo
                                        </span>
                                        <span class="gpx-name-input">
                                            <input
                                                v-model="distance.gpx_name"
                                                type="text"
                                                class="form-input"
                                                maxlength="80"
                                                placeholder="Ej. Sonríe Corriendo 5K"
                                            />
                                            <span class="gpx-name-ext">.gpx</span>
                                        </span>
                                        <span class="form-hint">
                                            Así se llamará el archivo que descarguen los
                                            corredores. Si lo dejas vacío se usa el
                                            nombre de la ruta y la distancia.
                                        </span>
                                    </label>
                                </div>

                                <p
                                    v-if="errors[`distances.${dIndex}.gpx_name`]"
                                    class="form-error"
                                >
                                    {{ errors[`distances.${dIndex}.gpx_name`] }}
                                </p>

                                <p class="form-hint">
                                    Expórtalo de Strava, Garmin u otra app. Se
                                    publica solo el recorrido, sin horas ni
                                    pulso de quien lo grabó. Al guardar también se
                                    crea el enlace a Google Maps.
                                </p>

                                <p
                                    v-if="errors[`distances.${dIndex}.gpx_file`]"
                                    class="form-error"
                                >
                                    {{ errors[`distances.${dIndex}.gpx_file`] }}
                                </p>
                            </div>
                        </div>
                    </template>
                </template>
            </div>
        </div>
    </section>
</template>

<style scoped>
.admin-form-card {
    width: 100%;
    overflow: hidden;
}

.show-card-header {
    display: flex;
    align-items: flex-start;
    justify-content: space-between;
    gap: 20px;
    padding: 21px 24px;
    border-bottom: 1px solid var(--sc-page-border);
}

.show-card-eyebrow {
    margin: 0 0 5px;
    color: #91a1ac;
    font-size: 11px;
    font-weight: 700;
    letter-spacing: 0.06em;
    text-transform: uppercase;
}

.show-card-title {
    margin: 0;
    color: var(--sc-page-text);
    font-size: 16px;
    font-weight: 700;
}

.show-card-description {
    margin: 6px 0 0;
    color: #8999a4;
    font-size: 12px;
    line-height: 1.55;
}

.show-card-icon {
    display: flex;
    align-items: center;
    justify-content: center;
    width: 34px;
    height: 34px;
    flex: 0 0 34px;
    border: 1px solid #dce9ef;
    border-radius: 9px;
    background: #f5f9fb;
    color: #7592a3;
}

.show-card-body {
    display: flex;
    flex-direction: column;
    gap: 26px;
    padding: 23px 24px;
}

.form-grid {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 20px;
}

.form-grid-3 .form-field-full {
    grid-column: 1 / -1;
}

.form-field {
    min-width: 0;
}

.form-label {
    display: block;
    margin-bottom: 7px;
    color: var(--sc-page-text);
    font-size: 12px;
    font-weight: 700;
}

.required {
    color: #d94c9a;
}

.form-input,
.form-textarea {
    display: block;
    width: 100%;
    border: 1px solid #dce7ec;
    border-radius: 9px;
    background: #ffffff;
    color: var(--sc-page-text);
    font-family: inherit;
    font-size: 13px;
    outline: none;
    transition:
        border-color 0.15s ease,
        box-shadow 0.15s ease;
}

.form-input {
    min-height: 40px;
    padding: 0 11px;
}

.form-textarea {
    padding: 10px 12px;
    resize: vertical;
    line-height: 1.5;
}

.form-textarea-sm {
    min-height: 76px;
}

.form-input:focus,
.form-textarea:focus {
    border-color: #a9d9f2;
    box-shadow: 0 0 0 3px rgba(36, 158, 219, 0.08);
}

.form-input::placeholder,
.form-textarea::placeholder {
    color: #a3b0b8;
}

.form-hint {
    margin: 6px 0 0;
    color: #91a1ac;
    font-size: 11px;
    line-height: 1.4;
}

.form-error {
    margin: 6px 0 0;
    color: #c55b66;
    font-size: 11px;
    line-height: 1.4;
}

/* Bloques */
.detail-block {
    padding-top: 22px;
    border-top: 1px dashed #e2ebf0;
}

.detail-block-head {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 12px;
    margin-bottom: 14px;
}

.detail-block-title {
    display: flex;
    align-items: center;
    gap: 7px;
    margin: 0 0 14px;
    color: var(--sc-page-text);
    font-size: 13px;
    font-weight: 700;
}

.detail-block-head .detail-block-title {
    margin: 0;
}

.detail-empty {
    margin: 0;
    padding: 18px;
    border: 1px dashed #dce7ec;
    border-radius: 10px;
    color: #8999a4;
    font-size: 12px;
    text-align: center;
}

/* Mapa */
.map-upload {
    display: flex;
    flex-direction: column;
    gap: 10px;
}

.map-preview {
    width: 100%;
    max-height: 240px;
    object-fit: contain;
    border: 1px solid #dce7ec;
    border-radius: 10px;
    background: #f5f9fb;
}

.map-dropzone {
    display: flex;
    flex-direction: column;
    align-items: center;
    justify-content: center;
    gap: 8px;
    min-height: 150px;
    padding: 16px;
    border: 1.5px dashed #c9dbe5;
    border-radius: 10px;
    background: #f8fbfd;
    color: #7592a3;
    font: inherit;
    font-size: 12px;
    cursor: pointer;
}

.map-dropzone:hover {
    border-color: #249edb;
    color: #249edb;
}

.map-actions {
    display: flex;
    gap: 8px;
}

.map-links {
    display: flex;
    flex-direction: column;
    gap: 16px;
}

/* Distancias */
.distance-tabs {
    display: flex;
    flex-wrap: wrap;
    gap: 6px;
    margin-bottom: 14px;
}

.distance-tab {
    display: inline-flex;
    align-items: center;
    gap: 7px;
    padding: 7px 13px;
    border: 1px solid #dce7ec;
    border-radius: 999px;
    background: #fff;
    color: #5b6f7c;
    font: inherit;
    font-size: 12px;
    font-weight: 700;
    cursor: pointer;
}

.distance-tab small {
    padding: 1px 6px;
    border-radius: 999px;
    background: #eef3f6;
    font-size: 10px;
}

.distance-tab.is-active {
    border-color: #249edb;
    background: #249edb;
    color: #fff;
}

.distance-tab.is-active small {
    background: rgba(255, 255, 255, 0.25);
}

.distance-tab.has-error {
    border-color: #c55b66;
}

.distance-panel {
    display: flex;
    flex-direction: column;
    gap: 16px;
    padding: 16px;
    border: 1px solid #e2ebf0;
    border-radius: 12px;
    background: #fbfdfe;
}

.distance-panel-head {
    display: flex;
    align-items: flex-end;
    justify-content: space-between;
    gap: 14px;
}

.distance-panel-head .form-field {
    flex: 0 1 260px;
}

.distance-panel-actions {
    display: flex;
    gap: 8px;
}

.is-danger {
    color: #c55b66;
}

.points-table {
    display: flex;
    flex-direction: column;
    gap: 8px;
}

.points-row {
    display: grid;
    grid-template-columns: 34px 82px 140px minmax(0, 1fr) minmax(0, 1.2fr) 128px;
    align-items: start;
    gap: 8px;
}

.points-row.is-selected {
    margin: 0 -8px;
    padding: 6px 8px;
    border-radius: 10px;
    background: #eaf5fc;
}

.point-locate {
    width: 32px;
    height: 32px;
    margin-top: 4px;
    border: 2px dashed var(--point-color);
    border-radius: 50%;
    background: #fff;
    color: var(--point-color);
    font: inherit;
    font-size: 12px;
    font-weight: 800;
    cursor: pointer;
}

.point-locate.is-placed {
    border-style: solid;
    background: var(--point-color);
    color: #fff;
}

.points-row.is-selected .point-locate {
    box-shadow: 0 0 0 3px rgba(36, 158, 219, 0.35);
}

.point-locate.is-salida {
    --point-color: #1769a8;
}

.point-locate.is-kilometro {
    --point-color: #d11f2f;
}

.point-locate.is-hidratacion {
    --point-color: #249edb;
}

.point-locate.is-retorno {
    --point-color: #d94c9a;
}

.point-locate.is-meta {
    --point-color: #6753b7;
}

.point-locate.is-otro {
    --point-color: #64748b;
}

.map-placer {
    display: flex;
    flex-direction: column;
    gap: 10px;
}

.map-placer-hint {
    display: flex;
    align-items: center;
    gap: 8px;
    margin: 0;
    padding: 9px 12px;
    border-radius: 9px;
    background: #eaf5fc;
    color: #0f6b9c;
    font-size: 12px;
    font-weight: 600;
}

.map-placer :deep(.route-canvas img) {
    border: 1px solid #dce7ec;
    border-radius: 10px;
}

.detail-empty {
    display: flex;
    align-items: center;
    justify-content: center;
    gap: 8px;
}

.points-row-head span {
    color: #91a1ac;
    font-size: 10px;
    font-weight: 700;
    letter-spacing: 0.05em;
    text-transform: uppercase;
}

.point-actions {
    display: flex;
    gap: 4px;
    padding-top: 5px;
}

.icon-btn {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    width: 29px;
    height: 29px;
    border: 1px solid #dce7ec;
    border-radius: 8px;
    background: #fff;
    color: #5b6f7c;
    cursor: pointer;
}

.icon-btn:disabled {
    opacity: 0.4;
    cursor: default;
}

.icon-btn.is-danger:hover {
    border-color: #f0c9cd;
    background: #fdf3f4;
}

.points-add {
    display: flex;
    flex-wrap: wrap;
    gap: 6px;
}

.points-add {
    align-items: center;
}

.points-add-label {
    color: #5b6f7c;
    font-size: 12px;
    font-weight: 700;
}

.chip-btn {
    position: relative;
    display: inline-flex;
    align-items: center;
    gap: 5px;
    padding: 6px 11px;
    border: 1px dashed #b9d3e1;
    border-radius: 999px;
    background: #fff;
    color: #1769a8;
    font: inherit;
    font-size: 12px;
    font-weight: 600;
    cursor: pointer;
}

.chip-btn:hover {
    border-style: solid;
    background: #eef6fc;
}

.chip-btn:disabled {
    opacity: 0.5;
    cursor: not-allowed;
}

.chip-btn.is-on {
    border: 1px solid #1769a8;
    background: #1769a8;
    color: #fff;
}

.gpx-input {
    position: absolute;
    width: 1px;
    height: 1px;
    opacity: 0;
}

.chip-btn:focus-within {
    border-style: solid;
}

.gpx-preview {
    display: flex;
    align-items: flex-start;
    flex-wrap: wrap;
    gap: 12px;
    margin-top: 10px;
}

.gpx-name {
    display: flex;
    flex: 1 1 220px;
    flex-direction: column;
    gap: 4px;
    min-width: 0;
}

.gpx-name-input {
    display: flex;
    align-items: center;
    gap: 6px;
}

.gpx-name-input .form-input {
    flex: 1;
    min-width: 0;
}

.gpx-name-ext {
    color: #5b6f7c;
    font-size: 13px;
}

.gpx-status {
    display: inline-flex;
    align-items: center;
    gap: 8px;
    min-width: 0;
    color: #5b6f7c;
    font-size: 12px;
    overflow-wrap: anywhere;
}

.map-tools {
    display: flex;
    align-items: center;
    flex-wrap: wrap;
    gap: 8px;
}

.chip-btn-ghost {
    border-color: transparent;
    color: #5b6f7c;
}

@media (max-width: 860px) {
    .points-row {
        grid-template-columns: 34px minmax(0, 1fr);
        padding: 10px;
        border: 1px solid #e2ebf0;
        border-radius: 10px;
        background: #fff;
    }

    .points-row-head {
        display: none;
    }

    .point-actions {
        grid-column: 1 / -1;
        justify-content: flex-end;
    }
}

@media (max-width: 700px) {
    .show-card-header,
    .show-card-body {
        padding: 18px;
    }

    .form-grid {
        grid-template-columns: 1fr;
        gap: 17px;
    }

    .distance-panel-head {
        flex-direction: column;
        align-items: stretch;
    }

    .distance-panel-head .form-field {
        flex: auto;
    }
}
</style>
