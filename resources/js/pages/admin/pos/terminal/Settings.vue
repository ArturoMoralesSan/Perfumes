<script setup lang="ts">
import { Head, router, usePage } from '@inertiajs/vue3';
import { CheckCircle2, CircleAlert, Copy, RefreshCw } from 'lucide-vue-next';
import { computed, reactive } from 'vue';

import PageHeader from '@/components/admin/PageHeader.vue';
import { dateTime, money } from '@/lib/pos';
import admin from '@/routes/admin';

interface BranchRow {
    id: number;
    name: string;
    is_active: boolean;
    mp_terminal_id: string | null;
    mp_terminal_enabled: boolean;
}

interface MpTerminal {
    id: string;
    pos_id: number | string;
    store_id: string;
    external_pos_id: string | null;
    operating_mode: string;
}

const props = defineProps<{
    configured: boolean;
    webhookConfigured: boolean;
    webhookUrl: string;
    branches: BranchRow[];
    terminals: { items: MpTerminal[]; error: string | null } | null;
    unlinked: any[];
}>();

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Panel', href: admin.dashboard() },
            { title: 'Terminal Mercado Pago', href: admin.terminal.settings() },
        ],
    },
});

const page = usePage();
const error = computed(() => (page.props.errors as Record<string, string>)?.terminal);

// ID de terminal editable por sucursal
const ids = reactive<Record<number, string>>(Object.fromEntries(props.branches.map((b) => [b.id, b.mp_terminal_id ?? ''])));

const save = (b: BranchRow, enabled: boolean): void => {
    router.put(admin.terminal.branch(b.id).url, { mp_terminal_id: ids[b.id] || null, mp_terminal_enabled: enabled }, { preserveScroll: true });
};

const loadTerminals = (): void => {
    router.reload({ data: { load: 1 }, only: ['terminals'] });
};

const setPdv = (t: MpTerminal): void => {
    router.post(admin.terminal.pdv().url, { terminal_id: t.id }, { preserveScroll: true, onSuccess: loadTerminals });
};

const copy = (text: string): void => {
    navigator.clipboard?.writeText(text);
};

const steps = computed(() => [
    { done: props.configured, text: 'Access Token de producción en .env (MERCADOPAGO_POINT_ACCESS_TOKEN)' },
    { done: props.webhookConfigured, text: 'Webhook "Order (Mercado Pago)" configurado y su clave en .env (MERCADOPAGO_POINT_WEBHOOK_SECRET)' },
    { done: !!props.terminals?.items.some((t) => t.operating_mode === 'PDV'), text: 'Terminal vinculada a la cuenta y en modo PDV' },
    { done: props.branches.some((b) => b.mp_terminal_enabled), text: 'Terminal asignada y activada en una sucursal' },
]);
</script>

