<script setup lang="ts">
import { onBeforeUnmount, onMounted, ref, watch } from 'vue';

/** Número que se anima desde su valor anterior al nuevo (respeta "reducir movimiento"). */
const props = withDefaults(defineProps<{ value: number; format?: (v: number) => string; duration?: number }>(), {
    format: (v: number) => String(Math.round(v)),
    duration: 700,
});

const shown = ref(0);
let frame = 0;

const reduced = () => typeof window !== 'undefined' && window.matchMedia?.('(prefers-reduced-motion: reduce)').matches;

const animate = (from: number, to: number) => {
    cancelAnimationFrame(frame);

    if (reduced() || from === to) {
        shown.value = to;

        return;
    }

    const start = performance.now();
    const step = (now: number) => {
        const t = Math.min(1, (now - start) / props.duration);
        const eased = 1 - Math.pow(1 - t, 3);
        shown.value = from + (to - from) * eased;

        if (t < 1) {
            frame = requestAnimationFrame(step);
        }
    };
    frame = requestAnimationFrame(step);
};

onMounted(() => animate(0, Number(props.value) || 0));
watch(
    () => Number(props.value) || 0,
    (to) => animate(shown.value, to),
);
onBeforeUnmount(() => cancelAnimationFrame(frame));
</script>

<template>
    <span class="tabular-nums">{{ format(shown) }}</span>
</template>
