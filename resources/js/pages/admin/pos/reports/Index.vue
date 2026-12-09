<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import { Download } from 'lucide-vue-next';
import { computed, reactive } from 'vue';

import PageHeader from '@/components/admin/PageHeader.vue';
import { applyFilters, dateOnly, money, num } from '@/lib/pos';
import admin from '@/routes/admin';

const props = defineProps<{
    filters: Record<string, any>;
    totals: { sales: number; total: number; discount: number; units: number; cancelled: number };
    bySeller: any[];
    byProduct: any[];
    byPayment: any[];
    byAroma: any[];
    byBranch: any[];
    byDay: any[];
    branches: { id: number; name: string }[];
    canAllBranches: boolean;
    sellers: { id: number; name: string }[];
}>();

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Panel', href: admin.dashboard() },
            { title: 'Reportes', href: admin.reports.index() },
        ],
    },
});

const f = reactive({ ...props.filters });
const search = () => applyFilters(admin.reports.index().url, f);

const exportUrl = computed(() => {
    const query: Record<string, string> = {};
    Object.entries(props.filters).forEach(([k, v]) => {
        if (v !== null && v !== undefined && v !== '') {
            query[k] = String(v);
        }
    });

    return admin.reports.export({ query }).url;
});

const maxDay = computed(() => Math.max(1, ...props.byDay.map((d) => Number(d.total))));
const share = (value: number) => (props.totals.total > 0 ? ((Number(value) / props.totals.total) * 100).toFixed(1) + '%' : '—');

const setRange = (range: 'today' | 'week' | 'month') => {
    const now = new Date();
    const fmt = (d: Date) => `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}`;
    const start = new Date(now);

    if (range === 'week') {
        start.setDate(now.getDate() - ((now.getDay() + 6) % 7));
    } else if (range === 'month') {
        start.setDate(1);
    }

    f.from = fmt(start);
    f.to = fmt(now);
    search();
};
</script>

