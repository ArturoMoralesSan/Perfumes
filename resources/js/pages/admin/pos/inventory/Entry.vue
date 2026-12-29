<script setup lang="ts">
import { Head, router, useForm } from '@inertiajs/vue3';
import { SearchX } from 'lucide-vue-next';
import { computed, reactive, ref } from 'vue';

import PageHeader from '@/components/admin/PageHeader.vue';
import EmptyState from '@/components/pos/EmptyState.vue';
import admin from '@/routes/admin';

interface Product {
    id: number;
    code: string | null;
    name: string;
    category: string | null;
    unit: string;
    stock: number;
}

const props = defineProps<{
    branch: { id: number; name: string } | null;
    branches: { id: number; name: string }[];
    canAllBranches: boolean;
    type: string;
    products: Product[];
}>();

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Panel', href: admin.dashboard() },
            { title: 'Existencias', href: admin.inventory.index() },
            { title: 'Entradas y ajustes', href: admin.inventory.entry() },
        ],
    },
});

const types = {
    entrada: {
        label: 'Agregar o quitar piezas',
        help: 'En "Entran" captura las piezas que llegaron; en "Se quitan", las que se capturaron de más.',
        col: 'Entran',
    },
    ajuste: {
        label: 'Conteo físico',
        help: 'Captura las piezas que contaste; el sistema calcula la diferencia. Deja vacíos los productos que no contaste.',
        col: 'Conteo',
    },
    merma: { label: 'Merma / salida', help: 'Producto dañado, roto, muestra regalada, etc.', col: 'Piezas que salen' },
} as const;

type TypeKey = keyof typeof types;

const type = ref<TypeKey>((props.type in types ? props.type : 'entrada') as TypeKey);
const qty = reactive<Record<number, number | null>>({});
const removeQty = reactive<Record<number, number | null>>({});
const count = reactive<Record<number, number | null>>({});
const filter = ref('');

const form = useForm({ notes: '' });

const filled = (v: number | null | undefined): boolean => v !== null && v !== undefined && String(v) !== '';

const visible = computed(() => {
    const t = filter.value.trim().toLowerCase();

    return t ? props.products.filter((p) => p.name.toLowerCase().includes(t) || (p.code ?? '').toLowerCase().includes(t)) : props.products;
});

const captured = computed(() => {
    if (type.value === 'ajuste') {
        return props.products
            .filter((p) => filled(count[p.id]))
            .map((p) => ({ product_id: p.id, count: Number(count[p.id]) }));
    }

    if (type.value === 'entrada') {
        return props.products
            .filter((p) => Number(qty[p.id] || 0) > 0 || Number(removeQty[p.id] || 0) > 0)
            .map((p) => ({ product_id: p.id, quantity: Number(qty[p.id] || 0), remove: Number(removeQty[p.id] || 0) }));
    }

    return props.products
        .filter((p) => filled(qty[p.id]) && Number(qty[p.id]) > 0)
        .map((p) => ({ product_id: p.id, quantity: Number(qty[p.id]) }));
});

/** Cómo quedará la existencia. */
const after = (p: Product): number | null => {
    if (type.value === 'ajuste') {
        return filled(count[p.id]) ? Number(count[p.id]) : null;
    }

    if (type.value === 'entrada') {
        return filled(qty[p.id]) || filled(removeQty[p.id]) ? p.stock + Number(qty[p.id] || 0) - Number(removeQty[p.id] || 0) : null;
    }

    return filled(qty[p.id]) ? p.stock - Number(qty[p.id]) : null;
};

const submit = () => {
    form.transform((data) => ({
        ...data,
        branch_id: props.branch?.id,
        type: type.value,
        items: captured.value,
    })).post(admin.inventory.store().url);
};

const changeBranch = (e: Event) =>
    router.get(admin.inventory.entry().url, { branch_id: (e.target as HTMLSelectElement).value, type: type.value });

