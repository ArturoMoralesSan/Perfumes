<script setup lang="ts">
/**
 * Pestaña "Kit de recuperación": lo que recibe el corredor al terminar
 * (agua, plátano, manzana…). Uno por carrera, para todas sus distancias.
 */
import { ArrowDown, ArrowUp, Plus, Trash2 } from 'lucide-vue-next';

import HomePromoCheck from '@/components/admin/HomePromoCheck.vue';
import KitItemVisual from '@/components/admin/KitItemVisual.vue';
import type { RecoveryItemForm } from '@/lib/kitIcons';
import { createRecoveryItem } from '@/lib/kitIcons';

const props = defineProps<{
    form: { recovery_items: RecoveryItemForm[] };
    getError: (key: string) => string | undefined;
    getFieldClass: (key: string) => string;
}>();

const items = () => props.form.recovery_items;

const add = () => {
    items().push(createRecoveryItem());
};

const remove = (index: number) => {
    items().splice(index, 1);
};

const move = (index: number, offset: -1 | 1) => {
    const list = items();
    const target = index + offset;

    if (target < 0 || target >= list.length) {
        return;
    }

    [list[index], list[target]] = [list[target], list[index]];
};

const error = (index: number, field: string) =>
    props.getError(`recovery_items.${index}.${field}`);
</script>

<template>
    <section class="recovery-step">
        <div class="recovery-step__header">
            <div>
                <p class="recovery-step__eyebrow">Al terminar</p>
                <h2>Kit de recuperación</h2>
                <p>
                    Lo que recibe cada corredor al cruzar la meta. Es el
                    mismo para todas las distancias de esta carrera.
                </p>
            </div>

            <button
                type="button"
                class="admin-btn admin-btn-secondary"
                @click="add"
            >
                <Plus :size="14" />
                Agregar elemento
            </button>
        </div>

        <p v-if="!props.form.recovery_items.length" class="recovery-step__empty">
            Aún no hay elementos. Agrega, por ejemplo: Agua, Plátano,
            Manzana, Barrita.
        </p>

        <div
            v-for="(item, index) in props.form.recovery_items"
            :key="item.id ?? `new-${index}`"
            class="recovery-step__item"
        >
            <div class="recovery-step__item-head">
                <strong>{{ item.name || `Elemento ${index + 1}` }}</strong>

                <div class="recovery-step__item-actions">
                    <button
                        type="button"
                        class="recovery-step__icon-btn"
                        :disabled="index === 0"
                        aria-label="Subir"
                        @click="move(index, -1)"
                    >
                        <ArrowUp :size="14" />
                    </button>

                    <button
                        type="button"
                        class="recovery-step__icon-btn"
                        :disabled="index === props.form.recovery_items.length - 1"
                        aria-label="Bajar"
                        @click="move(index, 1)"
                    >
                        <ArrowDown :size="14" />
                    </button>

                    <button
                        type="button"
                        class="recovery-step__icon-btn is-danger"
                        aria-label="Eliminar"
                        @click="remove(index)"
                    >
                        <Trash2 :size="14" />
                    </button>
                </div>
            </div>

            <div class="recovery-step__grid">
                <div class="recovery-step__field">
                    <label class="recovery-step__label" :for="`recovery_name_${index}`">
                        Nombre <span>*</span>
                    </label>

                    <input
                        :id="`recovery_name_${index}`"
                        v-model="item.name"
                        type="text"
                        maxlength="120"
                        :class="props.getFieldClass(`recovery_items.${index}.name`)"
                        placeholder="Ej. Agua"
                    />

                    <p v-if="error(index, 'name')" class="recovery-step__error">
                        {{ error(index, 'name') }}
                    </p>
                </div>

                <div class="recovery-step__field">
                    <label class="recovery-step__label" :for="`recovery_desc_${index}`">
                        Descripción
                    </label>

                    <input
                        :id="`recovery_desc_${index}`"
                        v-model="item.description"
                        type="text"
                        maxlength="255"
                        :class="props.getFieldClass(`recovery_items.${index}.description`)"
                        placeholder="Opcional"
                    />
                </div>

                <div class="recovery-step__field recovery-step__field--full">
                    <span class="recovery-step__label">Ícono o foto</span>

                    <KitItemVisual
                        :model-value="item"
                        :error="error(index, 'image_file') ?? error(index, 'icon')"
                    />
                </div>

                <div class="recovery-step__field recovery-step__field--full">
                    <HomePromoCheck v-model="item.show_on_home" />
                </div>
            </div>
        </div>
    </section>
</template>

<style scoped>
.recovery-step {
    width: 100%;
}

.recovery-step__header {
    display: flex;
    align-items: flex-start;
    justify-content: space-between;
    gap: 16px;
    margin-bottom: 22px;
}

.recovery-step__eyebrow {
    margin: 0 0 4px;
    color: #d94c9a;
    font-size: 11px;
    font-weight: 700;
    letter-spacing: 0.06em;
    text-transform: uppercase;
}

.recovery-step__header h2 {
    margin: 0;
    color: var(--sc-page-text);
    font-size: 16px;
    font-weight: 700;
}

.recovery-step__header p:not(.recovery-step__eyebrow) {
    margin: 6px 0 0;
    color: var(--sc-page-text-secondary);
    font-size: 12px;
    line-height: 1.5;
}

.recovery-step__empty {
    margin: 0;
    padding: 22px;
    border: 1px dashed #dce7ec;
    border-radius: 12px;
    color: #8b9ba6;
    font-size: 12px;
    text-align: center;
}

.recovery-step__item {
    margin-bottom: 14px;
    padding: 16px;
    border: 1px solid #e2ebf0;
    border-radius: 12px;
    background: #fbfdfe;
}

.recovery-step__item-head {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 10px;
    margin-bottom: 14px;
}

.recovery-step__item-head strong {
    color: var(--sc-page-text);
    font-size: 13px;
}

.recovery-step__item-actions {
    display: flex;
    gap: 4px;
}

.recovery-step__icon-btn {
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

.recovery-step__icon-btn:disabled {
    opacity: 0.4;
    cursor: default;
}

.recovery-step__icon-btn.is-danger {
    color: #c55b66;
}

.recovery-step__grid {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 16px 20px;
}

.recovery-step__field {
    min-width: 0;
}

.recovery-step__field--full {
    grid-column: 1 / -1;
}

.recovery-step__label {
    display: block;
    margin-bottom: 8px;
    color: var(--sc-page-text);
    font-size: 13px;
    font-weight: 650;
}

.recovery-step__label span {
    color: #d94c9a;
}

.recovery-step__error {
    margin: 6px 0 0;
    color: #d95c4f;
    font-size: 11px;
}

@media (max-width: 900px) {
    .recovery-step__header {
        flex-direction: column;
    }

    .recovery-step__grid {
        grid-template-columns: 1fr;
    }

    .recovery-step__field--full {
        grid-column: auto;
    }
}
</style>
