<script setup lang="ts">
import { Head, Link, usePage, usePoll } from '@inertiajs/vue3';
import {
    AlertTriangle,
    ArrowDown,
    ArrowDownRight,
    ArrowLeftRight,
    ArrowRight,
    ArrowUpRight,
    Ban,
    Banknote,
    Calculator,
    CreditCard,
    Download,
    FileText,
    Landmark,
    Package,
    PackageCheck,
    Receipt,
    Scale,
    ScanBarcode,
    Search,
    SearchX,
    ShoppingBag,
    SprayCan,
    UsersRound,
    Wallet,
} from 'lucide-vue-next';
import { computed, onBeforeUnmount, reactive, ref, watch } from 'vue';

import CountUp from '@/components/pos/CountUp.vue';
import EmptyState from '@/components/pos/EmptyState.vue';
import GiftsPanel from '@/components/pos/GiftsPanel.vue';
import SalesChart from '@/components/pos/SalesChart.vue';
import { applyFilters, dateOnly, fixRange, isoDate, money, num } from '@/lib/pos';
import admin from '@/routes/admin';

const props = defineProps<{
    filters: { branch_id: number | null; seller_id: number | null; from: string; to: string };
    isToday: boolean;
    totals: Record<string, number>;
    previous?: { from: string; to: string; total: number; sales: number };
    chart: { by: 'hour' | 'day'; points: { label: string; sales: number; total: number }[] };
    bySeller: any[];
    byProduct: any[];
    byAroma: any[];
    gifts: { product: string; unit: string; aroma: string | null; seller: string; quantity: number; grams: number }[];
    byPayment: { name: string; code: string; count: number; total: number }[];
    perBranch: any[];
    lowStock: { product: string; branch: string; stock: number; min_stock: number }[];
    pending: { cancellations: number; transfers: number };
    branches: { id: number; name: string }[];
    canAllBranches: boolean;
    canReports: boolean;
    sellers: { id: number; name: string }[];
    hasBranch: boolean;
}>();

defineOptions({
    layout: {
        breadcrumbs: [{ title: 'Panel', href: admin.dashboard() }],
    },
});

/* ---------- Filtros ---------- */

const f = reactive({ ...props.filters });
const loading = ref(false);
const search = () =>
    applyFilters(admin.dashboard().url, f, {
        onStart: () => (loading.value = true),
        onFinish: () => (loading.value = false),
    });

// Mientras se escribe una fecha no válida no se busca; al salir del campo se corrige.
const onFrom = () => {
    if (f.from && f.from <= isoDate()) {
        fixRange(f);
        search();
    }
};
const onTo = () => {
    if (f.to && f.to >= f.from) {
        search();
    }
};
const onRangeBlur = () => {
    f.from ||= props.filters.from;
    f.to ||= props.filters.to;
    fixRange(f);

    if (f.from !== props.filters.from || f.to !== props.filters.to) {
        search();
    }
};

type Range = 'today' | 'week' | 'month';
const rangeStart = (range: Range) => {
    const start = new Date();

    if (range === 'week') {
        start.setDate(start.getDate() - ((start.getDay() + 6) % 7));
    } else if (range === 'month') {
        start.setDate(1);
    }

    return isoDate(start);
};
// En lunes "Hoy" y "Semana" son las mismas fechas (igual "Mes" el día 1): se señala el botón elegido.
const chosenRange = ref<Range | null>(null);
const setRange = (range: Range) => {
    chosenRange.value = range;
    f.from = rangeStart(range);
    f.to = isoDate();
    search();
};
const activeRange = computed(() => {
    if (props.filters.to !== isoDate()) {
        return null;
    }

    const matches = (['today', 'week', 'month'] as const).filter((r) => rangeStart(r) === props.filters.from);

    return matches.find((r) => r === chosenRange.value) ?? matches[0] ?? null;
});

/* ---------- Encabezado ---------- */

