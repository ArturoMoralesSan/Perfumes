<script setup lang="ts">
import { router, usePage, usePoll } from '@inertiajs/vue3';
import { onClickOutside } from '@vueuse/core';
import { ArrowLeftRight, Bell, CircleCheck, CircleX, PackageX, TriangleAlert } from 'lucide-vue-next';
import Swal from 'sweetalert2';
import { computed, ref, watch } from 'vue';
import { toast } from 'vue-sonner';

import { dateTime, money } from '@/lib/pos';
import admin from '@/routes/admin';

type NotificationItem = {
    id: string;
    type: 'low_stock' | 'cancellation_requested' | 'cancellation_reviewed' | string;
    data: Record<string, any>;
    read_at: string | null;
    created_at: string;
};

type Summary = { unread: number; canApprove: boolean; canApproveTransfers: boolean; items: NotificationItem[] };

const page = usePage();
const summary = computed(() => page.props.notifications as Summary | null);
const unread = computed(() => summary.value?.unread ?? 0);
const items = computed(() => summary.value?.items ?? []);

const open = ref(false);
const root = ref<HTMLElement | null>(null);
onClickOutside(root, () => (open.value = false));

// Revisa nuevas notificaciones cada 30 s sin recargar la página.
usePoll(30000, { only: ['notifications'] }, { keepAlive: true });

// Aviso emergente cuando llegan nuevas.
const seen = new Set(items.value.map((n) => n.id));
watch(items, (list) => {
    list.filter((n) => !seen.has(n.id) && !n.read_at).forEach((n) => toast.warning(n.data.title, { description: n.data.message }));
    list.forEach((n) => seen.add(n.id));
});

const icon = (n: NotificationItem) => {
    if (n.type === 'low_stock') {
        return n.data.stock <= 0 ? PackageX : TriangleAlert;
    }

    if (n.type === 'cancellation_reviewed' || n.type === 'transfer_reviewed') {
        return n.data.status === 'approved' ? CircleCheck : CircleX;
    }

    if (n.type === 'transfer_requested') {
        return ArrowLeftRight;
    }

    return CircleX;
};

const iconClass = (n: NotificationItem) => {
    if (n.type === 'low_stock') {
        return n.data.stock <= 0 ? 'text-red-600' : 'text-amber-500';
    }

    if (n.type === 'cancellation_reviewed' || n.type === 'transfer_reviewed') {
        return n.data.status === 'approved' ? 'text-emerald-600' : 'text-red-600';
    }

    if (n.type === 'transfer_requested') {
        return 'text-sky-600';
    }

    return 'text-red-600';
};

const isRequest = (n: NotificationItem) => n.type === 'cancellation_requested' || n.type === 'transfer_requested';

const canReview = (n: NotificationItem) =>
    n.data.request_status === 'pending' &&
    ((n.type === 'cancellation_requested' && summary.value?.canApprove) || (n.type === 'transfer_requested' && summary.value?.canApproveTransfers));

const statusLabel = (n: NotificationItem) => {
    const female = n.type === 'cancellation_requested';
    const labels: Record<string, string> = female
        ? { approved: 'Aprobada', rejected: 'Rechazada', cancelled: 'Cancelada' }
        : { approved: 'Aprobado', rejected: 'Rechazado', cancelled: 'Cancelado' };

    return labels[n.data.request_status] ?? n.data.request_status;
};

const go = (n: NotificationItem) => {
    open.value = false;
    router.post(admin.notifications.read(n.id).url, { go: 1 });
};

const readAll = () => router.post(admin.notifications.readAll().url, {}, { preserveScroll: true, preserveState: true });

