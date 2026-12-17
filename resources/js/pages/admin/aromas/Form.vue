<script setup lang="ts">
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import { ArrowLeft, Plus, RotateCcw, Save, Trash2 } from 'lucide-vue-next';
import { computed, watch } from 'vue';

import admin from '@/routes/admin';

interface BottleRow {
    id: number | null;
    location: string;
    grams: number | null;
    notes: string;
    remove: boolean;
}

const props = defineProps<{
    aroma: any | null;
    genders: Record<string, string>;
    locations: Record<string, string>;
    branch: { id: number; name: string } | null;
    branches: { id: number; name: string }[];
    bottles: { id: number; location: string; grams: number; notes: string | null }[];
    canBottles: boolean;
}>();

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Panel', href: admin.dashboard() },
            { title: 'Fragancias', href: admin.fragranceStock.index() },
            { title: 'Fragancia', href: '#' },
        ],
    },
});

const editing = !!props.aroma;

const form = useForm({
    code: props.aroma?.code ?? '',
    name: props.aroma?.name ?? '',
    gender: props.aroma?.gender ?? 'F',
    is_active: props.aroma?.is_active ?? true,
    branch_id: props.branch?.id ?? null,
    bottles: props.bottles.map((b) => ({ id: b.id, location: b.location, grams: Number(b.grams), notes: b.notes ?? '', remove: false })) as BottleRow[],
});

/* ------- Frascos: lugar y gramos ------- */
const addBottle = (): void => {
    form.bottles.push({ id: null, location: 'nuevos', grams: null, notes: '', remove: false });
};

const removeBottle = (i: number): void => {
    const b = form.bottles[i];

    if (b.id) {
        b.remove = !b.remove; // los existentes se dan de baja al guardar (se puede deshacer)
    } else {
        form.bottles.splice(i, 1);
    }
};

const totalGrams = computed(() => form.bottles.filter((b) => !b.remove).reduce((s, b) => s + (Number(b.grams) || 0), 0));

// Fragancia nueva: arranca con un frasco listo para capturar.
if (!props.aroma && props.canBottles) {
    addBottle();
}

/** Cambiar de sucursal recarga los frascos de esa sucursal. */
const changeBranch = (): void => {
    const url = props.aroma ? admin.aromas.edit(props.aroma.id).url : admin.aromas.create().url;
    router.get(url, { branch_id: form.branch_id ?? undefined }, { preserveScroll: true });
};

// La clave indica el tipo: MF… unisex, M… caballero, F… dama.
watch(
    () => form.code,
    (code) => {
        const c = String(code).toUpperCase();

        if (c.startsWith('MF')) {
            form.gender = 'MF';
        } else if (c.startsWith('M')) {
            form.gender = 'M';
        } else if (c.startsWith('F')) {
            form.gender = 'F';
        }
    },
);

const submit = () => {
    const send = form.transform((data) => ({
        ...data,
        // Una fila nueva sin gramos escritos no crea frasco.
        bottles: props.canBottles ? data.bottles.filter((b) => b.id || (b.grams !== null && String(b.grams) !== '')).map((b) => ({ ...b, grams: Number(b.grams) || 0, notes: b.notes || null })) : undefined,
    }));

    if (editing) {
        send.put(admin.aromas.update(props.aroma.id).url);
    } else {
        send.post(admin.aromas.store().url);
    }
};
</script>

