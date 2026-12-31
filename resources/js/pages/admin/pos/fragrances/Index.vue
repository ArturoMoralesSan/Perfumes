<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import { ChevronDown, ChevronRight, Edit, FlaskConical, History, Plus, Trash2 } from 'lucide-vue-next';
import Swal from 'sweetalert2';
import { computed, reactive, ref } from 'vue';

import PageHeader from '@/components/admin/PageHeader.vue';
import EmptyState from '@/components/pos/EmptyState.vue';
import { applyFilters, num } from '@/lib/pos';
import admin from '@/routes/admin';

interface Bottle {
    id: number;
    aroma_id: number;
    location: string;
    grams: number;
    notes: string | null;
}

interface Row {
    id: number;
    code: string;
    name: string;
    gender: string;
    is_active: boolean;
    bottles: Bottle[];
    by_location: Record<string, number>;
    count: number;
    grams: number;
    pending: number;
}

const props = defineProps<{
    rows: Row[];
    locations: Record<string, string>;
    /** Lugares en el orden en que se usan; el primero siempre es "en_uso". */
    locationOrder: string[];
    genders: Record<string, string>;
    branches: { id: number; name: string }[];
    canAllBranches: boolean;
    branchId: number | null;
    filters: { search: string; gender: string; show: string; branch_id: number | null };
    summary: { bottles: number; grams: number; pending: number; empty: number };
    canEdit: boolean;
    canMovements: boolean;
    canCreateAroma: boolean;
    canEditAroma: boolean;
    canDeleteAroma: boolean;
}>();

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Panel', href: admin.dashboard() },
            { title: 'Fragancias', href: admin.fragranceStock.index() },
        ],
    },
});

const f = reactive({ ...props.filters });
const search = () => applyFilters(admin.fragranceStock.index().url, f);

/** Los terminados no llevan columna: se ven al abrir la fragancia. */
const columns = Object.fromEntries(Object.entries(props.locations).filter(([key]) => key !== 'terminado'));

const grams = (g: number): string => `${num(Math.round(g * 100) / 100)} g`;
/** Gramos que hay en cada lugar. */
const gramsAt = (r: Row, key: string): number => r.bottles.filter((b) => b.location === key).reduce((s, b) => s + Number(b.grams), 0);
const genderBadge: Record<string, string> = { M: 'badge-blue', F: 'badge-purple', MF: 'badge-green', X: 'badge-amber' };

/* ------- Filas abiertas ------- */
const open = ref<Set<number>>(new Set());
const toggle = (id: number): void => {
    const s = new Set(open.value);

    if (s.has(id)) {
        s.delete(id);
    } else {
        s.add(id);
    }

    open.value = s;
};

/* ------- Orden de uso de los lugares ------- */
const order = ref<string[]>([...props.locationOrder]);
const savedOrder = computed(() => props.locationOrder.join());
const orderChanged = computed(() => order.value.join() !== savedOrder.value);
const savingOrder = ref(false);

/** Los lugares se muestran siempre en el mismo sitio; lo que cambia es su número. */
const orderPlaces = props.locationOrder.filter((key) => key !== 'en_uso');

/** Al elegir un número ocupado, los dos lugares se intercambian. */
const setPosition = (key: string, e: Event): void => {
    const to = Number((e.target as HTMLSelectElement).value) - 1;
    const list = [...order.value];
    const from = list.indexOf(key);
    [list[from], list[to]] = [list[to], list[from]];
    order.value = list;
};

const saveOrder = (): void => {
    router.put(
        admin.fragranceStock.order().url,
        { order: order.value.filter((key) => key !== 'en_uso') },
        { ...opts, onStart: () => (savingOrder.value = true), onFinish: () => (savingOrder.value = false) },
    );
};

const opts = { preserveScroll: true, preserveState: true };

const actions = [
    ...(props.canMovements ? [{ label: 'Historial de gramos', href: admin.fragranceStock.movements().url, icon: History, variant: 'secondary' as const }] : []),
    ...(props.canCreateAroma ? [{ label: 'Nueva fragancia', href: admin.aromas.create().url, icon: Plus }] : []),
];

/* ------- Catálogo: eliminar fragancia ------- */
const destroyAroma = async (row: Row): Promise<void> => {
    const r = await Swal.fire({
        title: `¿Eliminar ${row.code} ${row.name}?`,
        text: 'Si ya tiene ventas solo se desactivará y dejará de salir en el punto de venta.',
        icon: 'warning',
        showCancelButton: true,
        confirmButtonText: 'Sí, continuar',
        cancelButtonText: 'Cancelar',
        reverseButtons: true,
    });

    if (r.isConfirmed) {
        router.delete(admin.aromas.destroy(row.id).url, opts);
    }
};
</script>

