<script setup lang="ts">
import { Head, router, useForm } from '@inertiajs/vue3';
import { computed, reactive, ref } from 'vue';

import PageHeader from '@/components/admin/PageHeader.vue';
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
    entrada: { label: 'Entrada de mercancía', help: 'Captura las piezas que llegaron; se suman a la existencia actual.', col: 'Piezas que entran' },
    ajuste: { label: 'Ajuste por conteo físico', help: 'Captura lo que contaste físicamente; el sistema calcula la diferencia. Deja vacío lo que no contaste.', col: 'Conteo físico' },
    merma: { label: 'Merma / salida', help: 'Producto dañado, roto, muestra regalada, etc. Se resta de la existencia.', col: 'Piezas que salen' },
} as const;

const type = ref<keyof typeof types>((props.type in types ? props.type : 'entrada') as keyof typeof types);
const qty = reactive<Record<number, number | null>>({});
const filter = ref('');

const form = useForm({ notes: '' });

const visible = computed(() => {
    const t = filter.value.trim().toLowerCase();

    return t ? props.products.filter((p) => p.name.toLowerCase().includes(t) || (p.code ?? '').toLowerCase().includes(t)) : props.products;
});

const captured = computed(() =>
    props.products
        .filter((p) => qty[p.id] !== null && qty[p.id] !== undefined && String(qty[p.id]) !== '')
        .map((p) => ({ product_id: p.id, quantity: Number(qty[p.id]) }))
        .filter((i) => type.value === 'ajuste' || i.quantity > 0),
);

const after = (p: Product): number | null => {
    const v = qty[p.id];

    if (v === null || v === undefined || String(v) === '') {
        return null;
    }

    if (type.value === 'entrada') {
        return p.stock + Number(v);
    }

    if (type.value === 'merma') {
        return p.stock - Number(v);
    }

    return Number(v);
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
                    Notas / motivo {{ type === 'entrada' ? '(opcional: proveedor, factura…)' : '(obligatorio)' }}
                    <input v-model="form.notes" type="text" class="admin-form-input" style="width: 100%" />
                </label>
            </div>

            <div class="alert alert-info">{{ types[type].help }}</div>
            <div v-if="(form.errors as Record<string, string>).items || form.errors.notes" class="alert alert-error">{{ (form.errors as Record<string, string>).items || form.errors.notes }}</div>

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
                                <th>Categoría</th>
                                <th class="num">Existencia actual</th>
                                <th class="num">{{ types[type].col }}</th>
                                <th class="num">Quedará</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-for="p in visible" :key="p.id">
                                <td class="muted">{{ p.code }}</td>
                                <td><strong>{{ p.name }}</strong></td>
                                <td>{{ p.category }}</td>
                                <td class="num">{{ p.stock }} <span class="muted">{{ p.unit }}</span></td>
                                <td class="num"><input v-model.number="qty[p.id]" type="number" min="0" class="qty-input" /></td>
                                <td class="num">
                                    <strong v-if="after(p) !== null" :style="after(p)! < 0 ? 'color: var(--sc-page-red)' : ''">{{ after(p) }}</strong>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>

            <div class="admin-form-actions">
                <button type="button" class="admin-btn admin-btn-primary" :disabled="form.processing || !captured.length" @click="submit">
                    Registrar {{ types[type].label.toLowerCase() }} ({{ captured.length }})
                </button>
            </div>
        </template>
    </div>
</template>