const page = usePage<{ auth: { user: { name: string } | null } }>();
const firstName = computed(() => page.props.auth?.user?.name?.split(' ')[0] ?? '');
const greeting = computed(() => {
    const h = new Date().getHours();

    return h < 12 ? 'Buenos días' : h < 19 ? 'Buenas tardes' : 'Buenas noches';
});

const singleDay = computed(() => props.filters.from === props.filters.to);
const period = computed(() => (singleDay.value ? dateOnly(props.filters.from) : `${dateOnly(props.filters.from)} al ${dateOnly(props.filters.to)}`));
const when = computed(() => (props.isToday ? 'hoy' : 'en el periodo'));

/* ---------- En vivo: hoy se actualiza solo cada minuto ---------- */

const updatedAt = ref(new Date());
const live = usePoll(
    60_000,
    {
        only: ['totals', 'previous', 'chart', 'bySeller', 'byProduct', 'byAroma', 'gifts', 'byPayment', 'perBranch', 'lowStock', 'pending'],
        onSuccess: () => (updatedAt.value = new Date()),
    },
    { autoStart: false },
);
watch(
    () => props.isToday,
    (today) => (today ? live.start() : live.stop()),
    { immediate: true },
);
watch(
    () => props.filters,
    () => (updatedAt.value = new Date()),
);
onBeforeUnmount(() => live.stop());
const updatedLabel = computed(() => updatedAt.value.toLocaleTimeString('es-MX', { hour: '2-digit', minute: '2-digit' }));

/* ---------- KPIs ---------- */

const avgTicket = computed(() => (props.totals.sales ? props.totals.total / props.totals.sales : 0));
const delta = computed(() => {
    const prev = Number(props.previous?.total ?? 0);

    if (prev <= 0) {
        return null;
    }

    return ((Number(props.totals.total) - prev) / prev) * 100;
});
const compareWith = computed(() => {
    if (props.isToday) {
        return 'ayer a esta hora';
    }

    return singleDay.value ? 'el día anterior' : 'el periodo anterior';
});

const share = (value: number, of = props.totals.total) => (of > 0 ? (Number(value) / of) * 100 : 0);
const pct = (value: number, of?: number) => (Number(of ?? props.totals.total) > 0 ? share(value, of).toFixed(1) + '%' : '—');

/* ---------- Formas de pago ---------- */

const payColors: Record<string, string> = { cash: '#182962', card: '#006cff', transfer: '#8fb7ff' };
const fallbackColors = ['#5b6bb5', '#c3cad6', '#12a07f'];
const payments = computed(() => {
    const paidTotal = props.byPayment.reduce((a, p) => a + Number(p.total), 0);

    return props.byPayment.map((p, i) => ({
        ...p,
        total: Number(p.total),
        color: payColors[p.code] ?? fallbackColors[i % fallbackColors.length],
        share: paidTotal > 0 ? (Number(p.total) / paidTotal) * 100 : 0,
    }));
});

const payIcons: Record<string, unknown> = { cash: Banknote, card: CreditCard, transfer: Landmark };
const payIcon = (code: string) => payIcons[code] ?? Wallet;

/* ---------- Qué se vendió: perfume (envase), relleno, báscula y otros ---------- */

const kinds = computed(() => {
    const base = {
        perfume: { key: 'perfume', label: 'Perfumes con envase', unit: 'piezas', total: 0, qty: 0 },
        refill: { key: 'refill', label: 'Rellenos', unit: 'rellenos', total: 0, qty: 0 },
        grams: { key: 'grams', label: 'Fragancia en báscula', unit: 'gramos', total: 0, qty: 0 },
        other: { key: 'other', label: 'Otros productos', unit: 'piezas', total: 0, qty: 0 },
    };

    props.byProduct.forEach((p) => {
        const category = String(p.category ?? '').toLowerCase();
        const kind = p.unit === 'g' ? base.grams : category === 'rellenos' ? base.refill : category.startsWith('perfume') ? base.perfume : base.other;
        kind.total += Number(p.total);
        kind.qty += Number(p.units);
    });

    return Object.values(base).filter((k) => k.key !== 'other' || k.total > 0);
});

