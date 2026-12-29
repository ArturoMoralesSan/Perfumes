<script setup lang="ts">
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import { Package, Plus, UsersRound, Wallet } from 'lucide-vue-next';
import { computed } from 'vue';

import PageHeader from '@/components/admin/PageHeader.vue';
import EmptyState from '@/components/pos/EmptyState.vue';
import GiftsPanel from '@/components/pos/GiftsPanel.vue';
import { dateOnly, money } from '@/lib/pos';
import admin from '@/routes/admin';

const props = defineProps<{
    branch: { id: number; name: string } | null;
    branches: { id: number; name: string }[];
    canAllBranches: boolean;
    date: string;
    summary: any;
    existingId: number | null;
    canExpense: boolean;
    pendingCancellations: number;
}>();

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Panel', href: admin.dashboard() },
            { title: 'Cierres del día', href: admin.closings.index() },
            { title: 'Nuevo cierre', href: admin.closings.create() },
        ],
    },
});

const form = useForm({
    opening_cash: 0,
    cash_counted: null as number | null,
    notes: '',
});

const expected = computed(() => Number(form.opening_cash || 0) + Number(props.summary?.cash_total || 0) - Number(props.summary?.expenses_total || 0));
const difference = computed(() => (form.cash_counted === null || String(form.cash_counted) === '' ? null : Number(form.cash_counted) - expected.value));

const reload = (params: Record<string, unknown>) =>
    router.get(admin.closings.create().url, { branch_id: props.branch?.id, date: props.date, ...params }, { preserveState: false });

const submit = () =>
    form.transform((d) => ({ ...d, branch_id: props.branch?.id, date: props.date })).post(admin.closings.store().url);
</script>

