<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { AlertTriangle, ArrowLeftRight, Ban, Calculator, Download, FileText, ScanBarcode } from 'lucide-vue-next';
import { computed, reactive } from 'vue';

import SalesChart from '@/components/pos/SalesChart.vue';
import { applyFilters, dateOnly, money, num } from '@/lib/pos';
import admin from '@/routes/admin';

const props = defineProps<{
    filters: { branch_id: number | null; seller_id: number | null; from: string; to: string };
    isToday: boolean;
    totals: Record<string, number>;
    chart: { by: 'hour' | 'day'; points: { label: string; sales: number; total: number }[] };
    bySeller: any[];
    byProduct: any[];
    byAroma: any[];
    byPayment: any[];
    perBranch: any[];
    lowStock: { product: string; branch: string; stock: number; min_stock: number }[];
    pending: { cancellations: number; transfers: number };
    branches: { id: number; name: string }[];
    canAllBranches: boolean;
    canReports: boolean;
    sellers: { id: number; name: string }[];
    hasBranch: boolean;
}>();

defineOptions({
    layout: {
        breadcrumbs: [{ title: 'Panel', href: admin.dashboard() }],
    },
});

const f = reactive({ ...props.filters });
const search = () => applyFilters(admin.dashboard().url, f);

const fmt = (d: Date) => `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}`;
const setRange = (range: 'today' | 'week' | 'month') => {
    const now = new Date();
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
const changeBranch = () => search();

const singleDay = computed(() => props.filters.from === props.filters.to);
const period = computed(() => (singleDay.value ? dateOnly(props.filters.from) : `${dateOnly(props.filters.from)} al ${dateOnly(props.filters.to)}`));
const when = computed(() => (props.isToday ? 'hoy' : 'en el periodo'));
const share = (value: number) => (props.totals.total > 0 ? ((Number(value) / props.totals.total) * 100).toFixed(1) + '%' : '—');

const filterQuery = (extra: Record<string, unknown> = {}) => {
    const query: Record<string, string> = {};
    Object.entries({ ...props.filters, ...extra }).forEach(([k, v]) => {
        if (v !== null && v !== undefined && v !== '') {
            query[k] = String(v);
        }
    });

    return query;
};
const exportUrl = computed(() => admin.reports.export({ query: filterQuery() }).url);
// PDF de vendedores (todos o uno) y de lo más vendido (todo o un producto), con los filtros actuales.
const pdfUrl = (type: 'sellers' | 'products', extra: Record<string, unknown> = {}) => admin.reports.pdf({ query: filterQuery({ type, ...extra }) }).url;

const genders: Record<string, string> = { M: 'Caballero', F: 'Dama', MF: 'Unisex' };
</script>

<template>
    <Head title="Panel" />

    <div class="admin-page">
        <div class="admin-page-header">
            <div>
                <p class="admin-page-eyebrow">{{ isToday ? 'Hoy · ' : '' }}{{ period }}</p>
                <h1 class="admin-page-title">{{ isToday ? 'Resumen del día' : 'Resumen de ventas' }}</h1>
            </div>
            <div class="admin-page-header-actions">
                <Link :href="admin.closings.create().url" class="admin-btn admin-btn-secondary"><Calculator :size="14" /> Cierre del día</Link>
                <Link :href="admin.pos.index().url" class="admin-btn admin-btn-primary"><ScanBarcode :size="14" /> Punto de venta</Link>
            </div>
        </div>

        <div v-if="!hasBranch" class="alert alert-warn">Tu usuario no tiene sucursal asignada. Pide al administrador que te asigne una.</div>

        <form v-if="canReports || (canAllBranches && branches.length > 1)" class="pos-filters" @submit.prevent="search">
            <template v-if="canReports">
                <label>Desde<input v-model="f.from" type="date" class="admin-form-input" /></label>
                <label>Hasta<input v-model="f.to" type="date" class="admin-form-input" /></label>
            </template>
            <label v-if="canAllBranches && branches.length > 1">
                Sucursal
                <select v-model="f.branch_id" class="admin-form-input" @change="changeBranch">
                    <option :value="null">Todas</option>
                    <option v-for="b in branches" :key="b.id" :value="b.id">{{ b.name }}</option>
                </select>
            </label>
            <template v-if="canReports">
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
                <a :href="pdfUrl('sellers')" target="_blank" class="admin-btn admin-btn-secondary" style="margin-left: auto"><FileText :size="14" /> PDF vendedores</a>
                <a :href="pdfUrl('products')" target="_blank" class="admin-btn admin-btn-secondary"><FileText :size="14" /> PDF lo más vendido</a>
                <a :href="exportUrl" class="admin-btn admin-btn-secondary"><Download :size="14" /> CSV</a>
            </template>
        </form>

        <div v-if="pending.cancellations || pending.transfers" class="kpi-grid">
            <Link v-if="pending.cancellations" :href="admin.cancellations.index({ query: { status: 'pending' } }).url" class="alert alert-warn" style="display: flex; gap: 8px; align-items: center; margin: 0">
                <Ban :size="16" /> <strong>{{ pending.cancellations }}</strong> solicitud(es) de cancelación pendientes
            </Link>
            <Link v-if="pending.transfers" :href="admin.transfers.index({ query: { status: 'pending' } }).url" class="alert alert-warn" style="display: flex; gap: 8px; align-items: center; margin: 0">
                <ArrowLeftRight :size="16" /> <strong>{{ pending.transfers }}</strong> traspaso(s) pendientes de aprobación
            </Link>
        </div>

        <div class="kpi-grid">
            <div class="kpi accent-blue">
                <div class="kpi-label">Vendido {{ when }}</div>
                <div class="kpi-value">{{ money(totals.total) }}</div>
                <div class="kpi-sub">{{ totals.sales }} ventas · {{ num(totals.units) }} piezas · Ticket prom. {{ money(totals.sales ? totals.total / totals.sales : 0) }}</div>
            </div>
            <div class="kpi accent-green"><div class="kpi-label">Efectivo</div><div class="kpi-value">{{ money(totals.cash) }}</div></div>
            <div class="kpi accent-purple"><div class="kpi-label">Tarjeta</div><div class="kpi-value">{{ money(totals.card) }}</div></div>
            <div class="kpi accent-pink"><div class="kpi-label">Transferencia</div><div class="kpi-value">{{ money(totals.transfer) }}</div></div>
            <div class="kpi accent-red">
                <div class="kpi-label">Canceladas</div>
                <div class="kpi-value">{{ totals.cancelled }}</div>
                <div v-if="totals.discount > 0" class="kpi-sub">Descuentos {{ money(totals.discount) }}</div>
            </div>
        </div>

        <SalesChart :by="chart.by" :points="chart.points" />

        <div v-if="perBranch.length > 1" class="panel">
            <div class="panel-header"><h2 class="panel-title">Por sucursal</h2></div>
            <table class="tbl">
                <thead>
                    <tr>
                        <th>Sucursal</th><th class="center">Ventas</th><th class="center">Piezas</th><th class="num">Efectivo</th><th class="num">Tarjeta</th>
                        <th class="num">Transferencia</th><th class="num">Total</th><th class="num">%</th><th v-if="singleDay">Cierre</th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="b in perBranch" :key="b.id">
                        <td><strong>{{ b.name }}</strong></td>
                        <td class="center">{{ b.sales_count }}</td>
                        <td class="center">{{ num(b.units) }}</td>
                        <td class="num">{{ money(b.cash) }}</td>
                        <td class="num">{{ money(b.card) }}</td>
                        <td class="num">{{ money(b.transfer) }}</td>
                        <td class="num"><strong>{{ money(b.total) }}</strong></td>
                        <td class="num muted">{{ share(b.total) }}</td>
                        <td v-if="singleDay"><span class="badge" :class="b.closed ? 'badge-green' : 'badge-amber'">{{ b.closed ? 'Cerrado' : 'Abierto' }}</span></td>
                    </tr>
                </tbody>
            </table>
        </div>

        <div class="panel-grid">
            <div class="panel">
                <div class="panel-header"><h2 class="panel-title">Vendedores {{ when }}</h2></div>
                <table class="tbl">
                    <thead><tr><th>Vendedor</th><th class="center">Ventas</th><th class="center">Piezas</th><th class="num">Total</th><th class="num">%</th><th v-if="canReports"></th></tr></thead>
                    <tbody>
                        <tr v-for="s in bySeller" :key="s.seller_id ?? 0">
                            <td><strong>{{ s.name }}</strong></td>
                            <td class="center">{{ s.sales_count }}</td>
                            <td class="center">{{ num(s.units) }}</td>
                            <td class="num">{{ money(s.total) }}</td>
                            <td class="num muted">{{ share(s.total) }}</td>
                            <td v-if="canReports">
                                <a v-if="s.seller_id" :href="pdfUrl('sellers', { seller_id: s.seller_id })" target="_blank" class="link" title="PDF de este vendedor"><FileText :size="14" /></a>
                            </td>
                        </tr>
                        <tr v-if="!bySeller.length"><td colspan="6" class="tbl-empty">Sin ventas {{ when }}.</td></tr>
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
                        <tr v-if="!byPayment.length"><td colspan="4" class="tbl-empty">Sin pagos {{ when }}.</td></tr>
                    </tbody>
                </table>
            </div>
        </div>

        <div class="panel-grid">
            <div class="panel">
                <div class="panel-header"><h2 class="panel-title">Lo más vendido {{ when }}</h2></div>
                <div class="tbl-wrap" style="max-height: 420px; overflow-y: auto">
                    <table class="tbl">
                        <thead><tr><th>#</th><th>Producto</th><th class="center">Cantidad</th><th class="num">Importe</th><th v-if="canReports"></th></tr></thead>
                        <tbody>
                            <tr v-for="(p, i) in byProduct" :key="p.id">
                                <td class="muted">{{ i + 1 }}</td>
                                <td><strong>{{ p.name }}</strong> <span class="muted">{{ p.code }}</span></td>
                                <td class="center">{{ num(p.units) }}{{ p.unit === 'g' ? ' g' : '' }}</td>
                                <td class="num">{{ money(p.total) }}</td>
                                <td v-if="canReports"><a :href="pdfUrl('products', { product_id: p.id })" target="_blank" class="link" title="PDF de este producto con fechas"><FileText :size="14" /></a></td>
                            </tr>
                            <tr v-if="!byProduct.length"><td colspan="5" class="tbl-empty">Sin ventas {{ when }}.</td></tr>
                        </tbody>
                    </table>
                </div>
            </div>

            <div class="panel">
                <div class="panel-header">
                    <h2 class="panel-title" style="display: flex; gap: 6px; align-items: center"><AlertTriangle :size="15" color="#e83e4d" /> Stock bajo</h2>
                    <Link :href="admin.inventory.index({ query: { low: 1 } }).url" class="link" style="font-size: 11px">Ver todo</Link>
                </div>
                <table class="tbl">
                    <thead><tr><th>Producto</th><th v-if="perBranch.length > 1">Sucursal</th><th class="num">Existencia</th><th class="num">Mínimo</th></tr></thead>
                    <tbody>
                        <tr v-for="(l, i) in lowStock" :key="i">
                            <td>{{ l.product }}</td>
                            <td v-if="perBranch.length > 1">{{ l.branch }}</td>
                            <td class="num" style="color: var(--sc-page-red); font-weight: 700">{{ l.stock }}</td>
                            <td class="num">{{ l.min_stock }}</td>
                        </tr>
                        <tr v-if="!lowStock.length"><td colspan="4" class="tbl-empty">Sin alertas de stock.</td></tr>
                    </tbody>
                </table>
            </div>
        </div>

        <div class="panel">
            <div class="panel-header"><h2 class="panel-title">Por fragancia</h2><span class="muted">Piezas = envases / rellenos · Gramos = fragancia pesada en báscula</span></div>
            <div class="tbl-wrap" style="max-height: 420px; overflow-y: auto">
                <table class="tbl">
                    <thead><tr><th>Clave</th><th>Fragancia</th><th>Tipo</th><th class="center">Piezas</th><th class="center">Gramos</th><th class="num">Importe</th></tr></thead>
                    <tbody>
                        <tr v-for="a in byAroma" :key="a.id">
                            <td class="muted">{{ a.code }}</td>
                            <td><strong>{{ a.name }}</strong></td>
                            <td>{{ genders[a.gender] }}</td>
                            <td class="center">{{ num(a.units) }}</td>
                            <td class="center">{{ num(a.grams) }}</td>
                            <td class="num">{{ money(a.total) }}</td>
                        </tr>
                        <tr v-if="!byAroma.length"><td colspan="6" class="tbl-empty">Sin ventas con fragancia {{ when }}.</td></tr>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</template>
