<script setup lang="ts">
import { Head, Link, useForm } from '@inertiajs/vue3';
import { ArrowLeft, ArrowRight } from 'lucide-vue-next';

import { dateTime, requestStatus } from '@/lib/pos';
import admin from '@/routes/admin';

const props = defineProps<{
    transfer: any;
    statusLabel: string;
    fromStocks: Record<number, number>;
    can: { approve: boolean; cancel: boolean };
}>();

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Panel', href: admin.dashboard() },
            { title: 'Traspasos', href: admin.transfers.index() },
            { title: 'Detalle', href: '#' },
        ],
    },
});

const form = useForm({ review_notes: '' });
const approve = () => form.post(admin.transfers.approve(props.transfer.id).url, { preserveScroll: true });
const reject = () => form.post(admin.transfers.reject(props.transfer.id).url, { preserveScroll: true });
const cancel = () => form.post(admin.transfers.cancel(props.transfer.id).url, { preserveScroll: true });

const short = (item: any): boolean => props.transfer.status === 'pending' && (props.fromStocks[item.product_id] ?? 0) < item.quantity;
</script>

<template>
    <Head :title="`Traspaso ${transfer.folio}`" />

    <div class="admin-page">
        <div class="admin-page-header">
            <div>
                <p class="admin-page-eyebrow">Traspaso</p>
                <h1 class="admin-page-title">
                    {{ transfer.folio }}
                    <span class="badge" :class="requestStatus[transfer.status]?.badge" style="vertical-align: middle">{{ statusLabel }}</span>
                </h1>
                <p class="admin-page-subtitle" style="display: flex; align-items: center; gap: 6px">
                    {{ transfer.from_branch?.name }} <ArrowRight :size="14" /> {{ transfer.to_branch?.name }}
                </p>
            </div>
            <div class="admin-page-header-actions">
                <Link :href="admin.transfers.index().url" class="admin-btn admin-btn-secondary"><ArrowLeft :size="14" /> Traspasos</Link>
            </div>
        </div>

        <div class="panel-grid">
            <div class="panel">
                <div class="panel-header"><h2 class="panel-title">Productos</h2></div>
                <table class="tbl">
                    <thead>
                        <tr>
                            <th>Producto</th>
                            <th class="num">Cantidad</th>
                            <th v-if="transfer.status === 'pending'" class="num">Existencia en origen</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="item in transfer.items" :key="item.id">
                            <td>{{ item.product?.name }} <span class="muted">{{ item.product?.code }}</span></td>
                            <td class="num"><strong>{{ item.quantity }}</strong> <span class="muted">{{ item.product?.unit }}</span></td>
                            <td v-if="transfer.status === 'pending'" class="num" :style="short(item) ? 'color: var(--sc-page-red); font-weight: 700' : ''">
                                {{ fromStocks[item.product_id] ?? 0 }}
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>

            <div class="panel">
                <div class="panel-header"><h2 class="panel-title">Seguimiento</h2></div>
                <div class="panel-body">
                    <dl class="dl">
                        <dt>Solicitó</dt><dd>{{ transfer.requester?.name }} · {{ dateTime(transfer.created_at) }}</dd>
                        <dt>Notas</dt><dd>{{ transfer.notes || '—' }}</dd>
                        <template v-if="transfer.reviewer">
                            <dt>{{ statusLabel }} por</dt><dd>{{ transfer.reviewer.name }} · {{ dateTime(transfer.reviewed_at) }}</dd>
                            <dt>Comentario</dt><dd>{{ transfer.review_notes || '—' }}</dd>
                        </template>
                    </dl>

                    <div v-if="can.approve || can.cancel" style="margin-top: 16px">
                        <div v-if="transfer.items.some(short)" class="alert alert-warn">El origen no tiene existencia suficiente de algunos productos; la aprobación será rechazada.</div>
                        <input v-model="form.review_notes" type="text" class="admin-form-input" placeholder="Comentario (opcional)" style="margin-bottom: 10px" />
                        <div style="display: flex; gap: 8px; flex-wrap: wrap">
                            <button v-if="can.approve" type="button" class="admin-btn admin-btn-success" :disabled="form.processing" @click="approve">Aprobar y mover inventario</button>
                            <button v-if="can.approve" type="button" class="admin-btn admin-btn-danger" :disabled="form.processing" @click="reject">Rechazar</button>
                            <button v-if="can.cancel && !can.approve" type="button" class="admin-btn admin-btn-secondary" :disabled="form.processing" @click="cancel">Cancelar solicitud</button>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</template>
