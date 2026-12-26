<script setup lang="ts">
import { Head, Link, useForm } from '@inertiajs/vue3';
import { ArrowLeft, Ban, FileText, Plus, Printer } from 'lucide-vue-next';
import { onMounted, ref, watch } from 'vue';

import { dateTime, money, requestStatus, saleStatusBadge } from '@/lib/pos';
import admin from '@/routes/admin';

const props = defineProps<{
    sale: any;
    statusLabel: string;
    justCreated: boolean;
    can: { requestCancel: boolean; approve: boolean };
    pendingRequestId: number | null;
}>();

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Panel', href: admin.dashboard() },
            { title: 'Ventas', href: admin.sales.index() },
            { title: 'Detalle', href: '#' },
        ],
    },
});

/*
 * Ticket en impresora térmica (80 mm). Se carga en un iframe oculto que se imprime solo;
 * con Chrome abierto con --kiosk-printing sale directo a la impresora predeterminada, sin cuadro de diálogo.
 */
const ticketUrl = admin.sales.ticket(props.sale.id).url;
const AUTO_PRINT_KEY = 'pos.autoPrintTicket';
const autoPrint = ref(localStorage.getItem(AUTO_PRINT_KEY) !== '0');

watch(autoPrint, (value) => localStorage.setItem(AUTO_PRINT_KEY, value ? '1' : '0'));

const printTicket = (): void => {
    document.getElementById('ticket-frame')?.remove();

    const frame = document.createElement('iframe');
    frame.id = 'ticket-frame';
    frame.src = `${ticketUrl}?t=${Date.now()}`;
    frame.setAttribute('aria-hidden', 'true');
    frame.style.cssText = 'position:fixed;right:0;bottom:0;width:0;height:0;border:0;visibility:hidden';
    document.body.appendChild(frame);
};

// Al registrar la venta se imprime el ticket automáticamente (si esta computadora lo tiene activado).
onMounted(() => {
    if (props.justCreated && autoPrint.value && props.sale.status !== 'cancelled') {
        printTicket();
    }
});

const showCancel = ref(false);
const form = useForm({ reason: '' });

const submitCancel = () => {
    form.post(admin.sales.cancellation(props.sale.id).url, {
        preserveScroll: true,
        onSuccess: () => {
            showCancel.value = false;
            form.reset();
        },
    });
};

const reviewForm = useForm({ review_notes: '' });
const approve = () => reviewForm.post(admin.cancellations.approve(props.pendingRequestId!).url, { preserveScroll: true });
const reject = () => reviewForm.post(admin.cancellations.reject(props.pendingRequestId!).url, { preserveScroll: true });
</script>

