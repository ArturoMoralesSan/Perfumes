<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import { ArrowLeft, FileText, Package, Printer, Receipt, RotateCcw, UsersRound, Wallet } from 'lucide-vue-next';
import Swal from 'sweetalert2';

import EmptyState from '@/components/pos/EmptyState.vue';
import GiftsPanel from '@/components/pos/GiftsPanel.vue';
import { dateOnly, dateTime, money, saleStatusBadge } from '@/lib/pos';
import admin from '@/routes/admin';

const props = defineProps<{
    closing: any;
    products: { id: number; name: string; quantity: number; total: number }[];
    gifts: { product: string; unit: string; aroma: string | null; seller: string; quantity: number; grams: number }[];
    sales: any[];
    currentTotal: number;
    currentExpenses: number;
    canReopen: boolean;
    canTicket: boolean;
    expenses: { id: number; type: string; person_name: string; user: string | null; amount: number }[];
}>();

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Panel', href: admin.dashboard() },
            { title: 'Cierres del día', href: admin.closings.index() },
            { title: 'Detalle', href: '#' },
        ],
    },
});

const reopen = async () => {
    const r = await Swal.fire({
        title: '¿Reabrir el día?',
        text: 'Se eliminará este cierre y la sucursal podrá volver a registrar ventas en esa fecha.',
        icon: 'warning',
        showCancelButton: true,
        confirmButtonText: 'Reabrir',
        cancelButtonText: 'Cancelar',
    });

    if (r.isConfirmed) {
        router.delete(admin.closings.destroy(props.closing.id).url);
    }
};

const c = props.closing;
const day = String(props.closing.closing_date).substring(0, 10);
const ticketUrl = admin.balance.ticket({ query: { from: day, to: day, branch_id: props.closing.branch_id } }).url;
const pdfUrl = admin.closings.pdf(props.closing.id).url;
</script>