<template>
    <Head title="Fragancias" />

    <div class="admin-page">
        <PageHeader
            eyebrow="Inventario"
            title="Fragancias"
            subtitle="Clave, nombre y frascos de cada fragancia con los gramos que les quedan. M = caballero, F = dama, MF = unisex. Cada venta con fragancia descuenta sus gramos; si no alcanzan, el punto de venta no deja rellenar."
            :actions="actions"
        />

        <form class="pos-filters" @submit.prevent="search">
            <label v-if="canAllBranches">
                Sucursal
                <select v-model="f.branch_id" class="admin-form-input">
                    <option v-for="b in branches" :key="b.id" :value="b.id">{{ b.name }}</option>
                </select>
            </label>
            <label style="flex: 1">Buscar<input v-model="f.search" type="search" class="admin-form-input" placeholder="Clave o nombre" style="width: 100%" /></label>
            <label>
                Tipo
                <select v-model="f.gender" class="admin-form-input">
                    <option value="">Todos</option>
                    <option v-for="(label, key) in genders" :key="key" :value="key">{{ label }}</option>
                </select>
            </label>
            <label>
                Mostrar
                <select v-model="f.show" class="admin-form-input">
                    <option value="">Todas</option>
                    <option value="stock">Con gramos</option>
                    <option value="empty">Sin gramos (no se puede rellenar)</option>
                    <option value="pending">Frascos sin gramos capturados</option>
                    <option value="inactive">Fragancias inactivas</option>
                </select>
            </label>
            <button type="submit" class="admin-btn admin-btn-primary">Filtrar</button>
        </form>

        <div v-if="canEditAroma" class="pos-filters">
            <div style="flex: 1 1 100%">
                <strong>Orden de uso</strong>
                <p class="muted" style="margin: 2px 0 0">Cuando se termina el frasco en uso, se toma el siguiente según este orden, con todos sus gramos. Aplica a todas las fragancias. Si eliges un número que ya tiene otro lugar, se intercambian.</p>
            </div>
            <label>
                {{ locations.en_uso }}
                <select class="admin-form-input order-input" disabled><option>1</option></select>
            </label>
            <label v-for="key in orderPlaces" :key="key">
                {{ locations[key] }}
                <select class="admin-form-input order-input" :value="order.indexOf(key) + 1" @change="setPosition(key, $event)">
                    <option v-for="n in orderPlaces.length" :key="n" :value="n + 1">{{ n + 1 }}</option>
                </select>
            </label>
            <button type="button" class="admin-btn admin-btn-primary" :disabled="!orderChanged || savingOrder" @click="saveOrder">Guardar orden</button>
        </div>

        <div class="kpi-grid">
            <div class="kpi accent-blue"><div class="kpi-label">Frascos</div><div class="kpi-value">{{ num(summary.bottles) }}</div></div>
            <div class="kpi accent-green"><div class="kpi-label">Gramos en total</div><div class="kpi-value">{{ grams(summary.grams) }}</div></div>
            <div class="kpi accent-purple"><div class="kpi-label">Frascos sin gramos capturados</div><div class="kpi-value">{{ num(summary.pending) }}</div></div>
            <div class="kpi accent-red"><div class="kpi-label">Fragancias con frascos vacíos</div><div class="kpi-value">{{ num(summary.empty) }}</div></div>
        </div>

        <div v-if="summary.pending > 0 && canEdit" class="alert alert-warn" style="margin-bottom: 14px">
            Hay {{ summary.pending }} frascos con 0 g. Usa Editar (lápiz) en la fragancia, escribe los gramos que pesa cada frasco y guarda. Mientras tengan 0 g, esa fragancia no se puede rellenar.
        </div>

        <div class="panel">
            <div class="tbl-wrap">
                <table class="tbl">
                    <thead>
                        <tr>
                            <th class="caret"></th>
                            <th>Clave</th>
                            <th>Fragancia</th>
                            <th>Tipo</th>
                            <th v-for="(label, key) in columns" :key="key" class="num loc">{{ label }}</th>
                            <th class="num">Frascos</th>
                            <th class="num">Gramos</th>
                            <th v-if="canEditAroma || canDeleteAroma" class="num">Acciones</th>
                        </tr>
                    </thead>
                    <tbody>
                        <template v-for="r in rows" :key="r.id">
                            <tr class="frag-row" :class="{ 'row-low': r.bottles.length > 0 && r.grams <= 0 }" @click="toggle(r.id)">
                                <td class="caret"><component :is="open.has(r.id) ? ChevronDown : ChevronRight" :size="15" /></td>
                                <td><strong>{{ r.code }}</strong></td>
                                <td>
                                    {{ r.name }}
                                    <span v-if="!r.is_active" class="badge badge-red" style="margin-left: 6px">Inactiva</span>
                                    <span v-if="r.pending" class="badge badge-amber" style="margin-left: 6px">{{ r.pending }} sin gramos</span>
                                </td>
                                <td><span class="badge" :class="genderBadge[r.gender]">{{ genders[r.gender] }}</span></td>
                                <td v-for="(label, key) in columns" :key="key" class="num loc" :class="{ muted: !r.by_location[key] }">{{ r.by_location[key] || '—' }}<div v-if="gramsAt(r, String(key)) > 0" class="muted" style="white-space: nowrap">{{ grams(gramsAt(r, String(key))) }}</div></td>
                                <td class="num"><strong>{{ r.count }}</strong></td>
                                <td class="num">
                                    <strong v-if="r.grams > 0">{{ grams(r.grams) }}</strong>
                                    <span v-else class="badge badge-red">Sin stock</span>
                                </td>
                                <td v-if="canEditAroma || canDeleteAroma" class="num" style="white-space: nowrap" @click.stop>
                                    <Link v-if="canEditAroma" :href="admin.aromas.edit(r.id).url" class="admin-btn admin-btn-secondary btn-sm" title="Editar clave, nombre o tipo"><Edit :size="13" /></Link>
                                    <button v-if="canDeleteAroma" type="button" class="admin-btn admin-btn-secondary btn-sm" style="margin-left: 4px" title="Eliminar fragancia" @click="destroyAroma(r)"><Trash2 :size="13" /></button>
                                </td>
                            </tr>
                            <tr v-if="open.has(r.id)" class="frag-detail">
                                <td colspan="20">
                                    <div class="bottles">
                                        <table v-if="r.bottles.length" class="bottles-tbl">
                                            <thead>
                                                <tr><th>Frasco</th><th>Lugar</th><th class="num">Gramos</th><th>Notas</th></tr>
                                            </thead>
                                            <tbody>
                                                <tr v-for="(b, i) in r.bottles" :key="b.id">
                                                    <td>Frasco {{ i + 1 }}</td>
                                                    <td>{{ locations[b.location] ?? b.location }}</td>
                                                    <td class="num">
                                                        <strong v-if="b.grams > 0">{{ grams(b.grams) }}</strong>
                                                        <span v-else-if="b.location === 'terminado'" class="muted">0 g</span>
                                                        <span v-else class="badge badge-amber">Sin gramos</span>
                                                    </td>
                                                    <td class="muted">{{ b.notes || '—' }}</td>
                                                </tr>
                                            </tbody>
                                        </table>
                                        <p v-else class="muted" style="margin: 0">No hay frascos de esta fragancia.</p>
                                        <p v-if="canEditAroma && canEdit" class="muted" style="margin: 0">Para cambiar lugares o gramos, o agregar frascos, usa <strong>Editar</strong> (lápiz) en la fila.</p>
                                    </div>
                                </td>
                            </tr>
                        </template>
                        <tr v-if="!rows.length"><td colspan="20" class="tbl-empty-cell"><EmptyState :icon="FlaskConical" text="No hay fragancias" sub="Las fragancias y sus frascos aparecerán aquí." /></td></tr>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</template>

