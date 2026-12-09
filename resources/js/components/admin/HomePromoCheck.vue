<script setup lang="ts">
/**
 * Check "Destacar en página principal" con su leyenda.
 */
import { Megaphone } from 'lucide-vue-next';

const checked = defineModel<boolean>({ required: true });
</script>

<template>
    <label class="home-promo" :class="{ 'is-on': checked }">
        <input v-model="checked" type="checkbox" />

        <span class="home-promo__text">
            <strong>
                <Megaphone :size="14" />
                Destacar en página principal
            </strong>
            <small>Esto se mostrará en la página de inicio como promocional.</small>
        </span>
    </label>
</template>

<style scoped>
.home-promo {
    display: flex;
    align-items: flex-start;
    gap: 10px;
    padding: 10px 12px;
    border: 1px solid #dce7ec;
    border-radius: 10px;
    background: #fff;
    cursor: pointer;
    transition:
        border-color 0.15s ease,
        background 0.15s ease;
}

.home-promo.is-on {
    border-color: #f2b8d6;
    background: #fdf4f9;
}

.home-promo input {
    margin-top: 3px;
    accent-color: #d94c9a;
}

.home-promo__text {
    display: flex;
    flex-direction: column;
    gap: 2px;
}

.home-promo__text strong {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    color: var(--sc-page-text);
    font-size: 12px;
    font-weight: 700;
}

.home-promo.is-on .home-promo__text strong {
    color: #b83a80;
}

.home-promo__text small {
    color: #8b9ba6;
    font-size: 11px;
}
</style>
