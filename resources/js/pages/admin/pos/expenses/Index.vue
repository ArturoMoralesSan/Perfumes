<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import { Ban, Pencil, Plus, Scale, Trash2, Wallet } from 'lucide-vue-next';
import Swal from 'sweetalert2';
import { reactive } from 'vue';

import PageHeader from '@/components/admin/PageHeader.vue';
import EmptyState from '@/components/pos/EmptyState.vue';
import Pager from '@/components/pos/Pager.vue';
import { askCancellation } from '@/lib/cancellation';
import { applyFilters, dateOnly, fixRange, isoDate, money } from '@/lib/pos';
import type { Paginated } from '@/lib/pos';
import admin from '@/routes/admin';

const props = defineProps<{
    total: number;
    count: number;
    expenses: Paginated<any>;
    filters: { branch_id: number | null; expense_type_id: number | null; from: string | null; to: string | null };
    types: { id: number; name: string }[];
    branches: { id: number; name: string }[];
    can: { create: boolean; edit: boolean; delete: boolean; requestCancel: boolean; approve: boolean };
}>();

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Panel', href: admin.dashboard() },
            { title: 'Gastos', href: admin.expenses.index() },
        ],
    },
});

const f = reactive({ ...props.filters });
const search = () => applyFilters(admin.expenses.index().url, f);

const cancel = (e: any) =>
    askCancellation(admin.expenses.cancellation(e.id).url, `el gasto de ${e.type?.name} por ${money(e.amount)}`, props.can.approve, 'El gasto queda cancelado y deja de restarse de la caja.');

const remove = async (e: any) => {
    const r = await Swal.fire({
        title: '¿Eliminar este gasto?',
        text: `${e.type?.name} · ${e.person_name} por ${money(e.amount)}. Se borrará definitivamente.`,
        icon: 'warning',
        showCancelButton: true,
        confirmButtonText: 'Eliminar',
        cancelButtonText: 'Cancelar',
    });

    if (r.isConfirmed) {
        router.delete(admin.expenses.destroy(e.id).url, {
            preserveScroll: true,
            onError: (errors) => void Swal.fire({ title: 'No se pudo eliminar', text: errors.expense, icon: 'error' }),
        });
    }
};
</script>

<template>
    <Head title="Gastos" />

    <div class="admin-page">
        <PageHeader
            eyebrow="Gastos"
            title="Lista de gastos"
            subtitle="Dinero que salió de la caja de la sucursal."
            :actions="[
                { label: 'Balance', href: admin.balance.index().url, icon: Scale, variant: 'secondary' },
                ...(can.create ? [{ label: 'Registrar gasto', href: admin.expenses.create().url, icon: Plus }] : []),
            ]"
        />

        <form class="pos-filters" @submit.prevent="search">
            <label v-if="branches.length > 1">
                Sucursal
                <select v-model="f.branch_id" class="admin-form-input">
                    <option :value="null">Todas</option>
                    <option v-for="b in branches" :key="b.id" :value="b.id">{{ b.name }}</option>
                </select>
            </label>
            <label>
                Tipo de gasto
                <select v-model="f.expense_type_id" class="admin-form-input">
                    <option :value="null">Todos</option>
                    <option v-for="t in types" :key="t.id" :value="t.id">{{ t.name }}</option>
                </select>
            </label>
            <label>Desde<input v-model="f.from" type="date" :max="isoDate()" class="admin-form-input" @blur="fixRange(f)" /></label>
            <label>Hasta<input v-model="f.to" type="date" :min="f.from ?? undefined" class="admin-form-input" @blur="fixRange(f)" /></label>
            <button type="submit" class="admin-btn admin-btn-primary">Filtrar</button>
        </form>

        <div class="kpi-grid">
            <div class="kpi accent-blue"><div class="kpi-label">Gastos registrados</div><div class="kpi-value">{{ count }}</div></div>
            <div class="kpi accent-red"><div class="kpi-label">Total gastado</div><div class="kpi-value">{{ money(total) }}</div></div>
        </div>

        <div class="panel">
            <div class="tbl-wrap">
                <table class="tbl">
                    <thead>
                        <tr>
                            <th>Fecha</th>
                            <th v-if="branches.length > 1">Sucursal</th>
                            <th>Tipo de gasto</th>
                            <th>Pagado a</th>
                            <th>Registró</th>
                            <th class="num">Monto</th>
                            <th>Estado</th>
                            <th></th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="e in expenses.data" :key="e.id">
                            <td>{{ dateOnly(e.date) }}</td>
                            <td v-if="branches.length > 1">{{ e.branch?.name }}</td>
                            <td><span class="badge">{{ e.type?.name }}</span></td>
                            <td>{{ e.person_name }}</td>
                            <td>{{ e.user?.name ?? '—' }}</td>
                            <td class="num"><strong :style="e.cancelled_at ? 'text-decoration: line-through; opacity: 0.6' : ''">{{ money(e.amount) }}</strong></td>
                            <td>
                                <span v-if="e.cancelled_at" class="badge badge-red">Cancelado</span>
                                <span v-else-if="e.has_pending_request" class="badge badge-amber">Cancelación solicitada</span>
                                <span v-else class="badge badge-green">Vigente</span>
                            </td>
                            <td>
                                <div style="display: flex; justify-content: flex-end; gap: 6px">
                                    <Link v-if="can.edit && !e.cancelled_at && !e.has_pending_request" :href="admin.expenses.edit(e.id).url" class="action-btn action-btn-edit" title="Editar"><Pencil :size="14" /></Link>
                                    <button v-if="can.requestCancel && !e.cancelled_at && !e.has_pending_request" type="button" class="admin-btn admin-btn-secondary btn-sm" @click="cancel(e)">
                                        <Ban :size="13" /> {{ can.approve ? 'Cancelar' : 'Solicitar cancelación' }}
                                    </button>
                                    <button v-if="can.delete" type="button" class="action-btn action-btn-delete" title="Eliminar" @click="remove(e)"><Trash2 :size="14" /></button>
                                </div>
                            </td>
                        </tr>
                        <tr v-if="!expenses.data.length"><td colspan="8" class="tbl-empty-cell"><EmptyState :icon="Wallet" text="No hay gastos" sub="Los gastos que registres aparecerán aquí." /></td></tr>
                    </tbody>
                </table>
            </div>
            <Pager :links="expenses.links" :total="expenses.total" :from="expenses.from" :to="expenses.to" />
        </div>
    </div>
</template>