<style scoped>
.pos-filters .order-input {
    min-width: 96px;
}

.frag-row {
    cursor: pointer;
}

/* Que la tabla quepa completa (con Acciones) sin desplazarse a los lados. */
.tbl th.loc,
.tbl td.loc {
    padding-left: 6px !important;
    padding-right: 6px !important;
}

.tbl th.loc {
    max-width: 78px;
    white-space: normal !important;
    line-height: 1.25;
}

.tbl .caret {
    width: 28px;
    padding-left: 12px !important;
    padding-right: 0 !important;
}

.frag-detail > td {
    padding: 0 !important;
    background: #f6f8fb;
}

.bottles {
    display: flex;
    flex-direction: column;
    gap: 10px;
    padding: 14px 20px 16px 48px;
}

.bottles-tbl {
    width: 100%;
    max-width: 760px;
    border-collapse: separate;
    border-spacing: 0;
    border: 1px solid var(--sc-page-border);
    border-radius: 10px;
    background: #fff;
    overflow: hidden;
    font-size: 13px;
}

.bottles-tbl th,
.bottles-tbl td {
    padding: 9px 14px;
    text-align: left;
    border-bottom: 1px solid var(--sc-page-border-soft, #eef0f3);
}

.bottles-tbl th {
    background: #fbfcfd;
    font-size: 12px;
    font-weight: 650;
}

.bottles-tbl tr:last-child td {
    border-bottom: 0;
}

.bottles-tbl .num {
    text-align: right;
}
</style>
