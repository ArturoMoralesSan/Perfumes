<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { History } from 'lucide-vue-next';
import { reactive } from 'vue';

import PageHeader from '@/components/admin/PageHeader.vue';
import EmptyState from '@/components/pos/EmptyState.vue';
import Pager from '@/components/pos/Pager.vue';
import { applyFilters, dateTime, num } from '@/lib/pos';
import type { Paginated } from '@/lib/pos';
import admin from '@/routes/admin';

const props = defineProps<{
    movements: Paginated<any>;
    aromas: { id: number; code: string; name: string }[];
    types: Record<string, string>;
    branches: { id: number; name: string }[];
    canAllBranches: boolean;
    filters: { branch_id: number | null; aroma_id: number | null; type: string };
}>();

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Panel', href: admin.dashboard() },
            { title: 'Fragancias', href: admin.fragranceStock.index() },
            { title: 'Historial de gramos', href: admin.fragranceStock.movements() },
        ],
    },
});

const f = reactive({ ...props.filters });
const search = () => applyFilters(admin.fragranceStock.movements().url, f);

const g = (v: number): string => `${num(Math.round(v * 100) / 100)} g`;

const typeBadge: Record<string, string> = {
    venta: 'badge-purple',
    cancelacion: 'badge-blue',
    entrada: 'badge-green',
    ajuste: 'badge-amber',
    baja: 'badge-red',
    lugar: 'badge-blue',
};
</script>

<template>
    <Head title="Historial de gramos" />

    <div class="admin-page">
        <PageHeader eyebrow="Fragancias" title="Historial de gramos" subtitle="Cada venta, cancelación, frasco nuevo, ajuste y baja queda registrado por frasco, con usuario y fecha." />

        <form class="pos-filters" @submit.prevent="search">
            <label v-if="canAllBranches">
                Sucursal
                <select v-model="f.branch_id" class="admin-form-input">
                    <option :value="null">Todas</option>
                    <option v-for="b in branches" :key="b.id" :value="b.id">{{ b.name }}</option>
                </select>
            </label>
            <label>
                Fragancia
                <select v-model="f.aroma_id" class="admin-form-input">
                    <option :value="null">Todas</option>
                    <option v-for="a in aromas" :key="a.id" :value="a.id">{{ a.code }} · {{ a.name }}</option>
                </select>
            </label>
            <label>
                Movimiento
                <select v-model="f.type" class="admin-form-input">
                    <option value="">Todos</option>
                    <option v-for="(label, key) in types" :key="key" :value="key">{{ label }}</option>
                </select>
            </label>
            <button type="submit" class="admin-btn admin-btn-primary">Filtrar</button>
        </form>

        <div class="panel">
            <div class="tbl-wrap">
                <table class="tbl">
                    <thead>
                        <tr>
                            <th>Fecha</th>
                            <th>Fragancia</th>
                            <th>Frasco</th>
                            <th>Movimiento</th>
                            <th class="num">Gramos</th>
                            <th class="num">Antes</th>
                            <th class="num">Después</th>
                            <th>Venta</th>
                            <th>Usuario</th>
                            <th>Notas</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="m in movements.data" :key="m.id">
                            <td>{{ dateTime(m.date) }}</td>
                            <td><strong>{{ m.aroma?.code }}</strong> {{ m.aroma?.name }}</td>
                            <td class="muted">{{ m.bottle_id ? `#${m.bottle_id}` : 'Dado de baja' }}</td>
                            <td><span class="badge" :class="typeBadge[m.type]">{{ m.type_label }}</span></td>
                            <td class="num">
                                <strong :style="m.grams < 0 ? 'color: var(--sc-page-red)' : 'color: #0f8a72'">{{ m.grams > 0 ? '+' : '' }}{{ g(m.grams) }}</strong>
                            </td>
                            <td class="num">{{ g(m.grams_before) }}</td>
                            <td class="num"><strong>{{ g(m.grams_after) }}</strong></td>
                            <td>
                                <Link v-if="m.sale" :href="admin.sales.show(m.sale.id).url" class="link">{{ m.sale.folio }}</Link>
                                <span v-else class="muted">—</span>
                            </td>
                            <td>{{ m.user ?? '—' }}</td>
                            <td class="muted" style="max-width: 240px">{{ m.notes }}</td>
                        </tr>
                        <tr v-if="!movements.data.length"><td colspan="10" class="tbl-empty-cell"><EmptyState :icon="History" text="No hay movimientos" sub="Las ventas y ajustes de gramos aparecerán aquí." /></td></tr>
                    </tbody>
                </table>
            </div>
            <Pager :links="movements.links" :total="movements.total" :from="movements.from" :to="movements.to" />
        </div>
    </div>
</template>
