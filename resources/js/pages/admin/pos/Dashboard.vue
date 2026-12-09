<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import { AlertTriangle, ArrowLeftRight, Ban, Calculator, ScanBarcode } from 'lucide-vue-next';

import { dateOnly, money, num } from '@/lib/pos';
import admin from '@/routes/admin';

const props = defineProps<{
    today: string;
    totals: Record<string, number>;
    perBranch: any[];
    sellers: any[];
    products: { name: string; quantity: number; total: number }[];
    lowStock: { product: string; branch: string; stock: number; min_stock: number }[];
    pending: { cancellations: number; transfers: number };
    branches: { id: number; name: string }[];
    canAllBranches: boolean;
    filters: { branch_id: number | null };
    hasBranch: boolean;
}>();

defineOptions({
    layout: {
        breadcrumbs: [{ title: 'Panel', href: admin.dashboard() }],
    },
});

const changeBranch = (e: Event) => {
    const value = (e.target as HTMLSelectElement).value;
    router.get(admin.dashboard().url, value ? { branch_id: value } : {}, { preserveScroll: true });
};
</script>

<template>
    <Head title="Panel" />

    <div class="admin-page">
        <div class="admin-page-header">
            <div>
                <p class="admin-page-eyebrow">Hoy · {{ dateOnly(today) }}</p>
                <h1 class="admin-page-title">Resumen del día</h1>
            </div>
            <div class="admin-page-header-actions">
                <select v-if="canAllBranches && branches.length > 1" class="admin-form-input" style="height: 38px; min-width: 200px" :value="filters.branch_id ?? ''" @change="changeBranch">
                    <option value="">Todas las sucursales</option>
                    <option v-for="b in branches" :key="b.id" :value="b.id">{{ b.name }}</option>
                </select>
                <Link :href="admin.closings.create().url" class="admin-btn admin-btn-secondary"><Calculator :size="14" /> Cierre del día</Link>
                <Link :href="admin.pos.index().url" class="admin-btn admin-btn-primary"><ScanBarcode :size="14" /> Punto de venta</Link>
            </div>
        </div>

        <div v-if="!hasBranch" class="alert alert-warn">Tu usuario no tiene sucursal asignada. Pide al administrador que te asigne una.</div>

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
                <div class="kpi-label">Vendido hoy</div>
                <div class="kpi-value">{{ money(totals.total_sales) }}</div>
                <div class="kpi-sub">{{ totals.sales_count }} ventas · {{ num(totals.items_count) }} piezas</div>
            </div>
            <div class="kpi accent-green"><div class="kpi-label">Efectivo</div><div class="kpi-value">{{ money(totals.cash_total) }}</div></div>
            <div class="kpi accent-purple"><div class="kpi-label">Tarjeta</div><div class="kpi-value">{{ money(totals.card_total) }}</div></div>
            <div class="kpi accent-pink"><div class="kpi-label">Transferencia</div><div class="kpi-value">{{ money(totals.transfer_total) }}</div></div>
            <div class="kpi accent-red"><div class="kpi-label">Canceladas hoy</div><div class="kpi-value">{{ totals.cancelled_count }}</div></div>
        </div>

        <div v-if="perBranch.length > 1" class="panel">
            <div class="panel-header"><h2 class="panel-title">Por sucursal</h2></div>
            <table class="tbl">
                <thead>
                    <tr><th>Sucursal</th><th class="center">Ventas</th><th class="center">Piezas</th><th class="num">Efectivo</th><th class="num">Tarjeta</th><th class="num">Transferencia</th><th class="num">Total</th><th>Cierre</th></tr>
                </thead>
                <tbody>
                    <tr v-for="b in perBranch" :key="b.id">
                        <td><strong>{{ b.name }}</strong></td>
                        <td class="center">{{ b.sales_count }}</td>
                        <td class="center">{{ b.items_count }}</td>
                        <td class="num">{{ money(b.cash_total) }}</td>
                        <td class="num">{{ money(b.card_total) }}</td>
                        <td class="num">{{ money(b.transfer_total) }}</td>
                        <td class="num"><strong>{{ money(b.total_sales) }}</strong></td>
                        <td><span class="badge" :class="b.closed ? 'badge-green' : 'badge-amber'">{{ b.closed ? 'Cerrado' : 'Abierto' }}</span></td>
                    </tr>
                </tbody>
            </table>
        </div>

        <div class="panel-grid">
            <div class="panel">
                <div class="panel-header"><h2 class="panel-title">Vendedores hoy</h2></div>
                <table class="tbl">
                    <thead><tr><th>Vendedor</th><th v-if="perBranch.length > 1">Sucursal</th><th class="center">Ventas</th><th class="center">Piezas</th><th class="num">Total</th></tr></thead>
                    <tbody>
                        <tr v-for="(s, i) in sellers" :key="i">
                            <td><strong>{{ s.name }}</strong></td>
                            <td v-if="perBranch.length > 1">{{ s.branch }}</td>
                            <td class="center">{{ s.sales_count }}</td>
                            <td class="center">{{ s.items_count }}</td>
                            <td class="num">{{ money(s.total) }}</td>
                        </tr>
                        <tr v-if="!sellers.length"><td colspan="5" class="tbl-empty">Aún no hay ventas hoy.</td></tr>
                    </tbody>
                </table>
            </div>

            <div class="panel">
                <div class="panel-header"><h2 class="panel-title">Lo más vendido hoy</h2></div>
                <table class="tbl">
                    <thead><tr><th>Producto</th><th class="center">Piezas</th><th class="num">Importe</th></tr></thead>
                    <tbody>
                        <tr v-for="p in products" :key="p.name"><td>{{ p.name }}</td><td class="center">{{ p.quantity }}</td><td class="num">{{ money(p.total) }}</td></tr>
                        <tr v-if="!products.length"><td colspan="3" class="tbl-empty">Aún no hay ventas hoy.</td></tr>
                    </tbody>
                </table>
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
    </div>
</template>
