<script setup lang="ts">
/**
 * Miniatura del recorrido de un GPX: se dibuja en cuanto se elige el
 * archivo (o con el GPX ya guardado), antes de guardar la ruta.
 */
import { computed, ref, watch } from 'vue';

import type { GpxPreview } from '@/lib/gpxPreview';
import { gpxPolyline, parseGpx } from '@/lib/gpxPreview';

const props = defineProps<{
    /** Archivo recién elegido. Tiene prioridad sobre `src`. */
    file?: File | null;
    /** URL del GPX guardado. */
    src?: string | null;
}>();

const emit = defineEmits<{
    /** Distancia del recorrido, o null si el archivo no se pudo leer. */
    read: [km: number | null];
}>();

const WIDTH = 160;
const HEIGHT = 110;

const preview = ref<GpxPreview | null>(null);
const status = ref<'idle' | 'loading' | 'error'>('idle');

let request = 0;

const load = async () => {
    const current = ++request;
    preview.value = null;

    if (!props.file && !props.src) {
        status.value = 'idle';

        return;
    }

    status.value = 'loading';

    try {
        const content = props.file
            ? await props.file.text()
            : await fetch(props.src as string).then((response) => {
                  if (!response.ok) {
                      throw new Error(String(response.status));
                  }

                  return response.text();
              });

        if (current !== request) {
            return;
        }

        preview.value = parseGpx(content);
    } catch {
        if (current !== request) {
            return;
        }

        preview.value = null;
    }

    status.value = preview.value ? 'idle' : 'error';
    emit('read', preview.value?.km ?? null);
};

watch(() => [props.file, props.src], load, { immediate: true });

const line = computed(() =>
    preview.value ? gpxPolyline(preview.value.points, WIDTH, HEIGHT, 10) : '',
);

const ends = computed(() => {
    const coords = line.value.split(' ');

    if (coords.length < 2) {
        return null;
    }

    const [sx, sy] = coords[0].split(',').map(Number);
    const [ex, ey] = coords[coords.length - 1].split(',').map(Number);

    return { sx, sy, ex, ey };
});
</script>

<template>
    <div
        v-if="file || src"
        class="gpx-thumb"
        :class="{ 'is-error': status === 'error' }"
    >
        <svg
            v-if="preview && ends"
            :viewBox="`0 0 ${WIDTH} ${HEIGHT}`"
            role="img"
            aria-label="Vista previa del recorrido"
        >
            <polyline :points="line" class="gpx-thumb-line" />
            <circle :cx="ends.ex" :cy="ends.ey" r="4" class="gpx-thumb-end" />
            <circle :cx="ends.sx" :cy="ends.sy" r="4" class="gpx-thumb-start" />
        </svg>

        <span v-else-if="status === 'loading'" class="gpx-thumb-msg">
            Cargando…
        </span>

        <span v-else class="gpx-thumb-msg">
            No se pudo leer el recorrido
        </span>

        <span v-if="preview" class="gpx-thumb-km">{{ preview.km }} km</span>
    </div>
</template>

<style scoped>
.gpx-thumb {
    position: relative;
    display: grid;
    place-items: center;
    width: 160px;
    height: 110px;
    flex-shrink: 0;
    border: 1px solid #d6e2ea;
    border-radius: 10px;
    background:
        linear-gradient(#eef4f8 1px, transparent 1px) 0 0 / 16px 16px,
        linear-gradient(90deg, #eef4f8 1px, transparent 1px) 0 0 / 16px 16px,
        #f9fbfd;
    overflow: hidden;
}

.gpx-thumb.is-error {
    border-color: #f1c0c0;
    background: #fff6f6;
}

.gpx-thumb svg {
    width: 100%;
    height: 100%;
}

.gpx-thumb-line {
    fill: none;
    stroke: #1769a8;
    stroke-width: 2.5;
    stroke-linecap: round;
    stroke-linejoin: round;
}

.gpx-thumb-start {
    fill: #1f9d55;
    stroke: #fff;
    stroke-width: 1.5;
}

.gpx-thumb-end {
    fill: #d64545;
    stroke: #fff;
    stroke-width: 1.5;
}

.gpx-thumb-msg {
    padding: 0 10px;
    color: #5b6f7c;
    font-size: 11px;
    text-align: center;
}

.gpx-thumb.is-error .gpx-thumb-msg {
    color: #b42318;
}

.gpx-thumb-km {
    position: absolute;
    right: 6px;
    bottom: 5px;
    padding: 1px 6px;
    border-radius: 999px;
    background: rgb(255 255 255 / 0.9);
    color: #1f3340;
    font-size: 11px;
    font-weight: 600;
}
</style>