/* ---------- Rankings ---------- */

const initials = (name: string) =>
    name
        .split(' ')
        .filter(Boolean)
        .slice(0, 2)
        .map((w) => w[0]?.toUpperCase())
        .join('');
const topSeller = computed(() => Math.max(...props.bySeller.map((s) => Number(s.total)), 0));

const showAllProducts = ref(false);
const topProductUnits = computed(() => Math.max(...props.byProduct.map((p) => Number(p.units)), 0));
const products = computed(() => (showAllProducts.value ? props.byProduct : props.byProduct.slice(0, 8)));

const aromaQuery = ref('');
const genderFilter = ref<'' | 'M' | 'F' | 'MF'>('');
const aromaSort = ref<'total' | 'units' | 'grams'>('total');
const aromas = computed(() => {
    const q = aromaQuery.value.trim().toLowerCase();

    return props.byAroma
        .filter((a) => (!genderFilter.value || a.gender === genderFilter.value) && (!q || `${a.code} ${a.name}`.toLowerCase().includes(q)))
        .sort((x, y) => Number(y[aromaSort.value]) - Number(x[aromaSort.value]));
});
const aromaTotals = computed(() =>
    aromas.value.reduce(
        (t, a) => ({ units: t.units + Number(a.units), grams: t.grams + Number(a.grams), total: t.total + Number(a.total) }),
        { units: 0, grams: 0, total: 0 },
    ),
);
const topAroma = computed(() => Math.max(...props.byAroma.map((a) => Number(a.total)), 0));
const genders: Record<string, string> = { M: 'Caballero', F: 'Dama', MF: 'Unisex' };

const stockLevel = (l: { stock: number; min_stock: number }) => (l.min_stock > 0 ? Math.max(0, Math.min(100, (l.stock / l.min_stock) * 100)) : 0);

/* ---------- Exportar ---------- */

const filterQuery = (extra: Record<string, unknown> = {}) => {
    const query: Record<string, string> = {};
    Object.entries({ ...props.filters, ...extra }).forEach(([k, v]) => {
        if (v !== null && v !== undefined && v !== '') {
            query[k] = String(v);
        }
    });

    return query;
};
const exportUrl = computed(() => admin.reports.export({ query: filterQuery() }).url);
// PDF de vendedores (todos o uno) y de lo más vendido (todo o un producto), con los filtros actuales.
const pdfUrl = (type: 'sellers' | 'products', extra: Record<string, unknown> = {}) => admin.reports.pdf({ query: filterQuery({ type, ...extra }) }).url;
</script>

