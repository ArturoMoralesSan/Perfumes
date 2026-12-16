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
    fromBranch: { id: number; name: string } | null;
    fromBranches: { id: number; name: string }[];
    toBranches: { id: number; name: string }[];
    canAllBranches: boolean;
    products: Product[];
}>();

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Panel', href: admin.dashboard() },
            { title: 'Traspasos', href: admin.transfers.index() },
            { title: 'Solicitar', href: admin.transfers.create() },
        ],
    },
});

const qty = reactive<Record<number, number | null>>({});
const filter = ref('');
const form = useForm({ to_branch_id: (props.toBranches[0]?.id ?? null) as number | null, notes: '' });

const visible = computed(() => {
    const t = filter.value.trim().toLowerCase();

    return t ? props.products.filter((p) => p.name.toLowerCase().includes(t) || (p.code ?? '').toLowerCase().includes(t)) : props.products;
});

const items = computed(() =>
    props.products.filter((p) => Number(qty[p.id]) > 0).map((p) => ({ product_id: p.id, quantity: Number(qty[p.id]) })),
);

const overStock = computed(() => props.products.some((p) => Number(qty[p.id]) > p.stock));

const submit = () => {
    form.transform((data) => ({ ...data, from_branch_id: props.fromBranch?.id, items: items.value })).post(admin.transfers.store().url);
};

const changeFrom = (e: Event) => router.get(admin.transfers.create().url, { from_branch_id: (e.target as HTMLSelectElement).value });
</script>

<template>
    <Head title="Solicitar traspaso" />

    <div class="admin-page">
        <PageHeader eyebrow="Inventario" title="Solicitar traspaso" subtitle="El inventario no se mueve hasta que el SuperAdmin apruebe la solicitud." />

        <div v-if="!fromBranch" class="alert alert-warn">Tu usuario no tiene sucursal asignada.</div>

        <template v-else>
            <div class="pos-filters">
                <label>
                    Sucursal origen
                    <select class="admin-form-input" :value="fromBranch.id" :disabled="!canAllBranches" @change="changeFrom">
                        <option v-for="b in fromBranches" :key="b.id" :value="b.id">{{ b.name }}</option>
                    </select>
                </label>
                <label>
                    Sucursal destino
                    <select v-model="form.to_branch_id" class="admin-form-input">
                        <option v-for="b in toBranches" :key="b.id" :value="b.id">{{ b.name }}</option>
                    </select>
                </label>
                <label style="flex: 1">
                    Notas
                    <input v-model="form.notes" type="text" class="admin-form-input" style="width: 100%" />
                </label>
            </div>

            <div v-if="!toBranches.length" class="alert alert-warn">No hay otra sucursal activa a la cual traspasar. Da de alta sucursales en Administración › Sucursales.</div>
            <div v-if="form.errors.to_branch_id || (form.errors as Record<string, string>).items" class="alert alert-error">{{ form.errors.to_branch_id || (form.errors as Record<string, string>).items }}</div>
            <div v-if="overStock" class="alert alert-warn">Algunas cantidades superan la existencia actual del origen; la aprobación fallará si no hay stock suficiente en ese momento.</div>

            <div class="panel">
                <div class="panel-header">
                    <input v-model="filter" type="search" class="admin-form-input" placeholder="Filtrar productos…" style="max-width: 280px; height: 34px" />
                    <span class="muted">{{ items.length }} productos</span>
                </div>
                <div class="tbl-wrap">
                    <table class="tbl">
                        <thead>
                            <tr><th>Código</th><th>Producto</th><th>Categoría</th><th class="num">Existencia en origen</th><th class="num">Cantidad a traspasar</th></tr>
                        </thead>
                        <tbody>
                            <tr v-for="p in visible" :key="p.id">
                                <td class="muted">{{ p.code }}</td>
                                <td><strong>{{ p.name }}</strong></td>
                                <td>{{ p.category }}</td>
                                <td class="num">{{ p.stock }} <span class="muted">{{ p.unit }}</span></td>
                                <td class="num">
                                    <input v-model.number="qty[p.id]" type="number" min="0" class="qty-input" :style="Number(qty[p.id]) > p.stock ? 'border-color: var(--sc-page-red)' : ''" />
                                </td>
                            </tr>
                            <tr v-if="!visible.length"><td colspan="5" class="tbl-empty-cell"><EmptyState :icon="SearchX" small text="No se encontraron productos" sub="Prueba con otro nombre o código." /></td></tr>
                        </tbody>
                    </table>
                </div>
            </div>

            <div class="admin-form-actions">
                <button type="button" class="admin-btn admin-btn-primary" :disabled="form.processing || !items.length || !form.to_branch_id" @click="submit">
                    Enviar solicitud ({{ items.length }} productos)
                </button>
            </div>
        </template>
    </div>
</template>
