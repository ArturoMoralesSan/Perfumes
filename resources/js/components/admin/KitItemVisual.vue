<script setup lang="ts">
/**
 * Selector de ícono o foto (ambos opcionales) para inclusiones y
 * elementos del kit de recuperación. Si hay foto, se usa la foto.
 */
import { ImagePlus, Trash2 } from 'lucide-vue-next';
import { computed, onBeforeUnmount, ref } from 'vue';

import type { KitVisual } from '@/lib/kitIcons';
import { KIT_ICONS, kitIcon } from '@/lib/kitIcons';

const visual = defineModel<KitVisual>({ required: true });

defineProps<{
    error?: string;
}>();

const fileInput = ref<HTMLInputElement | null>(null);
const newPreview = ref<string | null>(null);

const preview = computed(() => {
    if (newPreview.value) {
        return newPreview.value;
    }

    if (visual.value.image && !visual.value.remove_image) {
        return `/storage/${visual.value.image}`;
    }

    return null;
});

const iconComponent = computed(() => kitIcon(visual.value.icon));

const revoke = () => {
    if (newPreview.value) {
        URL.revokeObjectURL(newPreview.value);
        newPreview.value = null;
    }
};

const onFile = (event: Event) => {
    const file = (event.target as HTMLInputElement).files?.[0];

    if (!file) {
        return;
    }

    revoke();
    visual.value.image_file = file;
    visual.value.remove_image = false;
    newPreview.value = URL.createObjectURL(file);
};

const removePhoto = () => {
    revoke();
    visual.value.image_file = null;
    visual.value.remove_image = !!visual.value.image;

    if (fileInput.value) {
        fileInput.value.value = '';
    }
};

onBeforeUnmount(revoke);
</script>

<template>
    <div class="kit-visual">
        <div class="kit-visual__preview" :class="{ 'has-photo': preview }">
            <img v-if="preview" :src="preview" alt="Foto" />
            <component :is="iconComponent" v-else-if="iconComponent" :size="22" />
            <span v-else class="kit-visual__empty">Sin ícono</span>
        </div>

        <div class="kit-visual__controls">
            <select
                v-model="visual.icon"
                class="admin-form-input kit-visual__select"
                aria-label="Ícono"
            >
                <option value="">Sin ícono</option>
                <option v-for="icon in KIT_ICONS" :key="icon.name" :value="icon.name">
                    {{ icon.label }}
                </option>
            </select>

            <div class="kit-visual__photo-actions">
                <button
                    type="button"
                    class="admin-btn admin-btn-secondary"
                    @click="fileInput?.click()"
                >
                    <ImagePlus :size="14" />
                    {{ preview ? 'Cambiar foto' : 'Subir foto' }}
                </button>

                <button
                    v-if="preview"
                    type="button"
                    class="admin-btn admin-btn-secondary"
                    @click="removePhoto"
                >
                    <Trash2 :size="14" />
                    Quitar foto
                </button>
            </div>

            <input
                ref="fileInput"
                type="file"
                accept="image/jpeg,image/png,image/webp"
                hidden
                @change="onFile"
            />

            <p class="kit-visual__hint">
                Opcional. Si subes foto, se muestra la foto en lugar del ícono.
            </p>

            <p v-if="error" class="kit-visual__error">{{ error }}</p>
        </div>
    </div>
</template>

<style scoped>
.kit-visual {
    display: flex;
    align-items: flex-start;
    gap: 14px;
}

.kit-visual__preview {
    display: flex;
    flex: 0 0 64px;
    align-items: center;
    justify-content: center;
    width: 64px;
    height: 64px;
    overflow: hidden;
    border: 1px dashed #c9dbe5;
    border-radius: 14px;
    background: #f5f9fb;
    color: #1769a8;
}

.kit-visual__preview.has-photo {
    border-style: solid;
}

.kit-visual__preview img {
    width: 100%;
    height: 100%;
    object-fit: cover;
}

.kit-visual__empty {
    padding: 4px;
    color: #9aabb6;
    font-size: 10px;
    text-align: center;
}

.kit-visual__controls {
    display: flex;
    flex: 1;
    flex-direction: column;
    gap: 8px;
    min-width: 0;
}

.kit-visual__select {
    max-width: 260px;
}

.kit-visual__photo-actions {
    display: flex;
    flex-wrap: wrap;
    gap: 8px;
}

.kit-visual__hint {
    margin: 0;
    color: #8b9ba6;
    font-size: 11px;
}

.kit-visual__error {
    margin: 0;
    color: #d95c4f;
    font-size: 11px;
}
</style>
