<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { Ban, FileText, Plus, Receipt } from 'lucide-vue-next';
import { reactive } from 'vue';

import PageHeader from '@/components/admin/PageHeader.vue';
import EmptyState from '@/components/pos/EmptyState.vue';
import Pager from '@/components/pos/Pager.vue';
import { askCancellation } from '@/lib/cancellation';
import { applyFilters, dateTime, fixRange, isoDate, money, saleStatusBadge } from '@/lib/pos';
import type {Paginated} from '@/lib/pos';
import admin from '@/routes/admin';

interface Sale {
    id: number;
    folio: string;
    total: string;
    status: string;
    sold_at: string;
    customer_name: string | null;
    items_count: number | null;
    has_pending_request: boolean;
    branch: { name: string } | null;
    seller: { name: string } | null;
    payments: { amount: string; payment_method: { name: string } }[];
}

const props = defineProps<{
    sales: Paginated<Sale>;
    totals: { count: number; total: number; cancelled: number };
    filters: Record<string, any>;
    branches: { id: number; name: string }[];
    canAllBranches: boolean;
    can: { requestCancel: boolean; approve: boolean };
    sellers: { id: number; name: string }[];
    paymentMethods: { id: number; name: string }[];
    statuses: Record<string, string>;
}>();

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Panel', href: admin.dashboard() },
            { title: 'Ventas', href: admin.sales.index() },
        ],
    },
});

const f = reactive({ ...props.filters });
const search = () => applyFilters(admin.sales.index().url, f);

const cancel = (s: any) =>
    askCancellation(admin.sales.cancellation(s.id).url, `la venta ${s.folio}`, props.can.approve, 'La venta queda cancelada y las piezas regresan al inventario.');
</script>

<template>
    <Head title="Ventas" />

    <div class="admin-page">
        <PageHeader
            eyebrow="Ventas"
            title="Ventas realizadas"
            subtitle="Consulta las ventas por fecha, vendedor y forma de pago."
            :actions="[{ label: 'Nueva venta', href: admin.pos.index().url, icon: Plus }]"
        />

        <form class="pos-filters" @submit.prevent="search">
            <label>Desde<input v-model="f.from" type="date" :max="isoDate()" class="admin-form-input" @blur="fixRange(f)" /></label>
            <label>Hasta<input v-model="f.to" type="date" :min="f.from ?? undefined" class="admin-form-input" @blur="fixRange(f)" /></label>
            <label v-if="canAllBranches">
                Sucursal
                <select v-model="f.branch_id" class="admin-form-input">
                    <option :value="null">Todas</option>
                    <option v-for="b in branches" :key="b.id" :value="b.id">{{ b.name }}</option>
                </select>
            </label>
            <label>
                Vendedor
                <select v-model="f.seller_id" class="admin-form-input">
                    <option :value="null">Todos</option>
                    <option v-for="s in sellers" :key="s.id" :value="s.id">{{ s.name }}</option>
                </select>
            </label>
            <label>
                Forma de pago
                <select v-model="f.payment_method_id" class="admin-form-input">
                    <option :value="null">Todas</option>
                    <option v-for="m in paymentMethods" :key="m.id" :value="m.id">{{ m.name }}</option>
                </select>
            </label>
            <label>
                Estado
                <select v-model="f.status" class="admin-form-input">
                    <option value="">Todos</option>
                    <option value="completed">Completada</option>
                    <option value="cancelled">Cancelada</option>
                </select>
            </label>
            <label>Folio / cliente<input v-model="f.search" type="search" class="admin-form-input" /></label>
            <button type="submit" class="admin-btn admin-btn-primary">Filtrar</button>
        </form>

        <div class="kpi-grid">
            <div class="kpi accent-blue">
                <div class="kpi-label">Ventas</div>
                <div class="kpi-value">{{ totals.count }}</div>
            </div>
            <div class="kpi accent-green">
                <div class="kpi-label">Importe vendido</div>
                <div class="kpi-value">{{ money(totals.total) }}</div>
            </div>
            <div class="kpi accent-red">
                <div class="kpi-label">Canceladas</div>
                <div class="kpi-value">{{ totals.cancelled }}</div>
            </div>
        </div>

        <div class="panel">
            <div class="tbl-wrap">
                <table class="tbl">
                    <thead>
                        <tr>
                            <th>Folio</th>
                            <th>Fecha</th>
                            <th v-if="canAllBranches">Sucursal</th>
                            <th>Vendedor</th>
                            <th class="center">Piezas</th>
                            <th>Pago</th>
                            <th class="num">Total</th>
                            <th>Estado</th>
                            <th></th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="s in sales.data" :key="s.id">
                            <td>
                                <Link :href="admin.sales.show(s.id).url" class="link">{{ s.folio }}</Link>
                                <div v-if="s.customer_name" class="muted">{{ s.customer_name }}</div>
                            </td>
                            <td>{{ dateTime(s.sold_at) }}</td>
                            <td v-if="canAllBranches">{{ s.branch?.name }}</td>
                            <td>{{ s.seller?.name ?? '—' }}</td>
                            <td class="center">{{ s.items_count ?? 0 }}</td>
                            <td>
                                <span v-for="(p, i) in s.payments" :key="i" class="badge" style="margin-right: 4px">
                                    {{ p.payment_method?.name }} {{ s.payments.length > 1 ? money(p.amount) : '' }}
                                </span>
                                <span v-if="!s.payments.length" class="badge badge-green">Sin cobro</span>
                            </td>
                            <td class="num"><strong>{{ money(s.total) }}</strong></td>
                            <td>
                                <span class="badge" :class="saleStatusBadge(s.status)">{{ statuses[s.status] ?? s.status }}</span>
                                <span v-if="s.has_pending_request" class="badge badge-amber" style="margin-left: 4px">Cancelación solicitada</span>
                            </td>
                            <td>
                                <a :href="admin.sales.pdf(s.id).url" target="_blank" class="admin-btn admin-btn-secondary btn-sm" title="PDF de la venta"><FileText :size="13" /> PDF</a>
                                <button
                                    v-if="can.requestCancel && s.status !== 'cancelled' && !s.has_pending_request"
                                    type="button"
                                    class="admin-btn admin-btn-secondary btn-sm"
                                    style="margin-left: 6px"
                                    @click="cancel(s)"
                                >
                                    <Ban :size="13" /> {{ can.approve ? 'Cancelar' : 'Solicitar cancelación' }}
                                </button>
                            </td>
                        </tr>
                        <tr v-if="!sales.data.length">
                            <td colspan="9" class="tbl-empty-cell"><EmptyState :icon="Receipt" text="No hay ventas con estos filtros" sub="Prueba con otras fechas u otros filtros." /></td>
                        </tr>
                    </tbody>
                </table>
            </div>
            <Pager :links="sales.links" :total="sales.total" :from="sales.from" :to="sales.to" />
        </div>
    </div>
</template>