const review = async (n: NotificationItem, action: 'approve' | 'reject') => {
    const approve = action === 'approve';
    const transfer = n.type === 'transfer_requested';
    open.value = false;

    const what = transfer ? `el traspaso ${n.data.folio}` : `la cancelación de ${n.data.expense_id ? '' : 'la venta '}${n.data.folio}`;
    const html = transfer
        ? `<p style="margin:0 0 6px">${escapeHtml(n.data.message)}</p><p style="margin:0">${escapeHtml(n.data.detail ?? '')}</p>`
        : `<p style="margin:0 0 6px">Total: <b>${money(n.data.total)}</b></p><p style="margin:0">Motivo: ${escapeHtml(n.data.reason ?? '')}</p>`;

    const result = await Swal.fire({
        title: approve ? `¿Aprobar ${what}?` : `¿Rechazar ${what}?`,
        html,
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

    const url = transfer
        ? (approve ? admin.transfers.approve(n.data.transfer_id) : admin.transfers.reject(n.data.transfer_id)).url
        : (approve ? admin.cancellations.approve(n.data.request_id) : admin.cancellations.reject(n.data.request_id)).url;
    router.post(url, { review_notes: result.value || null }, { preserveScroll: true });
};

const escapeHtml = (s: string) => s.replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' })[c]!);
</script>

<template>
    <div v-if="summary" ref="root" class="relative">
        <button
            type="button"
            class="relative flex h-9 w-9 items-center justify-center rounded-[10px] hover:bg-sidebar-accent"
            :aria-label="`Notificaciones (${unread} sin leer)`"
            @click="open = !open"
        >
            <Bell class="h-5 w-5" />
            <span
                v-if="unread"
                class="absolute -top-0.5 -right-0.5 flex h-5 min-w-5 items-center justify-center rounded-full bg-red-600 px-1 text-[11px] font-semibold text-white"
            >
                {{ unread > 99 ? '99+' : unread }}
            </span>
        </button>

        <div
            v-if="open"
            class="absolute right-0 z-50 mt-2 w-[380px] max-w-[calc(100vw-2rem)] overflow-hidden rounded-[12px] border bg-popover text-popover-foreground shadow-lg"
        >
            <div class="flex items-center justify-between border-b px-4 py-3">
                <span class="font-semibold">Notificaciones</span>
                <button v-if="unread" type="button" class="text-xs text-primary hover:underline" @click="readAll">Marcar todas como leídas</button>
            </div>

            <div class="max-h-[420px] overflow-y-auto">
                <p v-if="!items.length" class="px-4 py-8 text-center text-sm text-muted-foreground">No tienes notificaciones.</p>

                <div
                    v-for="n in items"
                    :key="n.id"
                    class="flex gap-3 border-b px-4 py-3 last:border-b-0"
                    :class="n.read_at ? 'opacity-70' : 'bg-amber-50/60 dark:bg-amber-950/20'"
                >
                    <component :is="icon(n)" class="mt-0.5 h-5 w-5 shrink-0" :class="iconClass(n)" />

                    <div class="min-w-0 flex-1">
                        <button type="button" class="block w-full text-left" @click="go(n)">
                            <span class="block text-sm font-semibold">{{ n.data.title }}</span>
                            <span class="block text-sm">{{ n.data.message }}</span>
                            <span v-if="n.data.cause" class="block text-xs text-muted-foreground">Por: {{ n.data.cause }}</span>
                            <span v-if="n.data.detail" class="block text-xs text-muted-foreground">{{ n.data.detail }}</span>
                            <span v-if="n.data.reason" class="block truncate text-xs text-muted-foreground">{{ n.type === 'transfer_requested' ? 'Notas' : 'Motivo' }}: {{ n.data.reason }}</span>
                            <span v-if="n.data.review_notes" class="block truncate text-xs text-muted-foreground">Comentario: {{ n.data.review_notes }}</span>
                            <span class="mt-1 block text-xs text-muted-foreground">{{ dateTime(n.created_at) }}</span>
                        </button>

                        <div v-if="canReview(n)" class="mt-2 flex gap-2">
                            <button type="button" class="rounded-[8px] bg-emerald-600 px-3 py-1 text-xs font-medium text-white hover:bg-emerald-700" @click="review(n, 'approve')">
                                Aprobar
                            </button>
                            <button type="button" class="rounded-[8px] bg-red-600 px-3 py-1 text-xs font-medium text-white hover:bg-red-700" @click="review(n, 'reject')">
                                Rechazar
                            </button>
                        </div>
                        <span
                            v-else-if="isRequest(n) && n.data.request_status && n.data.request_status !== 'pending'"
                            class="mt-1 inline-block text-xs font-medium text-muted-foreground"
                        >
                            {{ statusLabel(n) }}
                        </span>
                    </div>
                </div>
            </div>
        </div>
    </div>
</template>
