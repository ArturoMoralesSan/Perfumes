<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { History, Package, PackagePlus } from 'lucide-vue-next';
import { reactive } from 'vue';

import PageHeader from '@/components/admin/PageHeader.vue';
import EmptyState from '@/components/pos/EmptyState.vue';
import { applyFilters, money, num } from '@/lib/pos';
import admin from '@/routes/admin';

const props = defineProps<{
    rows: any[];
    branches: { id: number; name: string }[];
    allBranches: { id: number; name: string }[];
    canAllBranches: boolean;
    filters: { search: string; branch_id: number | null; low: boolean };
    summary: { units: number; value: number; low: number };
    canEntry: boolean;
}>();

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Panel', href: admin.dashboard() },
            { title: 'Existencias', href: admin.inventory.index() },
        ],
    },
});

const f = reactive({ ...props.filters, low: props.filters.low ? 1 : null });
const search = () => applyFilters(admin.inventory.index().url, f);

const actions = props.canEntry
    ? [
          { label: 'Historial', href: admin.inventory.movements().url, icon: History, variant: 'secondary' as const },
          { label: 'Entrada / ajuste', href: admin.inventory.entry().url, icon: PackagePlus },
      ]
    : [];
</script>

<template>
    <Head title="Existencias" />

    <div class="admin-page">
        <PageHeader eyebrow="Inventario" title="Existencias" subtitle="Existencia por sucursal en vitrina y cajón. En rojo, productos en o por debajo del mínimo. Los rellenos y los gramos no llevan inventario." :actions="actions" />

        <form class="pos-filters" @submit.prevent="search">
            <label v-if="canAllBranches">
                Sucursal
                <select v-model="f.branch_id" class="admin-form-input">
                    <option :value="null">Todas (comparativo)</option>
                    <option v-for="b in allBranches" :key="b.id" :value="b.id">{{ b.name }}</option>
                </select>
            </label>
            <label>Buscar<input v-model="f.search" type="search" class="admin-form-input" placeholder="Nombre, código o categoría" /></label>
            <label>
                Mostrar
                <select v-model="f.low" class="admin-form-input">
                    <option :value="null">Todos</option>
                    <option :value="1">Solo stock bajo</option>
                </select>
            </label>
            <button type="submit" class="admin-btn admin-btn-primary">Filtrar</button>
        </form>

        <div class="kpi-grid">
            <div class="kpi accent-blue"><div class="kpi-label">Piezas en existencia</div><div class="kpi-value">{{ num(summary.units) }}</div></div>
            <div class="kpi accent-green"><div class="kpi-label">Valor a precio de venta</div><div class="kpi-value">{{ money(summary.value) }}</div></div>
            <div class="kpi accent-red"><div class="kpi-label">Productos con stock bajo</div><div class="kpi-value">{{ summary.low }}</div></div>
        </div>

        <div class="panel">
            <div class="tbl-wrap">
                <table class="tbl">
                    <thead>
                        <tr>
                            <th>Código</th>
                            <th>Producto</th>
                            <th>Categoría</th>
                            <th class="num">Precio</th>
                            <th class="num">Mínimo</th>
                            <th class="num">Vitrina</th>
                            <th class="num">Cajón</th>
                            <th v-for="b in branches" :key="b.id" class="num">{{ branches.length > 1 ? b.name : 'Total' }}</th>
                            <th v-if="branches.length > 1" class="num">Total</th>
                            <th></th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="r in rows" :key="r.id" :class="{ 'row-low': r.low && r.is_active }">
                            <td class="muted">{{ r.code }}</td>
                            <td>
                                <strong>{{ r.name }}</strong>
                                <span v-if="!r.is_active" class="badge" style="margin-left: 6px">Inactivo</span>
                            </td>
                            <td>{{ r.category }}</td>
                            <td class="num">{{ money(r.price) }}</td>
                            <td class="num">{{ r.min_stock }}</td>
                            <td class="num">{{ num(r.showcase) }}</td>
                            <td class="num">{{ num(r.drawer) }}</td>
                            <td v-for="b in branches" :key="b.id" class="num">
                                <strong :style="r.stocks[b.id] <= r.min_stock ? 'color: var(--sc-page-red)' : ''">{{ num(r.stocks[b.id]) }}</strong>
                                <span class="muted"> {{ r.unit }}</span>
                            </td>
                            <td v-if="branches.length > 1" class="num"><strong>{{ num(r.total) }}</strong></td>
                            <td class="num">
                                <Link :href="admin.inventory.movements({ query: { product_id: r.id, branch_id: filters.branch_id ?? undefined } }).url" class="link">Kárdex</Link>
                            </td>
                        </tr>
                        <tr v-if="!rows.length"><td colspan="20" class="tbl-empty-cell"><EmptyState :icon="Package" text="No hay productos" sub="Las existencias de cada producto aparecerán aquí." /></td></tr>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</template>