<template>
    <Head :title="`Venta ${sale.folio}`" />

    <div class="admin-page">
        <div class="admin-page-header">
            <div>
                <p class="admin-page-eyebrow">Venta</p>
                <h1 class="admin-page-title">
                    {{ sale.folio }}
                    <span class="badge" :class="saleStatusBadge(sale.status)" style="vertical-align: middle">{{ statusLabel }}</span>
                </h1>
                <p class="admin-page-subtitle">{{ sale.branch?.name }} · {{ dateTime(sale.sold_at) }}</p>
            </div>
            <div class="admin-page-header-actions">
                <Link :href="admin.sales.index().url" class="admin-btn admin-btn-secondary"><ArrowLeft :size="14" /> Ventas</Link>
                <button type="button" class="admin-btn admin-btn-secondary" @click="printTicket"><Printer :size="14" /> Imprimir ticket</button>
                <a :href="admin.sales.pdf(sale.id).url" target="_blank" class="admin-btn admin-btn-secondary"><FileText :size="14" /> PDF</a>
                <Link :href="admin.pos.index().url" class="admin-btn admin-btn-primary"><Plus :size="14" /> Nueva venta</Link>
            </div>
        </div>

        <div v-if="justCreated" class="alert alert-ok" style="font-size: 14px">
            <strong>Venta registrada.</strong>
            Total {{ money(sale.total) }}
            <template v-if="Number(sale.change_given) > 0"> · <strong>Cambio a entregar: {{ money(sale.change_given) }}</strong></template>
        </div>

        <label class="auto-print">
            <input v-model="autoPrint" type="checkbox" />
            Imprimir el ticket automáticamente al cobrar en esta computadora
        </label>

        <div class="panel-grid">
            <div class="panel">
                <div class="panel-header"><h2 class="panel-title">Productos</h2></div>
                <div class="tbl-wrap">
                    <table class="tbl">
                        <thead>
                            <tr><th>Producto</th><th class="center">Cant.</th><th class="num">Precio</th><th class="num">Importe</th></tr>
                        </thead>
                        <tbody>
                            <tr v-for="item in sale.items" :key="item.id">
                                <td>
                                    {{ item.product?.name }}
                                    <span v-if="item.aroma" class="badge badge-purple" style="margin-left: 4px">{{ item.aroma.code }} · {{ item.aroma.name }}</span>
                                    <span v-if="item.is_gift" class="badge badge-green" style="margin-left: 4px">Obsequio</span>
                                    <div v-if="item.gift_reason" class="muted">Motivo: {{ item.gift_reason }}</div>
                                </td>
                                <td class="center">{{ item.quantity }}</td>
                                <td class="num">{{ money(item.unit_price) }}</td>
                                <td class="num">{{ money(item.subtotal) }}</td>
                            </tr>
                        </tbody>
                        <tfoot>
                            <tr><td colspan="3" class="num">Subtotal</td><td class="num">{{ money(sale.subtotal) }}</td></tr>
                            <tr v-if="Number(sale.discount) > 0"><td colspan="3" class="num">Descuento</td><td class="num">-{{ money(sale.discount) }}</td></tr>
                            <tr><td colspan="3" class="num">Total</td><td class="num">{{ money(sale.total) }}</td></tr>
                        </tfoot>
                    </table>
                </div>
            </div>

            <div>
                <div class="panel">
                    <div class="panel-header"><h2 class="panel-title">Datos de la venta</h2></div>
                    <div class="panel-body">
                        <dl class="dl">
                            <dt>Vendedor</dt><dd>{{ sale.seller?.name ?? '—' }}</dd>
                            <dt>Capturó</dt><dd>{{ sale.creator?.name ?? '—' }}</dd>
                            <dt>Cliente</dt><dd>{{ sale.customer_name || 'Público en general' }}</dd>
                            <dt>Sucursal</dt><dd>{{ sale.branch?.name }}</dd>
                            <dt>Cierre</dt><dd>{{ sale.cash_closing ? 'Incluida en cierre' : 'Pendiente de cierre' }}</dd>
                            <template v-if="sale.notes"><dt>Notas</dt><dd>{{ sale.notes }}</dd></template>
                            <template v-if="sale.status === 'cancelled'">
                                <dt>Cancelada</dt><dd>{{ dateTime(sale.cancelled_at) }} por {{ sale.canceller?.name }}</dd>
                            </template>
                        </dl>
                    </div>
                </div>

                <div class="panel">
                    <div class="panel-header"><h2 class="panel-title">Pagos</h2></div>
                    <table class="tbl">
                        <tbody>
                            <tr v-for="p in sale.payments" :key="p.id">
                                <td>{{ p.payment_method?.name }} <span v-if="p.reference" class="muted">Ref. {{ p.reference }}</span></td>
                                <td class="num">{{ money(p.amount) }}</td>
                            </tr>
                            <tr v-if="!sale.payments.length"><td class="muted" colspan="2">Sin cobro: el total fue de $0.</td></tr>
                            <tr v-if="sale.cash_received !== null">
                                <td class="muted">Efectivo recibido / cambio</td>
                                <td class="num">{{ money(sale.cash_received) }} / {{ money(sale.change_given) }}</td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        <!-- CANCELACIÓN -->
        <div class="panel">
            <div class="panel-header">
                <h2 class="panel-title">Cancelación</h2>
                <button v-if="can.requestCancel && !showCancel" type="button" class="admin-btn admin-btn-danger btn-sm" @click="showCancel = true">
                    <Ban :size="13" /> {{ can.approve ? 'Cancelar venta' : 'Solicitar cancelación' }}
                </button>
            </div>
            <div class="panel-body">
                <form v-if="showCancel" @submit.prevent="submitCancel">
                    <p class="muted" style="margin-bottom: 8px">
                        {{ can.approve
                            ? 'La venta se cancelará de inmediato y las piezas regresarán al inventario de la sucursal.'
                            : 'Se enviará una solicitud al SuperAdmin. Al aprobarse, las piezas regresan al inventario.' }}
                    </p>
                    <textarea v-model="form.reason" rows="3" class="admin-form-input admin-form-textarea" placeholder="Motivo de la cancelación" />
                    <p v-if="form.errors.reason" class="admin-form-error">{{ form.errors.reason }}</p>
                    <div style="display: flex; gap: 8px; margin-top: 10px">
                        <button type="button" class="admin-btn admin-btn-secondary" @click="showCancel = false">Volver</button>
                        <button type="submit" class="admin-btn admin-btn-danger" :disabled="form.processing">
                            {{ can.approve ? 'Confirmar cancelación' : 'Enviar solicitud' }}
                        </button>
                    </div>
                </form>

                <table v-if="sale.cancellation_requests.length" class="tbl" :style="showCancel ? 'margin-top:14px' : ''">
                    <thead><tr><th>Fecha</th><th>Solicitó</th><th>Motivo</th><th>Estado</th><th>Revisó</th></tr></thead>
                    <tbody>
                        <tr v-for="r in sale.cancellation_requests" :key="r.id">
                            <td>{{ dateTime(r.created_at) }}</td>
                            <td>{{ r.requester?.name }}</td>
                            <td>{{ r.reason }}</td>
                            <td><span class="badge" :class="requestStatus[r.status]?.badge">{{ requestStatus[r.status]?.label }}</span></td>
                            <td>
                                {{ r.reviewer?.name ?? '—' }}
                                <div v-if="r.review_notes" class="muted">{{ r.review_notes }}</div>
                            </td>
                        </tr>
                    </tbody>
                </table>
                <p v-else-if="!showCancel" class="muted">Sin solicitudes de cancelación.</p>

                <div v-if="pendingRequestId && can.approve" style="display: flex; gap: 8px; align-items: center; margin-top: 12px">
                    <input v-model="reviewForm.review_notes" type="text" class="admin-form-input" placeholder="Comentario (opcional)" style="max-width: 320px; height: 34px" />
                    <button type="button" class="admin-btn admin-btn-success btn-sm" :disabled="reviewForm.processing" @click="approve">Aprobar cancelación</button>
                    <button type="button" class="admin-btn admin-btn-secondary btn-sm" :disabled="reviewForm.processing" @click="reject">Rechazar</button>
                </div>
            </div>
        </div>
    </div>
</template>

<style scoped>
.auto-print {
    display: inline-flex;
    align-items: center;
    gap: 8px;
    margin-bottom: var(--card-gap);
    color: var(--sc-page-text-secondary);
    font-size: 12px;
    cursor: pointer;
}
</style>
