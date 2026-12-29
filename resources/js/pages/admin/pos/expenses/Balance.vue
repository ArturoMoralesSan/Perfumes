<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import { FileText, Plus, Printer, Scale, Wallet } from 'lucide-vue-next';
import { computed, reactive } from 'vue';

import PageHeader from '@/components/admin/PageHeader.vue';
import EmptyState from '@/components/pos/EmptyState.vue';
import { applyFilters, dateOnly, fixRange, isoDate, money } from '@/lib/pos';
import admin from '@/routes/admin';

type Amounts = { sales_count: number; cash: number; card: number; transfer: number; sales: number; expenses: number; total: number; cash_left: number };

const props = defineProps<{
    days: (Amounts & { date: string })[];
    totals: Amounts;
    byType: { id: number; name: string; count: number; total: number }[];
    filters: { branch_id: number | null; from: string; to: string };
    branches: { id: number; name: string }[];
    canAllBranches: boolean;
    canReports: boolean;
    canCreate: boolean;
}>();

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Panel', href: admin.dashboard() },
            { title: 'Balance', href: admin.balance.index() },
        ],
    },
});

const f = reactive({ branch_id: props.filters.branch_id, from: props.filters.from, to: props.filters.to });
const search = () => {
    f.from ||= props.filters.from;
    f.to ||= props.filters.to;
    fixRange(f);
    applyFilters(admin.balance.index().url, f);
};
const today = () => {
    f.from = f.to = isoDate();
    search();
};

const query = (from: string, to: string) => ({
    query: { from, to, ...(props.filters.branch_id ? { branch_id: props.filters.branch_id } : {}) },
});
const ticketUrl = (from: string, to = from) => admin.balance.ticket(query(from, to)).url;
const pdfUrl = computed(() => admin.balance.pdf(query(props.filters.from, props.filters.to)).url);
const singleDay = computed(() => props.filters.from === props.filters.to);
const period = computed(() => (singleDay.value ? dateOnly(props.filters.from) : `${dateOnly(props.filters.from)} al ${dateOnly(props.filters.to)}`));
const red = (n: number) => (n < 0 ? 'color: var(--sc-page-red)' : '');
</script>

<template>
    <Head title="Balance" />

    <div class="admin-page">
        <PageHeader
            eyebrow="Gastos"
            title="Balance"
            :subtitle="`Ventas menos gastos · ${period}`"
            :actions="canCreate ? [{ label: 'Registrar gasto', href: admin.expenses.create().url, icon: Plus }] : []"
        />

        <form class="pos-filters" @submit.prevent="search">
            <template v-if="canReports">
                <label v-if="canAllBranches && branches.length > 1">
                    Sucursal
                    <select v-model="f.branch_id" class="admin-form-input">
                        <option :value="null">Todas</option>
                        <option v-for="b in branches" :key="b.id" :value="b.id">{{ b.name }}</option>
                    </select>
                </label>
                <label>Desde<input v-model="f.from" type="date" :max="isoDate()" class="admin-form-input" /></label>
                <label>Hasta<input v-model="f.to" type="date" :min="f.from" class="admin-form-input" /></label>
                <button type="submit" class="admin-btn admin-btn-primary">Filtrar</button>
                <button type="button" class="admin-btn admin-btn-secondary" @click="today">Hoy</button>
            </template>
            <a :href="ticketUrl(filters.from, filters.to)" target="_blank" class="admin-btn admin-btn-secondary"><Printer :size="14" /> {{ singleDay ? 'Ticket del día' : 'Ticket por día' }}</a>
            <a :href="pdfUrl" target="_blank" class="admin-btn admin-btn-secondary"><FileText :size="14" /> PDF</a>
        </form>

        <div class="kpi-grid">
            <div class="kpi accent-blue"><div class="kpi-label">Ventas</div><div class="kpi-value">{{ money(totals.sales) }}</div><div class="kpi-sub">{{ totals.sales_count }} ventas</div></div>
            <div class="kpi accent-red"><div class="kpi-label">Gastos</div><div class="kpi-value">{{ money(totals.expenses) }}</div></div>
            <div class="kpi accent-green"><div class="kpi-label">Total</div><div class="kpi-value" :style="red(totals.total)">{{ money(totals.total) }}</div><div class="kpi-sub">Ventas menos gastos</div></div>
            <div class="kpi accent-purple"><div class="kpi-label">Efectivo menos gastos</div><div class="kpi-value" :style="red(totals.cash_left)">{{ money(totals.cash_left) }}</div></div>
        </div>

        <div class="panel">
            <div class="panel-header"><h2 class="panel-title">Por día</h2></div>
            <div class="tbl-wrap">
                <table class="tbl">
                    <thead>
                        <tr>
                            <th>Fecha</th>
                            <th class="num">Efectivo</th>
                            <th class="num">Tarjeta</th>
                            <th class="num">Transferencia</th>
                            <th class="num">Ventas</th>
                            <th class="num">Gastos</th>
                            <th class="num">Total</th>
                            <th></th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="d in days" :key="d.date">
                            <td>{{ dateOnly(d.date) }}</td>
                            <td class="num">{{ money(d.cash) }}</td>
                            <td class="num">{{ money(d.card) }}</td>
                            <td class="num">{{ money(d.transfer) }}</td>
                            <td class="num">{{ money(d.sales) }}</td>
                            <td class="num">{{ money(d.expenses) }}</td>
                            <td class="num"><strong :style="red(d.total)">{{ money(d.total) }}</strong></td>
                            <td class="num"><a :href="ticketUrl(d.date)" target="_blank" class="admin-btn admin-btn-secondary btn-sm"><Printer :size="13" /> Ticket</a></td>
                        </tr>
                        <tr v-if="!days.length"><td colspan="8" class="tbl-empty-cell"><EmptyState :icon="Scale" text="Sin ventas ni gastos" sub="Prueba con otras fechas." /></td></tr>
                    </tbody>
                </table>
            </div>
        </div>

        <div class="panel">
            <div class="panel-header"><h2 class="panel-title">Gastos por tipo</h2></div>
            <table class="tbl">
                <thead><tr><th>Tipo de gasto</th><th class="center">Gastos</th><th class="num">Total</th></tr></thead>
                <tbody>
                    <tr v-for="t in byType" :key="t.id"><td>{{ t.name }}</td><td class="center">{{ t.count }}</td><td class="num">{{ money(t.total) }}</td></tr>
                    <tr v-if="!byType.length"><td colspan="3" class="tbl-empty-cell"><EmptyState :icon="Wallet" small text="Sin gastos" sub="No se registraron gastos en estas fechas." /></td></tr>
                </tbody>
            </table>
        </div>
    </div>
</template>