<template>
    <Head title="Panel" />

    <div class="admin-page dash" :class="{ 'is-loading': loading }">
        <!-- Encabezado -->
        <header class="dash-head">
            <div>
                <p class="admin-page-eyebrow dash-eyebrow">
                    <span v-if="isToday" class="live-dot" title="Se actualiza cada minuto" />
                    <template v-if="isToday">En vivo · {{ updatedLabel }} · </template>{{ period }}
                </p>
                <h1 class="admin-page-title">
                    <template v-if="isToday">{{ greeting }}<template v-if="firstName">, <span class="dash-name">{{ firstName }}</span></template></template>
                    <template v-else>Resumen de ventas</template>
                </h1>
                <p class="dash-lead">{{ isToday ? 'Así va el día en tienda.' : 'Ventas, pagos y existencias del periodo.' }}</p>
            </div>
            <div class="admin-page-header-actions">
                <Link :href="admin.closings.create().url" class="admin-btn admin-btn-secondary"><Calculator :size="14" /> Cierre del día</Link>
                <Link :href="admin.pos.index().url" class="admin-btn admin-btn-primary"><ScanBarcode :size="14" /> Punto de venta</Link>
            </div>
        </header>

        <div v-if="!hasBranch" class="alert alert-warn">Tu usuario no tiene sucursal asignada. Pide al administrador que te asigne una.</div>

        <!-- Filtros -->
        <form v-if="canReports || (canAllBranches && branches.length > 1)" class="dash-filters" @submit.prevent="search">
            <div v-if="canReports" class="seg">
                <button type="button" :class="{ on: activeRange === 'today' }" @click="setRange('today')">Hoy</button>
                <button type="button" :class="{ on: activeRange === 'week' }" @click="setRange('week')">Semana</button>
                <button type="button" :class="{ on: activeRange === 'month' }" @click="setRange('month')">Mes</button>
            </div>
            <template v-if="canReports">
                <div class="dash-range">
                    <input v-model="f.from" type="date" :max="isoDate()" aria-label="Desde" @change="onFrom" @blur="onRangeBlur" />
                    <span>—</span>
                    <input v-model="f.to" type="date" :min="f.from" aria-label="Hasta" @change="onTo" @blur="onRangeBlur" />
                </div>
            </template>
            <select v-if="canAllBranches && branches.length > 1" v-model="f.branch_id" class="dash-select" aria-label="Sucursal" @change="search">
                <option :value="null">Todas las sucursales</option>
                <option v-for="b in branches" :key="b.id" :value="b.id">{{ b.name }}</option>
            </select>
            <select v-if="canReports" v-model="f.seller_id" class="dash-select" aria-label="Vendedor" @change="search">
                <option :value="null">Todos los vendedores</option>
                <option v-for="s in sellers" :key="s.id" :value="s.id">{{ s.name }}</option>
            </select>
            <div v-if="canReports" class="dash-exports">
                <a :href="pdfUrl('sellers')" target="_blank" class="icon-btn" title="PDF de vendedores"><FileText :size="15" /><span>Vendedores</span></a>
                <a :href="pdfUrl('products')" target="_blank" class="icon-btn" title="PDF de lo más vendido"><FileText :size="15" /><span>Más vendido</span></a>
                <a :href="exportUrl" class="icon-btn" title="Descargar CSV"><Download :size="15" /><span>CSV</span></a>
            </div>
        </form>

        <!-- Pendientes -->
        <div v-if="pending.cancellations || pending.transfers" class="dash-notices">
            <Link v-if="pending.cancellations" :href="admin.cancellations.index({ query: { status: 'pending' } }).url" class="notice">
                <span class="notice-icon"><Ban :size="15" /></span>
                <span><strong>{{ pending.cancellations }}</strong> {{ pending.cancellations === 1 ? 'cancelación pendiente' : 'cancelaciones pendientes' }}</span>
                <ArrowRight :size="14" class="notice-go" />
            </Link>
            <Link v-if="pending.transfers" :href="admin.transfers.index({ query: { status: 'pending' } }).url" class="notice">
                <span class="notice-icon"><ArrowLeftRight :size="15" /></span>
                <span><strong>{{ pending.transfers }}</strong> {{ pending.transfers === 1 ? 'traspaso por aprobar' : 'traspasos por aprobar' }}</span>
                <ArrowRight :size="14" class="notice-go" />
            </Link>
        </div>

        <!-- Resumen: lo más importante primero -->
        <section class="dash-kpis">
            <div class="dash-card hero">
                <svg class="hero-bottle" viewBox="0 0 64 90" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linejoin="round" aria-hidden="true">
                    <rect x="25" y="4" width="14" height="10" rx="2" />
                    <path d="M28 14v6h8v-6" />
                    <path d="M20 20h24a8 8 0 0 1 8 8v48a10 10 0 0 1-10 10H22a10 10 0 0 1-10-10V28a8 8 0 0 1 8-8Z" />
                    <path class="hero-bottle-liquid" d="M13 50h38v26a9 9 0 0 1-9 9H22a9 9 0 0 1-9-9Z" fill="currentColor" stroke="none" />
                </svg>
                <span class="hero-mist" aria-hidden="true"><i /><i /><i /></span>
                <span class="hero-label">Vendido {{ when }}</span>
                <div class="hero-value"><CountUp :value="totals.total" :format="money" /></div>
                <div class="hero-compare">
                    <span v-if="delta !== null" class="delta" :class="delta >= 0 ? 'up' : 'down'">
                        <component :is="delta >= 0 ? ArrowUpRight : ArrowDownRight" :size="13" />
                        {{ Math.abs(delta).toFixed(0) }}% {{ delta >= 0 ? 'más' : 'menos' }}
                    </span>
                    <span>{{ delta !== null ? `que ${compareWith} (${money(previous?.total ?? 0)})` : `Sin ventas ${compareWith} para comparar` }}</span>
                </div>
            </div>

            <div class="dash-stats">
                <div class="dash-card stat">
                    <span class="stat-icon"><Receipt :size="18" /></span>
                    <div>
                        <div class="mini-label">Ventas</div>
                        <div class="stat-sub">Tickets cobrados</div>
                    </div>
                    <div class="stat-value"><CountUp :value="totals.sales" /></div>
                </div>
                <div class="dash-card stat">
                    <span class="stat-icon"><ShoppingBag :size="18" /></span>
                    <div>
                        <div class="mini-label">Ticket promedio</div>
                        <div class="stat-sub">Gasto por cliente</div>
                    </div>
                    <div class="stat-value"><CountUp :value="avgTicket" :format="money" /></div>
                </div>
                <div class="dash-card stat" :class="{ 'is-alert': totals.cancelled > 0 }">
                    <span class="stat-icon"><Ban :size="18" /></span>
                    <div>
                        <div class="mini-label">Canceladas</div>
                        <div class="stat-sub">{{ totals.discount > 0 ? `Descuentos: ${money(totals.discount)}` : 'Sin descuentos' }}</div>
                    </div>
                    <div class="stat-value"><CountUp :value="totals.cancelled" /></div>
                </div>
            </div>
        </section>

        <!-- Qué se vendió: perfume, relleno, báscula, otros -->
        <section class="panel dash-card kinds-card">
            <div class="panel-header">
                <div class="dash-heading">
                    <span class="stat-icon"><ShoppingBag :size="18" /></span>
                    <div>
                        <h2 class="panel-title">¿Qué se vendió {{ when }}?</h2>
                        <p class="dash-card-sub">Importe y cantidad de cada tipo de venta</p>
                    </div>
                </div>
            </div>
            <EmptyState v-if="!totals.total" :icon="ShoppingBag" :text="`Aún no hay ventas ${when}`" sub="Aquí verás cuánto se vendió de perfumes, rellenos y báscula." />
            <div v-else class="kinds">
                <div v-for="k in kinds" :key="k.key" class="kind" :class="['kind-' + k.key, { empty: !k.total }]">
                    <span class="kind-icon">
                        <svg v-if="k.key === 'perfume'" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round">
                            <rect x="10" y="2.5" width="4" height="3" rx="0.8" />
                            <path d="M10.5 5.5v2h3v-2" />
                            <rect x="6" y="7.5" width="12" height="14" rx="3" />
                            <path class="mist" d="M17 3.5h1.5M17.5 1.8l1 .7M17.5 5.2l1-.7" />
                        </svg>
                        <svg v-else-if="k.key === 'refill'" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round">
                            <path d="M12 3s-5 5.6-5 9.5a5 5 0 0 0 10 0C17 8.6 12 3 12 3Z" />
                            <path class="drop" d="M12 20.5v1.5" />
                        </svg>
                        <Scale v-else-if="k.key === 'grams'" :size="20" :stroke-width="1.7" />
                        <ShoppingBag v-else :size="20" :stroke-width="1.7" />
                    </span>
                    <div class="kind-body">
                        <div class="kind-name">{{ k.label }}</div>
                        <div class="kind-total">{{ money(k.total) }}</div>
                        <div class="kind-meta">
                            <span>{{ num(k.qty) }} {{ k.unit }}</span>
                            <span>{{ pct(k.total) }} del total</span>
                        </div>
                        <div class="bar thin"><span :style="{ width: share(k.total) + '%' }" /></div>
                    </div>
                </div>
            </div>
        </section>

        <!-- Gráfica y formas de pago -->
        <section class="dash-grid wide-left">
            <SalesChart :by="chart.by" :points="chart.points" />

            <div class="panel dash-card pay">
                <div class="panel-header">
                    <div class="dash-heading">
                        <span class="stat-icon"><Wallet :size="18" /></span>
                        <div>
                            <h2 class="panel-title">Cómo pagaron</h2>
                            <p class="dash-card-sub">Lo cobrado por cada forma de pago</p>
                        </div>
                    </div>
                </div>
                <div class="pay-body">
                    <div class="pay-bar" :class="{ empty: !payments.length }">
                        <span v-for="p in payments" :key="p.code" :style="{ width: p.share + '%', background: p.color }" :title="`${p.name} · ${p.share.toFixed(1)}%`" />
                    </div>
                    <ul class="pay-list">
                        <li v-for="p in payments" :key="p.code">
                            <span class="pay-icon" :style="{ color: p.color }"><component :is="payIcon(p.code)" :size="16" /></span>
                            <span class="pay-name">{{ p.name }}<small>{{ p.count }} {{ Number(p.count) === 1 ? 'pago' : 'pagos' }}</small></span>
                            <span class="pay-amount">{{ money(p.total) }}<small>{{ p.share.toFixed(0) }}%</small></span>
                        </li>
                        <li v-if="!payments.length" class="rank-empty"><EmptyState :icon="Wallet" small :text="`Sin pagos ${when}`" sub="Efectivo, tarjeta y transferencia aparecerán aquí." /></li>
                    </ul>
                </div>
            </div>
        </section>

        <!-- Sucursales -->
        <section v-if="perBranch.length > 1" class="dash-branches">
            <div v-for="b in perBranch" :key="b.id" class="dash-card branch">
                <div class="branch-top">
                    <strong>{{ b.name }}</strong>
                    <span v-if="singleDay" class="status" :class="b.closed ? 'closed' : 'open'">{{ b.closed ? 'Cerrada' : 'Abierta' }}</span>
                </div>
                <div class="branch-total">{{ money(b.total) }}</div>
                <div class="bar"><span :style="{ width: share(b.total) + '%' }" /></div>
                <div class="branch-meta">
                    <span>{{ b.sales_count }} ventas · {{ num(b.units) }} pzs</span>
                    <span>{{ pct(b.total) }}</span>
                </div>
                <div class="branch-pay">
                    <span>Efectivo <b>{{ money(b.cash) }}</b></span>
                    <span>Tarjeta <b>{{ money(b.card) }}</b></span>
                    <span>Transf. <b>{{ money(b.transfer) }}</b></span>
                </div>
            </div>
        </section>

        <!-- Vendedores, productos y stock -->
        <section class="dash-grid three">
            <div class="panel dash-card">
                <div class="panel-header">
                    <div class="dash-heading">
                        <span class="stat-icon"><UsersRound :size="18" /></span>
                        <div>
                            <h2 class="panel-title">Vendedores {{ when }}</h2>
                            <p class="dash-card-sub">{{ bySeller.length }} {{ bySeller.length === 1 ? 'persona' : 'personas' }}</p>
                        </div>
                    </div>
                </div>
                <ul class="rank">
                    <li v-for="(s, i) in bySeller" :key="s.seller_id ?? 0">
                        <span class="avatar" :class="{ first: i === 0 && bySeller.length > 1 }">{{ initials(s.name) }}</span>
                        <div class="rank-main">
                            <div class="rank-row">
                                <strong>{{ s.name }}</strong>
                                <span class="rank-amount">{{ money(s.total) }}</span>
                            </div>
                            <div class="bar thin"><span :style="{ width: share(s.total, topSeller) + '%' }" /></div>
                            <div class="rank-meta">
                                <span>{{ s.sales_count }} ventas · {{ num(s.units) }} pzs</span>
                                <span>
                                    {{ pct(s.total) }}
                                    <a v-if="canReports && s.seller_id" :href="pdfUrl('sellers', { seller_id: s.seller_id })" target="_blank" class="rank-pdf" title="PDF de este vendedor"><FileText :size="13" /></a>
                                </span>
                            </div>
                        </div>
                    </li>
                    <li v-if="!bySeller.length" class="rank-empty"><EmptyState :icon="UsersRound" small :text="`Sin ventas ${when}`" sub="Aquí aparecerá cuánto vende cada vendedor." /></li>
                </ul>
            </div>

            <div class="panel dash-card">
                <div class="panel-header">
                    <div class="dash-heading">
                        <span class="stat-icon"><Package :size="18" /></span>
                        <div>
                            <h2 class="panel-title">Lo más vendido {{ when }}</h2>
                            <p class="dash-card-sub">{{ byProduct.length }} productos</p>
                        </div>
                    </div>
                </div>
                <ol class="rank products">
                    <li v-for="(p, i) in products" :key="p.id">
                        <span class="rank-pos">{{ i + 1 }}</span>
                        <div class="rank-main">
                            <div class="rank-row">
                                <span class="rank-name"><strong>{{ p.name }}</strong> <em>{{ p.code }}</em></span>
                                <span class="rank-amount">{{ num(p.units) }}{{ p.unit === 'g' ? ' g' : '' }}</span>
                            </div>
                            <div class="bar thin"><span :style="{ width: share(p.units, topProductUnits) + '%' }" /></div>
                            <div class="rank-meta">
                                <span>{{ money(p.total) }}</span>
                                <a v-if="canReports" :href="pdfUrl('products', { product_id: p.id })" target="_blank" class="rank-pdf" title="PDF de este producto"><FileText :size="13" /></a>
                            </div>
                        </div>
                    </li>
                    <li v-if="!byProduct.length" class="rank-empty"><EmptyState :icon="Package" small :text="`Sin ventas ${when}`" sub="Los productos más vendidos aparecerán aquí." /></li>
                </ol>
                <button v-if="byProduct.length > 8" type="button" class="dash-more" @click="showAllProducts = !showAllProducts">
                    {{ showAllProducts ? 'Ver menos' : `Ver los ${byProduct.length}` }}
                </button>
            </div>

            <div class="panel dash-card">
                <div class="panel-header">
                    <div class="dash-heading" :class="{ 'is-alert': lowStock.length > 0 }">
                        <span class="stat-icon"><AlertTriangle :size="18" /></span>
                        <div>
                            <h2 class="panel-title">Stock bajo</h2>
                            <p class="dash-card-sub">Productos por resurtir</p>
                        </div>
                    </div>
                    <Link :href="admin.inventory.index({ query: { low: 1 } }).url" class="dash-link">Ver todo <ArrowRight :size="12" /></Link>
                </div>
                <ul class="stock">
                    <li v-for="(l, i) in lowStock" :key="i">
                        <div class="rank-row">
                            <span class="rank-name">
                                <strong>{{ l.product }}</strong>
                                <em v-if="perBranch.length > 1">{{ l.branch }}</em>
                            </span>
                            <span class="stock-count" :class="{ zero: l.stock <= 0 }"><small>{{ l.stock <= 0 ? 'Agotado' : 'Quedan' }}</small> {{ l.stock > 0 ? l.stock : '' }}<small> · mín. {{ l.min_stock }}</small></span>
                        </div>
                        <div class="bar thin danger"><span :style="{ width: stockLevel(l) + '%' }" /></div>
                    </li>
                    <li v-if="!lowStock.length" class="rank-empty">
                        <EmptyState :icon="PackageCheck" small tone="ok" text="Existencias en orden" sub="Ningún producto está por debajo de su mínimo." />
                    </li>
                </ul>
            </div>
        </section>

        <GiftsPanel :gifts="gifts" />

        <!-- Fragancias: tabla completa -->
        <section class="panel dash-card">
            <div class="panel-header wrap">
                <div class="dash-heading">
                    <span class="stat-icon"><SprayCan :size="18" /></span>
                    <div>
                        <h2 class="panel-title">Ventas por fragancia</h2>
                        <p class="dash-card-sub">Piezas: envases y rellenos · Gramos: vendidos en báscula</p>
                    </div>
                </div>
                <div class="aroma-tools">
                    <div class="seg small">
                        <button type="button" :class="{ on: genderFilter === '' }" @click="genderFilter = ''">Todas</button>
                        <button v-for="(label, g) in genders" :key="g" type="button" :class="{ on: genderFilter === g }" @click="genderFilter = g as any">{{ label }}</button>
                    </div>
                    <label class="dash-search">
                        <Search :size="13" />
                        <input v-model="aromaQuery" type="search" placeholder="Buscar fragancia o clave" />
                    </label>
                </div>
            </div>
            <div class="tbl-wrap" style="max-height: 460px; overflow-y: auto">
                <table class="tbl tbl-aromas">
                    <thead>
                        <tr>
                            <th class="col-rank">#</th>
                            <th>Fragancia</th>
                            <th>Línea</th>
                            <th class="num">
                                <button type="button" class="th-sort" :class="{ on: aromaSort === 'units' }" @click="aromaSort = 'units'">Piezas <ArrowDown :size="12" /></button>
                            </th>
                            <th class="num">
                                <button type="button" class="th-sort" :class="{ on: aromaSort === 'grams' }" @click="aromaSort = 'grams'">Gramos <ArrowDown :size="12" /></button>
                            </th>
                            <th class="num">
                                <button type="button" class="th-sort" :class="{ on: aromaSort === 'total' }" @click="aromaSort = 'total'">Importe <ArrowDown :size="12" /></button>
                            </th>
                            <th class="col-share">% del total</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="(a, i) in aromas" :key="a.id">
                            <td class="col-rank">{{ i + 1 }}</td>
                            <td>
                                <div class="cell-title">
                                    <strong>{{ a.name }}</strong>
                                    <span>Clave {{ a.code }}</span>
                                </div>
                            </td>
                            <td><span class="gender-pill" :class="'g-' + a.gender">{{ genders[a.gender] ?? '—' }}</span></td>
                            <td class="num">{{ a.units ? num(a.units) : '—' }}</td>
                            <td class="num">{{ a.grams ? `${num(a.grams)} g` : '—' }}</td>
                            <td class="num"><strong>{{ money(a.total) }}</strong></td>
                            <td class="col-share">
                                <div class="cell-share">
                                    <span class="bar thin"><span :style="{ width: share(a.total, topAroma) + '%' }" /></span>
                                    <span>{{ pct(a.total, aromaTotals.total) }}</span>
                                </div>
                            </td>
                        </tr>
                        <tr v-if="!aromas.length">
                            <td colspan="7" class="tbl-empty-cell">
                                <EmptyState
                                    :icon="byAroma.length ? SearchX : SprayCan"
                                    :text="byAroma.length ? 'Ninguna fragancia coincide con la búsqueda' : `Sin ventas con fragancia ${when}`"
                                    :sub="byAroma.length ? 'Prueba con otro nombre, clave o línea.' : 'Envases, rellenos y báscula de cada fragancia aparecerán aquí.'"
                                />
                            </td>
                        </tr>
                    </tbody>
                    <tfoot v-if="aromas.length">
                        <tr>
                            <td />
                            <td colspan="2">{{ aromas.length }} {{ aromas.length === 1 ? 'fragancia' : 'fragancias' }}</td>
                            <td class="num">{{ num(aromaTotals.units) }}</td>
                            <td class="num">{{ num(aromaTotals.grams) }} g</td>
                            <td class="num">{{ money(aromaTotals.total) }}</td>
                            <td />
                        </tr>
                    </tfoot>
                </table>
            </div>
        </section>
    </div>
</template>
