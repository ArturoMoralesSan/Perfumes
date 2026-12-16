<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { History } from 'lucide-vue-next';
import { reactive } from 'vue';

import PageHeader from '@/components/admin/PageHeader.vue';
import EmptyState from '@/components/pos/EmptyState.vue';
import Pager from '@/components/pos/Pager.vue';
import { applyFilters, dateTime, fixRange, isoDate } from '@/lib/pos';
import type {Paginated} from '@/lib/pos';
import admin from '@/routes/admin';

const props = defineProps<{
    movements: Paginated<any>;
    filters: Record<string, any>;
    types: Record<string, string>;
    branches: { id: number; name: string }[];
    canAllBranches: boolean;
    products: { id: number; code: string | null; name: string }[];
    users: { id: number; name: string }[];
}>();

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Panel', href: admin.dashboard() },
            { title: 'Existencias', href: admin.inventory.index() },
            { title: 'Historial de movimientos', href: admin.inventory.movements() },
        ],
    },
});

const f = reactive({ ...props.filters });
const search = () => applyFilters(admin.inventory.movements().url, f);

const typeBadge = (type: string): string =>
    ({
        entrada: 'badge-green',
        traspaso_entrada: 'badge-green',
        cancelacion: 'badge-blue',
        venta: 'badge-purple',
        traspaso_salida: 'badge-amber',
        merma: 'badge-red',
        ajuste: 'badge-amber',
        a_vitrina: 'badge-blue',
        a_cajon: 'badge-blue',
    })[type] ?? '';

/** Cambio en vitrina: "+3 vitrina" / "−2 vitrina". */
const showcaseLabel = (m: any): string | null =>
    m.showcase_change ? `${m.showcase_change > 0 ? '+' : '−'}${Math.abs(m.showcase_change)} vitrina` : null;

const refUrl = (m: any): string | null => {
    if (m.reference_kind === 'Sale') {
        return admin.sales.show(m.reference_id).url;
    }

    if (m.reference_kind === 'StockTransfer') {
        return admin.transfers.show(m.reference_id).url;
    }

    return null;
};
</script>

<template>
    <Head title="Historial de movimientos" />

    <div class="admin-page">
        <PageHeader eyebrow="Inventario" title="Historial de movimientos" subtitle="Cada entrada, venta, cancelación, ajuste y traspaso queda registrado con usuario y fecha." />

        <form class="pos-filters" @submit.prevent="search">
            <label v-if="canAllBranches">
                Sucursal
                <select v-model="f.branch_id" class="admin-form-input">
                    <option :value="null">Todas</option>
                    <option v-for="b in branches" :key="b.id" :value="b.id">{{ b.name }}</option>
                </select>
            </label>
            <label>
                Producto
                <select v-model="f.product_id" class="admin-form-input">
                    <option :value="null">Todos</option>
                    <option v-for="p in products" :key="p.id" :value="p.id">{{ p.name }}</option>
                </select>
            </label>
            <label>
                Tipo
                <select v-model="f.type" class="admin-form-input">
                    <option value="">Todos</option>
                    <option v-for="(label, key) in types" :key="key" :value="key">{{ label }}</option>
                </select>
            </label>
            <label>
                Usuario
                <select v-model="f.user_id" class="admin-form-input">
                    <option :value="null">Todos</option>
                    <option v-for="u in users" :key="u.id" :value="u.id">{{ u.name }}</option>
                </select>
            </label>
            <label>Desde<input v-model="f.from" type="date" :max="isoDate()" class="admin-form-input" @blur="fixRange(f)" /></label>
            <label>Hasta<input v-model="f.to" type="date" :min="f.from ?? undefined" class="admin-form-input" @blur="fixRange(f)" /></label>
            <button type="submit" class="admin-btn admin-btn-primary">Filtrar</button>
        </form>

        <div class="panel">
            <div class="tbl-wrap">
                <table class="tbl">
                    <thead>
                        <tr>
                            <th>Fecha</th>
                            <th v-if="canAllBranches">Sucursal</th>
                            <th>Producto</th>
                            <th>Movimiento</th>
                            <th class="num">Cantidad</th>
                            <th class="num">Antes</th>
                            <th class="num">Después</th>
                            <th>Referencia</th>
                            <th>Usuario</th>
                            <th>Notas</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="m in movements.data" :key="m.id">
                            <td>{{ dateTime(m.created_at) }}</td>
                            <td v-if="canAllBranches">{{ m.branch?.name }}</td>
                            <td>{{ m.product?.name }} <span class="muted">{{ m.product?.code }}</span></td>
                            <td><span class="badge" :class="typeBadge(m.type)">{{ m.type_label }}</span></td>
                            <td class="num">
                                <strong v-if="m.quantity" :style="m.quantity < 0 ? 'color: var(--sc-page-red)' : 'color: #0f8a72'">{{ m.quantity > 0 ? '+' : '' }}{{ m.quantity }}</strong>
                                <span v-else class="muted">0</span>
                                <div v-if="showcaseLabel(m)" class="muted">{{ showcaseLabel(m) }}</div>
                            </td>
                            <td class="num">{{ m.stock_before }}</td>
                            <td class="num"><strong>{{ m.stock_after }}</strong></td>
                            <td>
                                <Link v-if="refUrl(m)" :href="refUrl(m)!" class="link">{{ m.reference_label }}</Link>
                                <span v-else class="muted">—</span>
                            </td>
                            <td>{{ m.user?.name ?? '—' }}</td>
                            <td class="muted" style="max-width: 240px">{{ m.notes }}</td>
                        </tr>
                        <tr v-if="!movements.data.length"><td colspan="10" class="tbl-empty-cell"><EmptyState :icon="History" text="No hay movimientos" sub="Entradas, ventas y ajustes de inventario aparecerán aquí." /></td></tr>
                    </tbody>
                </table>
            </div>
            <Pager :links="movements.links" :total="movements.total" :from="movements.from" :to="movements.to" />
        </div>
    </div>
</template>
