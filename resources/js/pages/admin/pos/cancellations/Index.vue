<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import { Ban } from 'lucide-vue-next';
import Swal from 'sweetalert2';
import { reactive } from 'vue';

import PageHeader from '@/components/admin/PageHeader.vue';
import EmptyState from '@/components/pos/EmptyState.vue';
import Pager from '@/components/pos/Pager.vue';
import { applyFilters, dateOnly, dateTime, money, requestStatus  } from '@/lib/pos';
import type {Paginated} from '@/lib/pos';
import admin from '@/routes/admin';

const props = defineProps<{
    requests: Paginated<any>;
    filters: { status: string; kind: string; branch_id: number | null };
    branches: { id: number; name: string }[];
    canAllBranches: boolean;
    canApprove: boolean;
}>();

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Panel', href: admin.dashboard() },
            { title: 'Cancelaciones', href: admin.cancellations.index() },
        ],
    },
});

const f = reactive({ ...props.filters });
const search = () => applyFilters(admin.cancellations.index().url, f);

const subject = (r: any): string => (r.expense ? `el gasto de ${r.expense.type?.name}` : `la venta ${r.sale.folio}`);

const review = async (r: any, action: 'approve' | 'reject') => {
    const approve = action === 'approve';
    const result = await Swal.fire({
        title: approve ? `¿Aprobar cancelar ${subject(r)}?` : `¿Rechazar cancelar ${subject(r)}?`,
        text: r.expense
            ? approve ? 'El gasto quedará cancelado y dejará de restarse de la caja.' : 'El gasto seguirá vigente.'
            : approve ? 'La venta quedará cancelada y las piezas regresarán al inventario de la sucursal.' : 'La venta seguirá vigente.',
        input: 'text',
        inputPlaceholder: 'Comentario (opcional)',
        icon: approve ? 'warning' : 'question',
        showCancelButton: true,
        confirmButtonText: approve ? 'Aprobar' : 'Rechazar',
        cancelButtonText: 'Volver',
        confirmButtonColor: approve ? '#18b89a' : '#e83e4d',
    });

    if (!result.isConfirmed) {
        return;
    }

    const url = approve ? admin.cancellations.approve(r.id).url : admin.cancellations.reject(r.id).url;
    router.post(url, { review_notes: result.value || null }, { preserveScroll: true });
};
</script>

<template>
    <Head title="Cancelaciones" />

    <div class="admin-page">
        <PageHeader
            eyebrow="Ventas"
            title="Solicitudes de cancelación"
            :subtitle="canApprove ? 'Aprueba o rechaza las cancelaciones solicitadas por las sucursales.' : 'Seguimiento de las cancelaciones solicitadas en tu sucursal.'"
        />

        <form class="pos-filters" @submit.prevent="search">
            <label>
                Estado
                <select v-model="f.status" class="admin-form-input">
                    <option value="pending">Pendientes</option>
                    <option value="approved">Aprobadas</option>
                    <option value="rejected">Rechazadas</option>
                    <option value="all">Todas</option>
                </select>
            </label>
            <label>
                Tipo
                <select v-model="f.kind" class="admin-form-input">
                    <option value="all">Ventas y gastos</option>
                    <option value="sales">Ventas</option>
                    <option value="expenses">Gastos</option>
                </select>
            </label>
            <label v-if="canAllBranches">
                Sucursal
                <select v-model="f.branch_id" class="admin-form-input">
                    <option :value="null">Todas</option>
                    <option v-for="b in branches" :key="b.id" :value="b.id">{{ b.name }}</option>
                </select>
            </label>
            <button type="submit" class="admin-btn admin-btn-primary">Filtrar</button>
        </form>

        <div class="panel">
            <div class="tbl-wrap">
                <table class="tbl">
                    <thead>
                        <tr>
                            <th>Solicitada</th>
                            <th>Venta o gasto</th>
                            <th v-if="canAllBranches">Sucursal</th>
                            <th>Registró</th>
                            <th class="num">Total</th>
                            <th>Solicitó</th>
                            <th>Motivo</th>
                            <th>Estado</th>
                            <th v-if="canApprove"></th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="r in requests.data" :key="r.id">
                            <td>{{ dateTime(r.created_at) }}</td>
                            <td>
                                <template v-if="r.expense">
                                    Gasto: {{ r.expense.type?.name }}
                                    <div class="muted">{{ r.expense.person_name }} · {{ dateOnly(r.expense.date) }}</div>
                                </template>
                                <template v-else>
                                    <Link :href="admin.sales.show(r.sale.id).url" class="link">{{ r.sale.folio }}</Link>
                                    <div class="muted">{{ dateTime(r.sale.sold_at) }}</div>
                                </template>
                            </td>
                            <td v-if="canAllBranches">{{ r.branch?.name }}</td>
                            <td>{{ (r.expense ? r.expense.user?.name : r.sale.seller?.name) ?? '—' }}</td>
                            <td class="num">{{ money(r.expense ? r.expense.amount : r.sale.total) }}</td>
                            <td>{{ r.requester?.name }}</td>
                            <td style="max-width: 260px">{{ r.reason }}</td>
                            <td>
                                <span class="badge" :class="requestStatus[r.status]?.badge">{{ requestStatus[r.status]?.label }}</span>
                                <div v-if="r.reviewer" class="muted">{{ r.reviewer.name }} · {{ dateTime(r.reviewed_at) }}</div>
                                <div v-if="r.review_notes" class="muted">{{ r.review_notes }}</div>
                            </td>
                            <td v-if="canApprove" class="num">
                                <template v-if="r.status === 'pending'">
                                    <button type="button" class="admin-btn admin-btn-success btn-sm" @click="review(r, 'approve')">Aprobar</button>
                                    <button type="button" class="admin-btn admin-btn-secondary btn-sm" style="margin-left: 6px" @click="review(r, 'reject')">Rechazar</button>
                                </template>
                            </td>
                        </tr>
                        <tr v-if="!requests.data.length">
                            <td colspan="9" class="tbl-empty-cell"><EmptyState :icon="Ban" text="No hay solicitudes de cancelación" sub="Cuando alguien pida cancelar una venta o un gasto, aparecerá aquí." /></td>
                        </tr>
                    </tbody>
                </table>
            </div>
            <Pager :links="requests.links" :total="requests.total" :from="requests.from" :to="requests.to" />
        </div>
    </div>
</template>
