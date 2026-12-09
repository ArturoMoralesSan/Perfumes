<script setup lang="ts">
import { Head, Link, useForm } from '@inertiajs/vue3';
import { ArrowLeft, Save } from 'lucide-vue-next';
import { watch } from 'vue';

import admin from '@/routes/admin';

const props = defineProps<{
    aroma: any | null;
    genders: Record<string, string>;
}>();

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Panel', href: admin.dashboard() },
            { title: 'Fragancias', href: admin.aromas.index() },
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
});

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

const submit = () => (editing ? form.put(admin.aromas.update(props.aroma.id).url) : form.post(admin.aromas.store().url));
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
                <Link :href="admin.aromas.index().url" class="admin-btn admin-btn-secondary"><ArrowLeft :size="14" /> Regresar</Link>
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

                <div class="admin-form-actions">
                    <Link :href="admin.aromas.index().url" class="admin-btn admin-btn-secondary">Cancelar</Link>
                    <button type="submit" class="admin-btn admin-btn-primary" :disabled="form.processing"><Save :size="14" /> Guardar</button>
                </div>
            </form>
        </div>
    </div>
</template>