<template>
    <Head title="Reportes" />

    <div class="admin-page">
        <PageHeader eyebrow="Ventas" title="Reportes de ventas" subtitle="Qué vendió cada vendedor, cuántas piezas y con qué forma de pago." />

        <form class="pos-filters" @submit.prevent="search">
            <label>Desde<input v-model="f.from" type="date" class="admin-form-input" /></label>
            <label>Hasta<input v-model="f.to" type="date" class="admin-form-input" /></label>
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
            <button type="submit" class="admin-btn admin-btn-primary">Consultar</button>
            <button type="button" class="admin-btn admin-btn-secondary btn-sm" @click="setRange('today')">Hoy</button>
            <button type="button" class="admin-btn admin-btn-secondary btn-sm" @click="setRange('week')">Semana</button>
            <button type="button" class="admin-btn admin-btn-secondary btn-sm" @click="setRange('month')">Mes</button>
            <a :href="exportUrl" class="admin-btn admin-btn-secondary" style="margin-left: auto"><Download :size="14" /> Exportar CSV</a>
        </form>

        <div class="kpi-grid">
            <div class="kpi accent-blue"><div class="kpi-label">Total vendido</div><div class="kpi-value">{{ money(totals.total) }}</div></div>
            <div class="kpi accent-green"><div class="kpi-label">Ventas</div><div class="kpi-value">{{ num(totals.sales) }}</div><div class="kpi-sub">Ticket promedio {{ money(totals.sales ? totals.total / totals.sales : 0) }}</div></div>
            <div class="kpi accent-purple"><div class="kpi-label">Piezas vendidas</div><div class="kpi-value">{{ num(totals.units) }}</div></div>
            <div class="kpi accent-pink"><div class="kpi-label">Descuentos</div><div class="kpi-value">{{ money(totals.discount) }}</div></div>
            <div class="kpi accent-red"><div class="kpi-label">Canceladas</div><div class="kpi-value">{{ totals.cancelled }}</div></div>
        </div>

        <div class="panel-grid">
            <div class="panel">
                <div class="panel-header"><h2 class="panel-title">Por vendedor</h2></div>
                <table class="tbl">
                    <thead><tr><th>Vendedor</th><th class="center">Ventas</th><th class="center">Piezas</th><th class="num">Total</th><th class="num">%</th></tr></thead>
                    <tbody>
                        <tr v-for="s in bySeller" :key="s.seller_id ?? 0">
                            <td><strong>{{ s.name }}</strong></td><td class="center">{{ s.sales_count }}</td><td class="center">{{ num(s.units) }}</td>
                            <td class="num">{{ money(s.total) }}</td><td class="num muted">{{ share(s.total) }}</td>
                        </tr>
                        <tr v-if="!bySeller.length"><td colspan="5" class="tbl-empty">Sin ventas en el periodo.</td></tr>
                    </tbody>
                </table>
            </div>

            <div class="panel">
                <div class="panel-header"><h2 class="panel-title">Por forma de pago</h2></div>
                <table class="tbl">
                    <thead><tr><th>Forma de pago</th><th class="center">Pagos</th><th class="num">Total</th><th class="num">%</th></tr></thead>
                    <tbody>
                        <tr v-for="p in byPayment" :key="p.code">
                            <td><strong>{{ p.name }}</strong></td><td class="center">{{ p.count }}</td><td class="num">{{ money(p.total) }}</td><td class="num muted">{{ share(p.total) }}</td>
                        </tr>
                        <tr v-if="!byPayment.length"><td colspan="4" class="tbl-empty">Sin pagos en el periodo.</td></tr>
                    </tbody>
                </table>

                <template v-if="canAllBranches && byBranch.length">
                    <div class="panel-header" style="border-top: 1px solid var(--sc-page-border-soft)"><h2 class="panel-title">Por sucursal</h2></div>
                    <table class="tbl">
                        <tbody>
                            <tr v-for="b in byBranch" :key="b.name">
                                <td><strong>{{ b.name }}</strong></td><td class="center">{{ b.sales_count }} ventas</td><td class="num">{{ money(b.total) }}</td>
                            </tr>
                        </tbody>
                    </table>
                </template>
            </div>
        </div>

        <div class="panel">
            <div class="panel-header"><h2 class="panel-title">Por fragancia</h2><span class="muted">Piezas = envases / rellenos / esencieros · Concentrados = de esas piezas, cuántas con fragancia concentrada · Gramos = gramos extras</span></div>
            <div class="tbl-wrap" style="max-height: 480px; overflow-y: auto">
                <table class="tbl">
                    <thead><tr><th>Clave</th><th>Fragancia</th><th>Tipo</th><th class="center">Piezas</th><th class="center">Concentrados</th><th class="center">Gramos extras</th><th class="num">Importe</th></tr></thead>
                    <tbody>
                        <tr v-for="a in byAroma" :key="a.id">
                            <td class="muted">{{ a.code }}</td>
                            <td><strong>{{ a.name }}</strong></td>
                            <td>{{ ({ M: 'Caballero', F: 'Dama', MF: 'Unisex' } as Record<string, string>)[a.gender] }}</td>
                            <td class="center">{{ num(a.units) }}</td>
                            <td class="center">{{ num(a.concentrated) }}</td>
                            <td class="center">{{ num(a.grams) }}</td>
                            <td class="num">{{ money(a.total) }}</td>
                        </tr>
                        <tr v-if="!byAroma.length"><td colspan="7" class="tbl-empty">Sin ventas con fragancia en el periodo.</td></tr>
                    </tbody>
                </table>
            </div>
        </div>

        <div class="panel-grid">
            <div class="panel">
                <div class="panel-header"><h2 class="panel-title">Por producto</h2></div>
                <div class="tbl-wrap" style="max-height: 480px; overflow-y: auto">
                    <table class="tbl">
                        <thead><tr><th>Producto</th><th>Categoría</th><th class="center">Piezas</th><th class="num">Importe</th></tr></thead>
                        <tbody>
                            <tr v-for="p in byProduct" :key="p.id">
                                <td><strong>{{ p.name }}</strong> <span class="muted">{{ p.code }}</span></td><td>{{ p.category }}</td>
                                <td class="center">{{ num(p.units) }}</td><td class="num">{{ money(p.total) }}</td>
                            </tr>
                            <tr v-if="!byProduct.length"><td colspan="4" class="tbl-empty">Sin ventas en el periodo.</td></tr>
                        </tbody>
                    </table>
                </div>
            </div>

            <div class="panel">
                <div class="panel-header"><h2 class="panel-title">Por día</h2></div>
                <div class="tbl-wrap" style="max-height: 480px; overflow-y: auto">
                    <table class="tbl">
                        <thead><tr><th>Día</th><th class="center">Ventas</th><th style="width: 40%"></th><th class="num">Total</th></tr></thead>
                        <tbody>
                            <tr v-for="d in byDay" :key="d.day">
                                <td>{{ dateOnly(d.day) }}</td>
                                <td class="center">{{ d.sales_count }}</td>
                                <td><div class="bar" :style="{ width: (Number(d.total) / maxDay) * 100 + '%' }" /></td>
                                <td class="num">{{ money(d.total) }}</td>
                            </tr>
                            <tr v-if="!byDay.length"><td colspan="4" class="tbl-empty">Sin ventas en el periodo.</td></tr>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
</template>

<style scoped>
.bar {
    height: 10px;
    min-width: 2px;
    border-radius: 0 4px 4px 0;
    background: var(--sc-page-blue);
}
</style>