<template>
    <Head title="Cierre del día" />

    <div class="admin-page">
        <PageHeader eyebrow="Ventas" title="Cierre del día" :subtitle="branch ? `${branch.name} · ${dateOnly(date)}` : ''" />

        <div v-if="!branch" class="alert alert-warn">Tu usuario no tiene sucursal asignada.</div>

        <template v-else>
            <div class="pos-filters">
                <label v-if="canAllBranches">
                    Sucursal
                    <select class="admin-form-input" :value="branch.id" @change="reload({ branch_id: ($event.target as HTMLSelectElement).value })">
                        <option v-for="b in branches" :key="b.id" :value="b.id">{{ b.name }}</option>
                    </select>
                </label>
                <label>
                    Fecha
                    <input type="date" class="admin-form-input" :value="date" @change="reload({ date: ($event.target as HTMLInputElement).value })" />
                </label>
            </div>

            <div v-if="existingId" class="alert alert-info">
                Ya existe un cierre para esta sucursal y fecha.
                <Link :href="admin.closings.show(existingId).url" class="link">Ver cierre</Link>
            </div>
            <div v-if="pendingCancellations" class="alert alert-warn">
                Hay {{ pendingCancellations }} solicitud(es) de cancelación pendientes para ventas o gastos de este día. Si se aprueban después del cierre, el cierre no se recalcula.
            </div>

            <div class="kpi-grid">
                <div class="kpi accent-blue"><div class="kpi-label">Total vendido</div><div class="kpi-value">{{ money(summary.total_sales) }}</div><div class="kpi-sub">{{ summary.sales_count }} ventas · {{ summary.items_count }} piezas</div></div>
                <div class="kpi accent-green"><div class="kpi-label">Efectivo</div><div class="kpi-value">{{ money(summary.cash_total) }}</div></div>
                <div class="kpi accent-purple"><div class="kpi-label">Tarjeta</div><div class="kpi-value">{{ money(summary.card_total) }}</div></div>
                <div class="kpi accent-pink"><div class="kpi-label">Transferencia</div><div class="kpi-value">{{ money(summary.transfer_total) }}</div></div>
                <div v-if="summary.other_total" class="kpi"><div class="kpi-label">Otros</div><div class="kpi-value">{{ money(summary.other_total) }}</div></div>
                <div class="kpi accent-red"><div class="kpi-label">Gastos</div><div class="kpi-value">{{ money(summary.expenses_total) }}</div><div class="kpi-sub">Ventas menos gastos: {{ money(Number(summary.total_sales) - Number(summary.expenses_total)) }}</div></div>
                <div class="kpi"><div class="kpi-label">Canceladas</div><div class="kpi-value">{{ summary.cancelled_count }}</div></div>
            </div>

            <div class="panel-grid">
                <div class="panel">
                    <div class="panel-header"><h2 class="panel-title">Ventas por vendedor</h2></div>
                    <table class="tbl">
                        <thead><tr><th>Vendedor</th><th class="center">Ventas</th><th class="center">Piezas</th><th class="num">Total</th></tr></thead>
                        <tbody>
                            <tr v-for="s in summary.seller_totals" :key="s.seller_id ?? 0">
                                <td>{{ s.name }}</td><td class="center">{{ s.sales_count }}</td><td class="center">{{ s.items_count }}</td><td class="num">{{ money(s.total) }}</td>
                            </tr>
                            <tr v-if="!summary.seller_totals.length"><td colspan="4" class="tbl-empty-cell"><EmptyState :icon="UsersRound" small text="Aún no hay ventas" sub="Aquí verás cuánto vendió cada vendedor." /></td></tr>
                        </tbody>
                    </table>
                </div>

                <div class="panel">
                    <div class="panel-header"><h2 class="panel-title">Arqueo de caja</h2></div>
                    <form class="panel-body" @submit.prevent="submit">
                        <div class="admin-form-group">
                            <label class="admin-form-label">Fondo de caja inicial</label>
                            <input v-model.number="form.opening_cash" type="number" min="0" step="0.01" class="admin-form-input" />
                        </div>
                        <dl class="dl" style="margin: 10px 0">
                            <dt>Ventas en efectivo</dt><dd>{{ money(summary.cash_total) }}</dd>
                            <dt>Gastos</dt><dd>−{{ money(summary.expenses_total) }}</dd>
                            <dt>Efectivo esperado</dt><dd>{{ money(expected) }}</dd>
                        </dl>
                        <div class="admin-form-group">
                            <label class="admin-form-label">Efectivo contado en caja *</label>
                            <input v-model.number="form.cash_counted" type="number" min="0" step="0.01" class="admin-form-input" :class="{ 'has-error': form.errors.cash_counted }" />
                            <p v-if="form.errors.cash_counted" class="admin-form-error">{{ form.errors.cash_counted }}</p>
                        </div>
                        <div v-if="difference !== null" class="alert" :class="Math.abs(difference) < 0.01 ? 'alert-ok' : difference < 0 ? 'alert-error' : 'alert-warn'">
                            {{ Math.abs(difference) < 0.01 ? 'La caja cuadra.' : difference < 0 ? `Faltante de ${money(-difference)}` : `Sobrante de ${money(difference)}` }}
                        </div>
                        <div class="admin-form-group">
                            <label class="admin-form-label">Notas</label>
                            <textarea v-model="form.notes" rows="2" class="admin-form-input admin-form-textarea" />
                        </div>
                        <p v-if="(form.errors as Record<string, string>).date" class="admin-form-error">{{ (form.errors as Record<string, string>).date }}</p>
                        <button type="submit" class="admin-btn admin-btn-primary" :disabled="form.processing || !!existingId" style="width: 100%; margin-top: 8px">
                            Registrar cierre
                        </button>
                        <p class="muted" style="margin-top: 8px">Después del cierre ya no se podrán registrar ventas ni gastos de este día en la sucursal.</p>
                    </form>
                </div>
            </div>

            <div class="panel">
                <div class="panel-header">
                    <h2 class="panel-title">Gastos del día</h2>
                    <Link v-if="canExpense && !existingId" :href="admin.expenses.create().url" class="admin-btn admin-btn-secondary btn-sm"><Plus :size="13" /> Registrar gasto</Link>
                </div>
                <table class="tbl">
                    <thead><tr><th>Tipo</th><th>Pagado a</th><th>Registró</th><th class="num">Monto</th></tr></thead>
                    <tbody>
                        <tr v-for="e in summary.expenses" :key="e.id"><td>{{ e.type }}</td><td>{{ e.person_name }}</td><td>{{ e.user ?? '—' }}</td><td class="num">{{ money(e.amount) }}</td></tr>
                        <tr v-if="!summary.expenses.length"><td colspan="4" class="tbl-empty-cell"><EmptyState :icon="Wallet" small text="Sin gastos" sub="No se registraron gastos este día." /></td></tr>
                    </tbody>
                </table>
            </div>

            <div class="panel">
                <div class="panel-header"><h2 class="panel-title">Productos vendidos</h2></div>
                <table class="tbl">
                    <thead><tr><th>Producto</th><th class="center">Piezas</th><th class="num">Importe</th></tr></thead>
                    <tbody>
                        <tr v-for="p in summary.products" :key="p.id"><td>{{ p.name }}</td><td class="center">{{ p.quantity }}</td><td class="num">{{ money(p.total) }}</td></tr>
                        <tr v-if="!summary.products.length"><td colspan="3" class="tbl-empty-cell"><EmptyState :icon="Package" small text="Aún no hay ventas" sub="Los productos vendidos del día aparecerán aquí." /></td></tr>
                    </tbody>
                </table>
            </div>

            <GiftsPanel :gifts="summary.gifts" />
        </template>
    </div>
</template>
