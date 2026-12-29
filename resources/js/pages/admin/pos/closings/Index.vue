<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { Calculator } from 'lucide-vue-next';
import { reactive } from 'vue';

import PageHeader from '@/components/admin/PageHeader.vue';
import EmptyState from '@/components/pos/EmptyState.vue';
import Pager from '@/components/pos/Pager.vue';
import { applyFilters, dateOnly, fixRange, isoDate, money } from '@/lib/pos';
import type {Paginated} from '@/lib/pos';
import admin from '@/routes/admin';

const props = defineProps<{
    closings: Paginated<any>;
    filters: Record<string, any>;
    branches: { id: number; name: string }[];
    canAllBranches: boolean;
    canCreate: boolean;
}>();

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Panel', href: admin.dashboard() },
            { title: 'Cierres del día', href: admin.closings.index() },
        ],
    },
});

const f = reactive({ ...props.filters });
const search = () => applyFilters(admin.closings.index().url, f);
</script>

<template>
    <Head title="Cierres del día" />

    <div class="admin-page">
        <PageHeader
            eyebrow="Ventas"
            title="Cierres del día"
            subtitle="Resumen diario por sucursal: efectivo, tarjeta y transferencia."
            :actions="canCreate ? [{ label: 'Hacer cierre del día', href: admin.closings.create().url, icon: Calculator }] : []"
        />

        <form class="pos-filters" @submit.prevent="search">
            <label v-if="canAllBranches">
                Sucursal
                <select v-model="f.branch_id" class="admin-form-input">
                    <option :value="null">Todas</option>
                    <option v-for="b in branches" :key="b.id" :value="b.id">{{ b.name }}</option>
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
                            <th class="center">Ventas</th>
                            <th class="center">Piezas</th>
                            <th class="num">Efectivo</th>
                            <th class="num">Tarjeta</th>
                            <th class="num">Transferencia</th>
                            <th class="num">Ventas</th>
                            <th class="num">Gastos</th>
                            <th class="num">Total</th>
                            <th class="num">Diferencia caja</th>
                            <th>Cerró</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="c in closings.data" :key="c.id">
                            <td><Link :href="admin.closings.show(c.id).url" class="link">{{ dateOnly(c.closing_date) }}</Link></td>
                            <td v-if="canAllBranches">{{ c.branch?.name }}</td>
                            <td class="center">{{ c.sales_count }}</td>
                            <td class="center">{{ c.items_count }}</td>
                            <td class="num">{{ money(c.cash_total) }}</td>
                            <td class="num">{{ money(c.card_total) }}</td>
                            <td class="num">{{ money(c.transfer_total) }}</td>
                            <td class="num">{{ money(c.total_sales) }}</td>
                            <td class="num">{{ money(c.expenses_total) }}</td>
                            <td class="num"><strong>{{ money(Number(c.total_sales) - Number(c.expenses_total)) }}</strong></td>
                            <td class="num">
                                <span class="badge" :class="Number(c.difference) === 0 ? 'badge-green' : Number(c.difference) < 0 ? 'badge-red' : 'badge-amber'">
                                    {{ money(c.difference) }}
                                </span>
                            </td>
                            <td>{{ c.closed_by?.name }}</td>
                        </tr>
                        <tr v-if="!closings.data.length"><td colspan="12" class="tbl-empty-cell"><EmptyState :icon="Calculator" text="Aún no hay cierres" sub="Cada cierre del día que registres aparecerá aquí." /></td></tr>
                    </tbody>
                </table>
            </div>
            <Pager :links="closings.links" :total="closings.total" :from="closings.from" :to="closings.to" />
        </div>
    </div>
</template>