const notesRequired = computed(() => type.value === 'ajuste' || type.value === 'merma');
</script>

<template>
    <Head title="Entradas y ajustes" />

    <div class="admin-page">
        <PageHeader eyebrow="Inventario" title="Entradas y ajustes de inventario" :subtitle="branch ? `Sucursal: ${branch.name}` : ''" />

        <div v-if="!branch" class="alert alert-warn">Tu usuario no tiene sucursal asignada.</div>

        <template v-else>
            <div class="pos-filters">
                <label v-if="canAllBranches">
                    Sucursal
                    <select class="admin-form-input" :value="branch.id" @change="changeBranch">
                        <option v-for="b in branches" :key="b.id" :value="b.id">{{ b.name }}</option>
                    </select>
                </label>
                <label>
                    Tipo de movimiento
                    <select v-model="type" class="admin-form-input">
                        <option v-for="(t, key) in types" :key="key" :value="key">{{ t.label }}</option>
                    </select>
                </label>
                <label style="flex: 1">
                    Notas / motivo {{ notesRequired ? '(obligatorio)' : '(opcional: proveedor, factura…)' }}
                    <input v-model="form.notes" type="text" class="admin-form-input" style="width: 100%" />
                </label>
            </div>

            <div class="alert alert-info">{{ types[type].help }} Los rellenos y los gramos no llevan inventario, por eso no aparecen aquí.</div>
            <div v-if="(form.errors as Record<string, string>).items || form.errors.notes" class="alert alert-error">
                {{ (form.errors as Record<string, string>).items || form.errors.notes }}
            </div>

            <div class="panel">
                <div class="panel-header">
                    <input v-model="filter" type="search" class="admin-form-input" placeholder="Filtrar productos…" style="max-width: 280px; height: 34px" />
                    <span class="muted">{{ captured.length }} productos capturados</span>
                </div>
                <div class="tbl-wrap">
                    <table class="tbl">
                        <thead>
                            <tr>
                                <th>Código</th>
                                <th>Producto</th>
                                <th class="num">General</th>
                                <th class="num">{{ types[type].col }}</th>
                                <th v-if="type === 'entrada'" class="num">Se quitan</th>
                                <th class="num">Quedará</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-for="p in visible" :key="p.id">
                                <td class="muted">{{ p.code }}</td>
                                <td>
                                    <strong>{{ p.name }}</strong>
                                    <div class="muted">{{ p.category }}</div>
                                </td>
                                <td class="num"><strong>{{ p.stock }}</strong></td>
                                <td v-if="type === 'ajuste'" class="num"><input v-model.number="count[p.id]" type="number" min="0" class="qty-input" :placeholder="String(p.stock)" :aria-label="`Conteo: ${p.name}`" /></td>
                                <td v-else class="num"><input v-model.number="qty[p.id]" type="number" min="0" class="qty-input" :aria-label="`${types[type].col}: ${p.name}`" /></td>
                                <td v-if="type === 'entrada'" class="num"><input v-model.number="removeQty[p.id]" type="number" min="0" class="qty-input" :aria-label="`Se quitan: ${p.name}`" /></td>
                                <td class="num">
                                    <strong v-if="after(p) !== null" :style="after(p)! < 0 ? 'color: var(--sc-page-red)' : ''">{{ after(p) }}</strong>
                                </td>
                            </tr>
                            <tr v-if="!visible.length"><td colspan="6" class="tbl-empty-cell"><EmptyState :icon="SearchX" small text="No se encontraron productos" sub="Prueba con otro nombre o código." /></td></tr>
                        </tbody>
                    </table>
                </div>
            </div>

            <div class="admin-form-actions">
                <button type="button" class="admin-btn admin-btn-primary" :disabled="form.processing || !captured.length" @click="submit">
                    {{ type === 'entrada' ? 'Guardar cambios' : `Registrar ${types[type].label.toLowerCase()}` }} ({{ captured.length }})
                </button>
            </div>
        </template>
    </div>
</template>
