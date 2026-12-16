<script setup lang="ts">
import type { Component } from 'vue';

/** Estado vacío con ícono: "aún no hay ventas", "sin resultados", etc. */
defineProps<{ icon: Component; text: string; sub?: string; small?: boolean; tone?: 'ok' | 'muted' }>();
</script>

<template>
    <div class="empty-state" :class="[{ small }, tone ? 'tone-' + tone : '']">
        <span class="empty-state-icon"><component :is="icon" :size="small ? 20 : 24" :stroke-width="1.6" /></span>
        <p class="empty-state-text">{{ text }}</p>
        <p v-if="sub" class="empty-state-sub">{{ sub }}</p>
    </div>
</template>