<template>
    <Head title="Terminal Mercado Pago" />

    <div class="admin-page">
        <PageHeader
            eyebrow="Administración"
            title="Terminal Mercado Pago"
            subtitle="Cobra con tarjeta directo desde el punto de venta: el importe se manda a la terminal Point y la venta se registra al aprobarse el pago."
        />

        <div v-if="error" class="alert alert-error">{{ error }}</div>

        <div class="panel-grid">
            <div class="panel">
                <div class="panel-header"><h2 class="panel-title">Pasos para activar</h2></div>
                <div class="panel-body">
                    <ol class="mp-steps">
                        <li v-for="(s, i) in steps" :key="i" :class="{ done: s.done }">
                            <component :is="s.done ? CheckCircle2 : CircleAlert" :size="16" />
                            <span>{{ s.text }}</span>
                        </li>
                    </ol>
                </div>
            </div>

            <div class="panel">
                <div class="panel-header"><h2 class="panel-title">Datos para Mercado Pago</h2></div>
                <div class="panel-body">
                    <dl class="dl">
                        <dt>Access Token</dt>
                        <dd>
                            <span class="badge" :class="configured ? 'badge-green' : 'badge-amber'">{{ configured ? 'Configurado' : 'Pendiente' }}</span>
                        </dd>
                        <dt>Clave del webhook</dt>
                        <dd>
                            <span class="badge" :class="webhookConfigured ? 'badge-green' : 'badge-amber'">{{ webhookConfigured ? 'Configurada' : 'Pendiente' }}</span>
                        </dd>
                        <dt>URL del webhook</dt>
                        <dd class="mp-url">
                            <code>{{ webhookUrl }}</code>
                            <button type="button" class="admin-btn admin-btn-secondary btn-sm" title="Copiar" @click="copy(webhookUrl)"><Copy :size="13" /></button>
                        </dd>
                    </dl>
                    <p class="muted mp-note">
                        En Mercado Pago Developers → Tus integraciones → Webhooks, pega esta URL (debe ser HTTPS y pública) y marca el evento
                        <strong>Order (Mercado Pago)</strong>. Las credenciales nunca se guardan en la base de datos, solo en el archivo .env del servidor.
                    </p>
                </div>
            </div>
        </div>

        <div class="panel">
            <div class="panel-header">
                <h2 class="panel-title">Terminales de la cuenta</h2>
                <button type="button" class="admin-btn admin-btn-secondary btn-sm" :disabled="!configured" @click="loadTerminals">
                    <RefreshCw :size="13" /> Consultar en Mercado Pago
                </button>
            </div>
            <div v-if="terminals?.error" class="panel-body"><div class="alert alert-error mp-flush">{{ terminals.error }}</div></div>
            <div class="tbl-wrap">
                <table class="tbl">
                    <thead><tr><th>ID de terminal</th><th>Caja (POS)</th><th>Modo</th><th class="num">Acciones</th></tr></thead>
                    <tbody>
                        <tr v-for="t in terminals?.items ?? []" :key="t.id">
                            <td>
                                <code>{{ t.id }}</code>
                                <button type="button" class="admin-btn admin-btn-secondary btn-sm mp-inline" title="Copiar" @click="copy(t.id)"><Copy :size="12" /></button>
                            </td>
                            <td>{{ t.external_pos_id || t.pos_id }}</td>
                            <td><span class="badge" :class="t.operating_mode === 'PDV' ? 'badge-green' : 'badge-amber'">{{ t.operating_mode }}</span></td>
                            <td class="num">
                                <button v-if="t.operating_mode !== 'PDV'" type="button" class="admin-btn admin-btn-primary btn-sm" @click="setPdv(t)">Pasar a modo PDV</button>
                            </td>
                        </tr>
                        <tr v-if="!terminals?.items?.length">
                            <td colspan="4" class="tbl-empty">
                                {{ configured ? 'Presiona “Consultar en Mercado Pago” para ver tus terminales.' : 'Configura el Access Token para consultar tus terminales.' }}
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>

        <div class="panel">
            <div class="panel-header"><h2 class="panel-title">Terminal por sucursal</h2></div>
            <div class="tbl-wrap">
                <table class="tbl">
                    <thead><tr><th>Sucursal</th><th>ID de terminal</th><th>Estado</th><th class="num">Acciones</th></tr></thead>
                    <tbody>
                        <tr v-for="b in branches" :key="b.id">
                            <td>
                                <strong>{{ b.name }}</strong>
                                <span v-if="!b.is_active" class="badge mp-inline">Inactiva</span>
                            </td>
                            <td><input v-model="ids[b.id]" type="text" class="admin-form-input mp-id" placeholder="NEWLAND_N950__N950NCB..." /></td>
                            <td>
                                <span class="badge" :class="b.mp_terminal_enabled ? 'badge-green' : ''">{{ b.mp_terminal_enabled ? 'Activa en el punto de venta' : 'Desactivada' }}</span>
                            </td>
                            <td class="num mp-row-actions">
                                <button type="button" class="admin-btn admin-btn-secondary btn-sm" @click="save(b, b.mp_terminal_enabled)">Guardar</button>
                                <button v-if="!b.mp_terminal_enabled" type="button" class="admin-btn admin-btn-success btn-sm" :disabled="!configured || !ids[b.id]" @click="save(b, true)">Activar</button>
                                <button v-else type="button" class="admin-btn admin-btn-danger btn-sm" @click="save(b, false)">Desactivar</button>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>

        <div class="panel">
            <div class="panel-header">
                <h2 class="panel-title">Cobros aprobados sin venta</h2>
                <span class="muted">Pagos que pasaron en la terminal pero la venta no se registró. Revísalos y, si aplica, devuélvelos desde Mercado Pago.</span>
            </div>
            <div class="tbl-wrap">
                <table class="tbl">
                    <thead><tr><th>Fecha</th><th>Sucursal</th><th>Usuario</th><th>Referencia</th><th class="num">Importe</th></tr></thead>
                    <tbody>
                        <tr v-for="u in unlinked" :key="u.id">
                            <td>{{ dateTime(u.paid_at ?? u.created_at) }}</td>
                            <td>{{ u.branch?.name }}</td>
                            <td>{{ u.user?.name }}</td>
                            <td><code>{{ u.payment_id || u.order_id }}</code></td>
                            <td class="num">{{ money(u.amount) }}</td>
                        </tr>
                        <tr v-if="!unlinked.length"><td colspan="5" class="tbl-empty">Todo en orden: no hay cobros sin venta.</td></tr>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</template>

<style scoped>
.mp-steps {
    display: flex;
    flex-direction: column;
    gap: 10px;
    margin: 0;
    padding: 0;
    list-style: none;
    font-size: 12px;
}

.mp-steps li {
    display: flex;
    align-items: flex-start;
    gap: 8px;
    color: #b26a00;
}

.mp-steps li.done {
    color: #0f8a72;
}

.mp-steps li span {
    color: var(--sc-page-text);
}

.mp-url {
    display: flex;
    align-items: center;
    gap: 6px;
    min-width: 0;
}

.mp-url code {
    overflow: hidden;
    font-size: 11px;
    text-overflow: ellipsis;
    white-space: nowrap;
}

.mp-note {
    margin: 14px 0 0;
    line-height: 1.5;
}

.mp-inline {
    margin-left: 6px;
}

.mp-id {
    width: 100%;
    min-width: 240px;
    height: 34px;
    font-size: 12px;
}

.mp-row-actions {
    white-space: nowrap;
}

.mp-row-actions > * + * {
    margin-left: 6px;
}

.mp-flush {
    margin: 0;
}
</style>