<template>
    <Head :title="editing ? 'Editar fragancia' : 'Nueva fragancia'" />

    <div class="admin-page">
        <div class="admin-page-header">
            <div>
                <p class="admin-page-eyebrow">Fragancias</p>
                <h1 class="admin-page-title">{{ editing ? `${aroma.code} · ${aroma.name}` : 'Nueva fragancia' }}</h1>
            </div>
            <div class="admin-page-header-actions">
                <Link :href="admin.fragranceStock.index().url" class="admin-btn admin-btn-secondary"><ArrowLeft :size="14" /> Regresar</Link>
            </div>
        </div>

        <div class="admin-form-card">
            <form class="admin-form" @submit.prevent="submit">
                <div class="admin-form-grid">
                    <div class="admin-form-group">
                        <label class="admin-form-label" for="code">Clave *</label>
                        <input id="code" v-model="form.code" type="text" class="admin-form-input" :class="{ 'has-error': form.errors.code }" placeholder="Ej. M1092" />
                        <p v-if="form.errors.code" class="admin-form-error">{{ form.errors.code }}</p>
                    </div>
                    <div class="admin-form-group">
                        <label class="admin-form-label" for="name">Nombre de la fragancia *</label>
                        <input id="name" v-model="form.name" type="text" class="admin-form-input" :class="{ 'has-error': form.errors.name }" placeholder="Ej. EROS" />
                        <p v-if="form.errors.name" class="admin-form-error">{{ form.errors.name }}</p>
                    </div>
                    <div class="admin-form-group">
                        <label class="admin-form-label" for="gender">Tipo</label>
                        <select id="gender" v-model="form.gender" class="admin-form-input">
                            <option v-for="(label, key) in genders" :key="key" :value="key">{{ label }}</option>
                        </select>
                    </div>
                </div>

                <div class="admin-form-status">
                    <div class="admin-form-status-content">
                        <div class="admin-form-status-icon"><span></span></div>
                        <div>
                            <p class="admin-form-status-title">Fragancia activa</p>
                            <p class="admin-form-status-description">Las fragancias inactivas no aparecen en el punto de venta.</p>
                        </div>
                    </div>
                    <label class="admin-switch">
                        <input v-model="form.is_active" type="checkbox" />
                        <span class="admin-switch-slider"></span>
                    </label>
                </div>

                <div v-if="canBottles" class="bottles-card">
                    <div class="bottles-head">
                        <div>
                            <p class="admin-form-status-title">Frascos y gramos</p>
                            <p class="admin-form-help" style="margin: 0">
                                Cada frasco con el lugar donde está y los gramos que pesa en la báscula.
                                <template v-if="!branches.length && branch">Sucursal: <strong>{{ branch.name }}</strong>.</template>
                            </p>
                        </div>
                        <label v-if="branches.length" class="bottle-field">
                            Sucursal
                            <select v-model="form.branch_id" class="admin-form-input" @change="changeBranch">
                                <option v-for="b in branches" :key="b.id" :value="b.id">{{ b.name }}</option>
                            </select>
                        </label>
                    </div>

                    <div v-for="(b, i) in form.bottles" :key="b.id ?? `n${i}`" class="bottle-row" :class="{ removed: b.remove }">
                        <span class="bottle-n">{{ b.id ? `Frasco ${i + 1}` : 'Nuevo' }}</span>
                        <label class="bottle-field">
                            Lugar
                            <select v-model="b.location" class="admin-form-input" :disabled="b.remove">
                                <option v-for="(label, key) in locations" :key="key" :value="key">{{ label }}</option>
                            </select>
                        </label>
                        <label class="bottle-field">
                            Gramos
                            <input v-model.number="b.grams" type="number" min="0" step="0.01" class="admin-form-input bottle-grams" :class="{ 'has-error': form.errors[`bottles.${i}.grams`] }" placeholder="Ej. 30" :disabled="b.remove" />
                        </label>
                        <label class="bottle-field" style="flex: 1">
                            Notas
                            <input v-model="b.notes" type="text" class="admin-form-input" placeholder="Opcional (ej. estante 2)" :disabled="b.remove" />
                        </label>
                        <button type="button" class="admin-btn admin-btn-secondary btn-sm" :title="b.remove ? 'Deshacer' : 'Quitar frasco'" @click="removeBottle(i)">
                            <RotateCcw v-if="b.remove" :size="13" />
                            <Trash2 v-else :size="13" />
                        </button>
                        <span v-if="b.remove" class="badge badge-red">Se dará de baja</span>
                        <p v-if="form.errors[`bottles.${i}.grams`]" class="admin-form-error" style="width: 100%">{{ form.errors[`bottles.${i}.grams`] }}</p>
                    </div>
                    <p v-if="!form.bottles.length" class="muted" style="margin: 0">Sin frascos en esta sucursal.</p>

                    <div class="bottles-foot">
                        <button type="button" class="admin-btn admin-btn-secondary btn-sm" @click="addBottle"><Plus :size="13" /> Agregar frasco</button>
                        <span>Total: <strong>{{ Math.round(totalGrams * 100) / 100 }} g</strong></span>
                    </div>
                </div>

                <div class="admin-form-actions">
                    <Link :href="admin.fragranceStock.index().url" class="admin-btn admin-btn-secondary">Cancelar</Link>
                    <button type="submit" class="admin-btn admin-btn-primary" :disabled="form.processing"><Save :size="14" /> Guardar</button>
                </div>
            </form>
        </div>
    </div>
</template>

<style scoped>
/* Misma línea visual que las casillas "Fragancia activa" del formulario. */
.bottles-card {
    display: flex;
    flex-direction: column;
    gap: 12px;
    margin-top: 18px;
    padding: 18px 20px;
    border: 1px solid var(--sc-page-border);
    border-radius: 10px;
    background: #fbfcfd;
}

.bottles-head {
    display: flex;
    flex-wrap: wrap;
    align-items: flex-end;
    justify-content: space-between;
    gap: 14px;
    padding-bottom: 14px;
    border-bottom: 1px solid var(--sc-page-border-soft, #eef0f3);
}

.bottles-head .admin-form-help {
    margin-top: 4px !important;
}

.bottle-row {
    display: flex;
    flex-wrap: wrap;
    align-items: flex-end;
    gap: 14px;
    padding: 14px 16px;
    border: 1px solid var(--sc-page-border);
    border-radius: 10px;
    background: #fff;
}

.bottle-row.removed {
    opacity: 0.55;
    background: #fff5f5;
}

.bottle-field {
    display: flex;
    flex-direction: column;
    gap: 6px;
    color: var(--sc-page-text);
    font-size: 12px;
    font-weight: 650;
}

.bottle-field select {
    width: 190px;
}

.bottle-n {
    min-width: 72px;
    padding-bottom: 12px;
    font-size: 12px;
    font-weight: 700;
    color: var(--sc-page-text);
}

.bottle-grams {
    width: 120px !important;
}

.bottle-row > button {
    height: 42px;
    padding: 0 14px;
}

.bottles-foot {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 12px;
    padding-top: 14px;
    border-top: 1px dashed var(--sc-page-border);
    font-size: 13px;
}

@media (max-width: 640px) {
    .bottle-field,
    .bottle-field select,
    .bottle-grams {
        width: 100% !important;
    }
}
</style>