<template>
    <Head :title="`Cierre ${closing.closing_date}`" />

    <div class="admin-page">
        <div class="admin-page-header">
            <div>
                <p class="admin-page-eyebrow">Cierre del día</p>
                <h1 class="admin-page-title">{{ c.branch?.name }} · {{ dateOnly(c.closing_date) }}</h1>
                <p class="admin-page-subtitle">Cerrado por {{ c.closed_by?.name }} el {{ dateTime(c.created_at) }}</p>
            </div>
            <div class="admin-page-header-actions no-print">
                <Link :href="admin.closings.index().url" class="admin-btn admin-btn-secondary"><ArrowLeft :size="14" /> Cierres</Link>
                <a v-if="canTicket" :href="ticketUrl" target="_blank" class="admin-btn admin-btn-secondary"><Printer :size="14" /> Ticket del día</a>
                <a :href="pdfUrl" target="_blank" class="admin-btn admin-btn-primary"><FileText :size="14" /> PDF del cierre</a>
                <button v-if="canReopen" type="button" class="admin-btn admin-btn-danger" @click="reopen"><RotateCcw :size="14" /> Reabrir día</button>
            </div>
        </div>

        <div v-if="Math.abs(currentTotal - Number(c.total_sales)) > 0.009" class="alert alert-warn">
            Después del cierre se aprobaron cancelaciones: el total actual de ventas del día es {{ money(currentTotal) }} (al cierre: {{ money(c.total_sales) }}).
        </div>

        <div v-if="Math.abs(currentExpenses - Number(c.expenses_total)) > 0.009" class="alert alert-warn">
            Después del cierre se cancelaron gastos: el total actual de gastos del día es {{ money(currentExpenses) }} (al cierre: {{ money(c.expenses_total) }}).
        </div>

        <div class="kpi-grid">
            <div class="kpi accent-blue"><div class="kpi-label">Total vendido</div><div class="kpi-value">{{ money(c.total_sales) }}</div><div class="kpi-sub">{{ c.sales_count }} ventas · {{ c.items_count }} piezas</div></div>
            <div class="kpi accent-green"><div class="kpi-label">Efectivo</div><div class="kpi-value">{{ money(c.cash_total) }}</div></div>
            <div class="kpi accent-purple"><div class="kpi-label">Tarjeta</div><div class="kpi-value">{{ money(c.card_total) }}</div></div>
            <div class="kpi accent-pink"><div class="kpi-label">Transferencia</div><div class="kpi-value">{{ money(c.transfer_total) }}</div></div>
            <div class="kpi accent-red"><div class="kpi-label">Gastos</div><div class="kpi-value">{{ money(c.expenses_total) }}</div><div class="kpi-sub">Ventas menos gastos: {{ money(Number(c.total_sales) - Number(c.expenses_total)) }}</div></div>
            <div class="kpi"><div class="kpi-label">Canceladas</div><div class="kpi-value">{{ c.cancelled_count }}</div></div>
        </div>

        <div class="panel-grid">
            <div class="panel">
                <div class="panel-header"><h2 class="panel-title">Arqueo de caja</h2></div>
                <div class="panel-body">
                    <dl class="dl">
                        <dt>Fondo inicial</dt><dd>{{ money(c.opening_cash) }}</dd>
                        <dt>Ventas en efectivo</dt><dd>{{ money(c.cash_total) }}</dd>
                        <dt>Gastos</dt><dd>−{{ money(c.expenses_total) }}</dd>
                        <dt>Efectivo esperado</dt><dd>{{ money(c.cash_expected) }}</dd>
                        <dt>Efectivo contado</dt><dd>{{ money(c.cash_counted) }}</dd>
                        <dt>Diferencia</dt>
                        <dd>
                            <span class="badge" :class="Number(c.difference) === 0 ? 'badge-green' : Number(c.difference) < 0 ? 'badge-red' : 'badge-amber'">
                                {{ Number(c.difference) === 0 ? 'Cuadra' : Number(c.difference) < 0 ? 'Faltante' : 'Sobrante' }} {{ money(c.difference) }}
                            </span>
                        </dd>
                        <template v-if="Number(c.total_discount) > 0"><dt>Descuentos</dt><dd>{{ money(c.total_discount) }}</dd></template>
                        <template v-if="c.notes"><dt>Notas</dt><dd>{{ c.notes }}</dd></template>
                    </dl>
                </div>
            </div>

            <div class="panel">
                <div class="panel-header"><h2 class="panel-title">Por vendedor</h2></div>
                <table class="tbl">
                    <thead><tr><th>Vendedor</th><th class="center">Ventas</th><th class="center">Piezas</th><th class="num">Total</th></tr></thead>
                    <tbody>
                        <tr v-for="s in c.seller_totals" :key="s.seller_id ?? 0">
                            <td>{{ s.name }}</td><td class="center">{{ s.sales_count }}</td><td class="center">{{ s.items_count }}</td><td class="num">{{ money(s.total) }}</td>
                        </tr>
                        <tr v-if="!c.seller_totals.length"><td colspan="4" class="tbl-empty-cell"><EmptyState :icon="UsersRound" small text="Sin ventas ese día" sub="Ningún vendedor registró ventas." /></td></tr>
                    </tbody>
                </table>
            </div>
        </div>

        <div class="panel">
            <div class="panel-header">
                <h2 class="panel-title">Gastos del día</h2>
            </div>
            <table class="tbl">
                <thead><tr><th>Tipo</th><th>Pagado a</th><th>Registró</th><th class="num">Monto</th></tr></thead>
                <tbody>
                    <tr v-for="e in expenses" :key="e.id"><td>{{ e.type }}</td><td>{{ e.person_name }}</td><td>{{ e.user ?? '—' }}</td><td class="num">{{ money(e.amount) }}</td></tr>
                    <tr v-if="!expenses.length"><td colspan="4" class="tbl-empty-cell"><EmptyState :icon="Wallet" small text="Sin gastos" sub="No se registraron gastos este día." /></td></tr>
                </tbody>
            </table>
        </div>

        <GiftsPanel :gifts="gifts" />

        <div class="panel-grid">
            <div class="panel">
                <div class="panel-header"><h2 class="panel-title">Productos vendidos</h2></div>
                <table class="tbl">
                    <thead><tr><th>Producto</th><th class="center">Piezas</th><th class="num">Importe</th></tr></thead>
                    <tbody>
                        <tr v-for="p in products" :key="p.id"><td>{{ p.name }}</td><td class="center">{{ p.quantity }}</td><td class="num">{{ money(p.total) }}</td></tr>
                        <tr v-if="!products.length"><td colspan="3" class="tbl-empty-cell"><EmptyState :icon="Package" small text="Sin ventas ese día" sub="No se vendieron productos." /></td></tr>
                    </tbody>
                </table>
            </div>

            <div class="panel">
                <div class="panel-header"><h2 class="panel-title">Ventas del día</h2></div>
                <table class="tbl">
                    <thead><tr><th>Folio</th><th>Hora</th><th>Vendedor</th><th class="num">Total</th><th></th></tr></thead>
                    <tbody>
                        <tr v-for="s in sales" :key="s.id">
                            <td><Link :href="admin.sales.show(s.id).url" class="link">{{ s.folio }}</Link></td>
                            <td>{{ new Date(s.sold_at).toLocaleTimeString('es-MX', { timeStyle: 'short' }) }}</td>
                            <td>{{ s.seller?.name }}</td>
                            <td class="num">{{ money(s.total) }}</td>
                            <td><span v-if="s.status === 'cancelled'" class="badge" :class="saleStatusBadge(s.status)">Cancelada</span></td>
                        </tr>
                        <tr v-if="!sales.length"><td colspan="5" class="tbl-empty-cell"><EmptyState :icon="Receipt" small text="Sin ventas ese día" sub="No se registraron ventas." /></td></tr>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</template>
