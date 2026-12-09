<script setup lang="ts">
import { Head, router, useForm } from '@inertiajs/vue3';
import {
    Banknote,
    CreditCard,
    Landmark,
    Minus,
    Plus,
    Search,
    ShoppingCart,
    Trash2,
    Wallet,
} from 'lucide-vue-next';
import { computed, nextTick, onBeforeUnmount, onMounted, ref, watch } from 'vue';

import { money } from '@/lib/pos';
import admin from '@/routes/admin';

interface Product {
    id: number;
    code: string | null;
    name: string;
    category: string | null;
    unit: string;
    price: number;
    /** Precio si el cliente lo pide con fragancia concentrada (null = no se ofrece). */
    concentrated_price: number | null;
    stock: number;
    is_refillable: boolean;
}

interface Aroma {
    id: number;
    code: string;
    name: string;
    gender: string;
}

interface PaymentMethod {
    id: number;
    name: string;
    code: string;
}

interface CartLine {
    product: Product;
    aroma: Aroma | null;
    concentrated: boolean;
    quantity: number;
}

interface PointState {
    id: number;
    amount: number;
    status: string;
    status_detail: string | null;
    label: string;
    final: boolean;
    approved: boolean;
    reference: string | null;
}

interface PaymentLine {
    payment_method_id: number;
    amount: number;
    reference: string;
    /** Cobro en la terminal Mercado Pago (si se usó). */
    point?: PointState | null;
}

const props = defineProps<{
    branch: { id: number; name: string; code: string | null } | null;
    branches: { id: number; name: string }[];
    products: Product[];
    paymentMethods: PaymentMethod[];
    aromas: Aroma[];
    sellers: { id: number; name: string }[];
    canChooseSeller: boolean;
    canDiscount: boolean;
    closedToday: boolean;
    currentUserId: number;
    pointTerminal: boolean;
}>();

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Panel', href: admin.dashboard() },
            { title: 'Punto de venta', href: admin.pos.index() },
        ],
    },
});

/* ---------------- Productos ---------------- */

const search = ref('');
const category = ref<string | null>(null);
/** Rellenables = envases que se llenan con la fragancia que elija el cliente; cerrados = se venden tal cual. */
const kind = ref<'refill' | 'sealed' | null>(null);
const searchInput = ref<HTMLInputElement | null>(null);

const categories = computed(() =>
    [...new Set(props.products.map((p) => p.category).filter(Boolean))] as string[],
);

const filtered = computed(() => {
    const term = search.value.trim().toLowerCase();

    return props.products.filter((p) => {
        if (category.value && p.category !== category.value) {
            return false;
        }

        if (kind.value === 'refill' && !p.is_refillable) {
            return false;
        }

        if (kind.value === 'sealed' && p.is_refillable) {
            return false;
        }

        if (!term) {
            return true;
        }

        return (
            p.name.toLowerCase().includes(term) ||
            (p.code ?? '').toLowerCase().includes(term)
        );
    });
});

/* ---------------- Carrito ---------------- */

const cart = ref<CartLine[]>([]);
const errorMsg = ref<string | null>(null);

/** Piezas de un producto en el carrito (sumando todas sus fragancias). */
const inCart = (id: number): number =>
    cart.value.filter((l) => l.product.id === id).reduce((s, l) => s + l.quantity, 0);

const gramsProduct = computed(() => props.products.find((p) => p.unit === 'g') ?? null);

/** Precio unitario de la línea: normal o con fragancia concentrada. */
const unitPrice = (l: CartLine): number => (l.concentrated && l.product.concentrated_price ? l.product.concentrated_price : l.product.price);

const addLine = (product: Product, aroma: Aroma | null, qty = 1, concentrated = false): boolean => {
    errorMsg.value = null;

    if (product.price <= 0) {
        errorMsg.value = `"${product.name}" no tiene precio. Captúralo en Inventario › Productos.`;

        return false;
    }

    if (inCart(product.id) + qty > product.stock) {
        errorMsg.value = `Sin existencia suficiente de "${product.name}" (disponible: ${product.stock - inCart(product.id)}).`;

        return false;
    }

    concentrated = concentrated && !!product.concentrated_price;

    const line = cart.value.find(
        (l) => l.product.id === product.id && (l.aroma?.id ?? null) === (aroma?.id ?? null) && l.concentrated === concentrated,
    );

    if (line) {
        line.quantity += qty;
    } else {
        cart.value.push({ product, aroma, concentrated, quantity: qty });
    }

    return true;
};

/** Al tocar un producto: si lleva fragancia se abre el selector. */
const add = (product: Product): void => {
    if (product.is_refillable) {
        openPicker(product);

        return;
    }

    addLine(product, null);
};

const increment = (line: CartLine): void => {
    addLine(line.product, line.aroma, 1, line.concentrated);
};

const setQty = (line: CartLine, qty: number): void => {
    errorMsg.value = null;
    const value = Math.max(1, Math.floor(Number(qty) || 1));
    const others = inCart(line.product.id) - line.quantity;

    if (value + others > line.product.stock) {
        errorMsg.value = `Sin existencia suficiente de "${line.product.name}" (disponible: ${line.product.stock - others}).`;
        line.quantity = Math.max(1, line.product.stock - others);

        return;
    }

    line.quantity = value;
};

/* ---------------- Selector de fragancia ---------------- */

const picker = ref<{ product: Product; line: CartLine | null } | null>(null);
const aromaSearch = ref('');
const aromaGender = ref<string | null>(null);
const pickedAroma = ref<Aroma | null>(null);
const pickerQty = ref(1);
const extraGrams = ref<number | null>(null);
const pickerConcentrated = ref(false);
const aromaInput = ref<HTMLInputElement | null>(null);

const genderLabel: Record<string, string> = { M: 'Caballero', F: 'Dama', MF: 'Unisex' };

const filteredAromas = computed(() => {
    const term = aromaSearch.value.trim().toLowerCase();

    return props.aromas
        .filter((a) => !aromaGender.value || a.gender === aromaGender.value)
        .filter((a) => !term || a.name.toLowerCase().includes(term) || a.code.toLowerCase().includes(term) || a.code.toLowerCase().replace(/^(mf|m|f)/, '') === term)
        .sort((a, b) => {
            // Coincidencia exacta de clave primero (ej. "m1092" o "1092").
            const exact = (x: Aroma) => (x.code.toLowerCase() === term || x.code.toLowerCase().replace(/^(mf|m|f)/, '') === term ? 0 : 1);

            return exact(a) - exact(b) || a.name.localeCompare(b.name);
        })
        .slice(0, 60);
});

const isGrams = computed(() => picker.value?.product.unit === 'g');

const openPicker = (product: Product, line: CartLine | null = null): void => {
    picker.value = { product, line };
    aromaSearch.value = '';
    aromaGender.value = null;
    pickedAroma.value = line?.aroma ?? null;
    pickerQty.value = line ? line.quantity : 1;
    extraGrams.value = null;
    pickerConcentrated.value = line?.concentrated ?? false;
    nextTick(() => aromaInput.value?.focus());
};

const closePicker = (): void => {
    picker.value = null;
    nextTick(() => searchInput.value?.focus());
};

const pickFirst = (): void => {
    if (filteredAromas.value.length) {
        pickedAroma.value = filteredAromas.value[0];
    }
};

const confirmPicker = (): void => {
    if (!picker.value) {
        return;
    }

    const { product, line } = picker.value;
    const aroma = pickedAroma.value;

    if (!aroma) {
        errorMsg.value = 'Selecciona una fragancia.';

        return;
    }

    if (line) {
        // Cambiar fragancia (y si va concentrada) de una línea existente
        line.aroma = aroma;
        line.concentrated = pickerConcentrated.value && !!product.concentrated_price;
        closePicker();

        return;
    }

    const qty = Math.max(1, Math.floor(Number(pickerQty.value) || 1));

    if (!addLine(product, aroma, qty, pickerConcentrated.value)) {
        return;
    }

    const grams = Math.floor(Number(extraGrams.value) || 0);

    if (grams > 0 && gramsProduct.value && !isGrams.value) {
        addLine(gramsProduct.value, aroma, grams);
    }

    closePicker();
};

const remove = (line: CartLine): void => {
    cart.value = cart.value.filter((l) => l !== line);
};

const onSearchEnter = (): void => {
    const term = search.value.trim().toLowerCase();

    if (!term) {
        return;
    }

    const exact = props.products.find((p) => (p.code ?? '').toLowerCase() === term);
    const target = exact ?? (filtered.value.length === 1 ? filtered.value[0] : null);

    if (target) {
        search.value = '';
        add(target);
    }
};

/* ---------------- Totales ---------------- */

const discount = ref(0);
const subtotal = computed(() =>
    round(cart.value.reduce((s, l) => s + unitPrice(l) * l.quantity, 0)),
);
const total = computed(() => round(Math.max(subtotal.value - (props.canDiscount ? Number(discount.value) || 0 : 0), 0)));
const units = computed(() => cart.value.reduce((s, l) => s + l.quantity, 0));

function round(n: number): number {
    return Math.round(n * 100) / 100;
}

/* ---------------- Pagos ---------------- */

const methodIcon = (code: string) =>
    ({ cash: Banknote, card: CreditCard, transfer: Landmark })[code] ?? Wallet;

const cashId = computed(() => props.paymentMethods.find((m) => m.code === 'cash')?.id);

const payments = ref<PaymentLine[]>([]);
const cashReceived = ref<number | null>(null);
const split = ref(false);

const selectSingle = (method: PaymentMethod): void => {
    split.value = false;
    payments.value = [{ payment_method_id: method.id, amount: total.value, reference: '' }];
    cashReceived.value = null;
};

const enableSplit = (): void => {
    split.value = true;

    if (payments.value.length === 0 && props.paymentMethods[0]) {
        payments.value.push({ payment_method_id: props.paymentMethods[0].id, amount: total.value, reference: '' });
    }

    payments.value.push({
        payment_method_id: props.paymentMethods.find((m) => !payments.value.some((p) => p.payment_method_id === m.id))?.id ?? props.paymentMethods[0].id,
        amount: 0,
        reference: '',
    });
};

// Con un solo pago, su importe siempre sigue al total (salvo si ya se cobró en la terminal).
watch(total, (value) => {
    if (!split.value && payments.value.length === 1 && !payments.value[0].point) {
        payments.value[0].amount = value;
    }
});

const paid = computed(() => round(payments.value.reduce((s, p) => s + (Number(p.amount) || 0), 0)));
const remaining = computed(() => round(total.value - paid.value));
const cashAmount = computed(() =>
    round(payments.value.filter((p) => p.payment_method_id === cashId.value).reduce((s, p) => s + (Number(p.amount) || 0), 0)),
);
const change = computed(() =>
    cashAmount.value > 0 && cashReceived.value ? round(Math.max(Number(cashReceived.value) - cashAmount.value, 0)) : 0,
);
const cashShort = computed(() =>
    cashAmount.value > 0 && cashReceived.value !== null && cashReceived.value !== undefined && String(cashReceived.value) !== '' && Number(cashReceived.value) < cashAmount.value,
);

const quickCash = computed(() => {
    const t = cashAmount.value;

    if (t <= 0) {
        return [];
    }

    const options = [t, Math.ceil(t / 50) * 50, Math.ceil(t / 100) * 100, Math.ceil(t / 500) * 500, Math.ceil(t / 1000) * 1000];

    return [...new Set(options)].slice(0, 4);
});

const methodName = (id: number): string => props.paymentMethods.find((m) => m.id === id)?.name ?? '';

/* ---------------- Terminal Mercado Pago Point ---------------- */

const cardId = computed(() => props.paymentMethods.find((m) => m.code === 'card')?.id);
const isCard = (p: PaymentLine): boolean => p.payment_method_id === cardId.value;
const pointBusy = ref(false);
const pointLocked = (p: PaymentLine): boolean => !!p.point && (p.point.approved || !p.point.final);
const pointPending = computed(() => payments.value.some((p) => p.point && !p.point.final));
const pointApproved = computed(() => payments.value.some((p) => p.point?.approved));
const pointMismatch = computed(() => payments.value.some((p) => p.point?.approved && Math.abs(p.point.amount - Number(p.amount)) >= 0.01));
let pollTimer: ReturnType<typeof setTimeout> | null = null;

const xsrf = (): string => decodeURIComponent(document.cookie.match(/(?:^|; )XSRF-TOKEN=([^;]*)/)?.[1] ?? '');

const pointFetch = async (url: string, method = 'GET', body?: unknown): Promise<PointState> => {
    const res = await fetch(url, {
        method,
        credentials: 'same-origin',
        headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-XSRF-TOKEN': xsrf(), 'X-Requested-With': 'XMLHttpRequest' },
        body: body ? JSON.stringify(body) : undefined,
    });
    const data = await res.json().catch(() => ({}));

    if (!res.ok) {
        throw new Error(data.message ?? 'No se pudo comunicar con la terminal.');
    }

    return data as PointState;
};

const pollPoint = (p: PaymentLine): void => {
    if (pollTimer) {
        clearTimeout(pollTimer);
    }

    pollTimer = setTimeout(async () => {
        if (!p.point || p.point.final) {
            return;
        }

        try {
            p.point = await pointFetch(admin.pos.terminal.status(p.point.id).url);
        } catch {
            // se reintenta
        }

        if (p.point && !p.point.final) {
            pollPoint(p);
        } else if (p.point?.approved) {
            p.reference = p.point.reference ?? '';

            // Todo pagado: se registra la venta sola para no dejar cobros sin venta.
            if (canSubmit.value) {
                submit();
            }
        }
    }, 2000);
};

const chargePoint = async (p: PaymentLine): Promise<void> => {
    const amount = round(Number(p.amount) || 0);

    if (amount < 1 || pointBusy.value) {
        return;
    }

    pointBusy.value = true;
    errorMsg.value = null;

    try {
        p.point = await pointFetch(admin.pos.terminal.charge().url, 'POST', { branch_id: props.branch?.id, amount });
        pollPoint(p);
    } catch (e) {
        errorMsg.value = (e as Error).message;
    } finally {
        pointBusy.value = false;
    }
};

const cancelPoint = async (p: PaymentLine): Promise<void> => {
    if (!p.point) {
        return;
    }

    try {
        p.point = await pointFetch(admin.pos.terminal.cancel(p.point.id).url, 'POST');

        if (!p.point.final) {
            pollPoint(p);
        }
    } catch (e) {
        errorMsg.value = (e as Error).message;
    }
};

/** Quita un cobro fallido/cancelado para poder reintentar. */
const resetPoint = (p: PaymentLine): void => {
    p.point = null;
    p.reference = '';
};

onBeforeUnmount(() => pollTimer && clearTimeout(pollTimer));

/* ---------------- Venta ---------------- */

const sellerId = ref<number>(props.currentUserId);
const customerName = ref('');
const notes = ref('');

const form = useForm({});

const canSubmit = computed(
    () =>
        !props.closedToday &&
        cart.value.length > 0 &&
        payments.value.length > 0 &&
        Math.abs(remaining.value) < 0.01 &&
        !cashShort.value &&
        !pointPending.value &&
        !pointMismatch.value &&
        // Con terminal activada, el pago con tarjeta se cobra en la terminal antes de registrar la venta.
        (!props.pointTerminal || payments.value.every((p) => !isCard(p) || Number(p.amount) <= 0 || p.point?.approved)) &&
        !form.processing,
);

const submit = (): void => {
    if (!canSubmit.value) {
        return;
    }

    form.transform(() => ({
        branch_id: props.branch?.id,
        seller_id: sellerId.value,
        customer_name: customerName.value || null,
        discount: props.canDiscount ? Number(discount.value) || 0 : 0,
        notes: notes.value || null,
        cash_received: cashAmount.value > 0 ? Number(cashReceived.value || cashAmount.value) : null,
        items: cart.value.map((l) => ({ product_id: l.product.id, aroma_id: l.aroma?.id ?? null, concentrated: l.concentrated, quantity: l.quantity })),
        payments: payments.value
            .filter((p) => Number(p.amount) > 0)
            .map((p) => ({
                payment_method_id: p.payment_method_id,
                amount: Number(p.amount),
                reference: p.reference,
                point_payment_id: p.point?.approved ? p.point.id : null,
            })),
    })).post(admin.pos.store().url, {
        preserveScroll: true,
        onError: (errors) => {
            errorMsg.value = Object.values(errors)[0] as string;
        },
    });
};

const changeBranch = (event: Event): void => {
    router.get(admin.pos.index().url, { branch_id: (event.target as HTMLSelectElement).value });
};

const clearSale = (): void => {
    if (pointPending.value) {
        errorMsg.value = 'Hay un cobro en la terminal en curso. Cancélalo antes de limpiar la venta.';

        return;
    }

    if (pointApproved.value && !window.confirm('Ya se cobró con tarjeta en la terminal. Si limpias la venta, el cobro queda sin venta (aparece en Terminal Mercado Pago para revisarlo). ¿Continuar?')) {
        return;
    }

    cart.value = [];
    payments.value = [];
    discount.value = 0;
    cashReceived.value = null;
    customerName.value = '';
    notes.value = '';
    split.value = false;
    errorMsg.value = null;
};

onMounted(() => nextTick(() => searchInput.value?.focus()));
</script>

<template>
    <Head title="Punto de venta" />

    <div class="admin-page pos">
        <div class="pos-top">
            <div>
                <p class="admin-page-eyebrow">Punto de venta</p>
                <h1 class="admin-page-title">
                    {{ branch?.name ?? 'Sin sucursal' }}
                </h1>
            </div>

            <select v-if="branches.length > 1" class="admin-form-input pos-branch" :value="branch?.id" @change="changeBranch">
                <option v-for="b in branches" :key="b.id" :value="b.id">{{ b.name }}</option>
            </select>
        </div>

        <div v-if="!branch" class="alert alert-warn">
            Tu usuario no tiene una sucursal asignada. Pide al administrador que te asigne una para poder vender.
        </div>

        <div v-else-if="closedToday" class="alert alert-warn">
            El cierre del día de hoy ya se realizó en esta sucursal. No se pueden registrar más ventas hoy.
        </div>

        <div v-if="branch" class="pos-layout">
            <!-- PRODUCTOS -->
            <section class="pos-products">
                <div class="pos-search">
                    <Search :size="16" class="pos-search-icon" />
                    <input
                        ref="searchInput"
                        v-model="search"
                        type="search"
                        placeholder="Buscar por nombre o código (Enter agrega)…"
                        @keydown.enter.prevent="onSearchEnter"
                    />
                </div>

                <div class="pos-cats">
                    <button type="button" :class="{ active: kind === null }" @click="kind = null">Todo</button>
                    <button type="button" :class="{ active: kind === 'refill' }" @click="kind = 'refill'">Envases rellenables</button>
                    <button type="button" :class="{ active: kind === 'sealed' }" @click="kind = 'sealed'">Productos cerrados</button>
                </div>

                <div class="pos-cats">
                    <button type="button" :class="{ active: category === null }" @click="category = null">Todas las categorías</button>
                    <button
                        v-for="c in categories"
                        :key="c"
                        type="button"
                        :class="{ active: category === c }"
                        @click="category = c"
                    >
                        {{ c }}
                    </button>
                </div>

                <div class="pos-grid">
                    <button
                        v-for="p in filtered"
                        :key="p.id"
                        type="button"
                        class="pos-card"
                        :class="{ disabled: p.stock - inCart(p.id) <= 0 || p.price <= 0, selected: inCart(p.id) > 0 }"
                        @click="add(p)"
                    >
                        <span class="pos-card-code">
                            {{ p.code }}
                            <span class="pos-kind" :class="{ sealed: !p.is_refillable }">{{ p.is_refillable ? 'Rellenable' : 'Cerrado' }}</span>
                        </span>
                        <span class="pos-card-name">{{ p.name }}</span>
                        <span class="pos-card-price">{{ p.price > 0 ? money(p.price) : 'Sin precio' }}{{ p.unit === 'g' ? ' /g' : '' }}</span>
                        <span class="pos-card-stock" :class="{ low: p.stock <= 0 }">
                            Exist.: {{ p.stock - inCart(p.id) }} {{ p.unit }}
                        </span>
                        <span v-if="inCart(p.id)" class="pos-card-qty">{{ inCart(p.id) }}</span>
                    </button>

                    <p v-if="!filtered.length" class="muted" style="grid-column: 1 / -1; padding: 20px; text-align: center">
                        Sin productos que coincidan.
                    </p>
                </div>
            </section>

            <!-- TICKET -->
            <aside class="pos-cart">
                <div class="pos-cart-head">
                    <ShoppingCart :size="16" />
                    <strong>Venta actual</strong>
                    <span class="muted">{{ units }} pzas</span>
                    <button v-if="cart.length" type="button" class="pos-clear" @click="clearSale">Limpiar</button>
                </div>

                <div class="pos-lines">
                    <div v-for="line in cart" :key="line.product.id + '-' + (line.aroma?.id ?? 0) + (line.concentrated ? '-c' : '')" class="pos-line">
                        <div class="pos-line-info">
                            <strong>{{ line.product.name }}</strong>
                            <button v-if="line.product.is_refillable" type="button" class="pos-aroma" title="Cambiar fragancia" @click="openPicker(line.product, line)">
                                {{ line.aroma?.code }} · {{ line.aroma?.name }}
                            </button>
                            <span v-else class="pos-aroma empty">Producto cerrado</span>
                            <button
                                v-if="line.product.concentrated_price"
                                type="button"
                                class="pos-conc"
                                :class="{ on: line.concentrated }"
                                :title="line.concentrated ? 'Cambiar a fragancia normal' : 'Cambiar a fragancia concentrada'"
                                @click="line.concentrated = !line.concentrated"
                            >
                                {{ line.concentrated ? 'Concentrado' : 'Normal' }}
                            </button>
                            <span class="muted">{{ money(unitPrice(line)) }} c/u</span>
                        </div>
                        <div class="pos-line-qty">
                            <button type="button" @click="line.quantity > 1 ? setQty(line, line.quantity - 1) : remove(line)">
                                <Minus :size="13" />
                            </button>
                            <input
                                :value="line.quantity"
                                type="number"
                                min="1"
                                @change="setQty(line, Number(($event.target as HTMLInputElement).value))"
                            />
                            <button type="button" @click="increment(line)">
                                <Plus :size="13" />
                            </button>
                        </div>
                        <div class="pos-line-total">{{ money(unitPrice(line) * line.quantity) }}</div>
                        <button type="button" class="pos-line-del" title="Quitar" @click="remove(line)">
                            <Trash2 :size="14" />
                        </button>
                    </div>

                    <p v-if="!cart.length" class="pos-empty">Toca un producto para agregarlo.</p>
                </div>

                <div class="pos-section">
                    <label class="pos-field">
                        <span>Vendedor</span>
                        <select v-model="sellerId" class="admin-form-input" :disabled="!canChooseSeller">
                            <option v-for="s in sellers" :key="s.id" :value="s.id">{{ s.name }}</option>
                        </select>
                    </label>
                    <label class="pos-field">
                        <span>Cliente (opcional)</span>
                        <input v-model="customerName" type="text" class="admin-form-input" placeholder="Nombre del cliente" />
                    </label>
                </div>

                <div class="pos-totals">
                    <div><span>Subtotal</span><span>{{ money(subtotal) }}</span></div>
                    <div v-if="canDiscount" class="pos-discount">
                        <span>Descuento $</span>
                        <input v-model.number="discount" type="number" min="0" step="0.01" class="qty-input" />
                    </div>
                    <div class="pos-total"><span>Total</span><span>{{ money(total) }}</span></div>
                </div>

                <!-- PAGO -->
                <div class="pos-section">
                    <span class="pos-label">Forma de pago</span>

                    <div v-if="!split" class="pos-methods">
                        <button
                            v-for="m in paymentMethods"
                            :key="m.id"
                            type="button"
                            :disabled="pointBusy || payments.some(pointLocked)"
                            :class="{ active: payments.length === 1 && payments[0].payment_method_id === m.id }"
                            @click="selectSingle(m)"
                        >
                            <component :is="methodIcon(m.code)" :size="16" />
                            {{ m.name }}
                        </button>
                    </div>

                    <div v-else class="pos-split">
                        <div v-for="(p, i) in payments" :key="i" class="pos-split-row">
                            <select v-model="p.payment_method_id" class="admin-form-input" :disabled="pointLocked(p)">
                                <option v-for="m in paymentMethods" :key="m.id" :value="m.id">{{ m.name }}</option>
                            </select>
                            <input v-model.number="p.amount" type="number" min="0" step="0.01" class="qty-input" :disabled="pointLocked(p)" />
                            <button type="button" class="pos-line-del" :disabled="pointLocked(p)" @click="payments.splice(i, 1)">
                                <Trash2 :size="14" />
                            </button>
                        </div>
                    </div>

                    <button type="button" class="pos-link" :disabled="payments.some(pointLocked)" @click="enableSplit">
                        + {{ split ? 'Agregar otra forma de pago' : 'Pago combinado (ej. efectivo + tarjeta)' }}
                    </button>

                    <template v-for="(p, i) in payments.filter((x) => x.payment_method_id !== cashId)" :key="'ref' + i">
                        <!-- Tarjeta con terminal Mercado Pago -->
                        <div v-if="pointTerminal && isCard(p)" class="mp-box" :class="p.point ? (p.point.approved ? 'ok' : p.point.final ? 'bad' : 'wait') : ''">
                            <template v-if="!p.point">
                                <button type="button" class="mp-charge" :disabled="pointBusy || Number(p.amount) < 1" @click="chargePoint(p)">
                                    <CreditCard :size="16" />
                                    <span>{{ pointBusy ? 'Enviando…' : `Cobrar ${money(Number(p.amount) || 0)} en terminal` }}</span>
                                </button>
                            </template>
                            <template v-else>
                                <div class="mp-status">
                                    <span class="mp-dot" />
                                    <strong>{{ p.point.label }}</strong>
                                    <span class="mp-amount">{{ money(p.point.amount) }}</span>
                                </div>
                                <p v-if="!p.point.final" class="mp-hint">Pide al cliente que pase, inserte o acerque su tarjeta en la terminal.</p>
                                <p v-else-if="p.point.approved" class="mp-hint">Referencia {{ p.point.reference }}</p>
                                <p v-if="pointMismatch && p.point.approved" class="mp-hint">El total cambió después de cobrar; ajusta la venta a {{ money(p.point.amount) }}.</p>
                                <div class="mp-actions">
                                    <button v-if="!p.point.final" type="button" class="admin-btn admin-btn-secondary btn-sm" @click="cancelPoint(p)">Cancelar cobro</button>
                                    <button v-if="p.point.final && !p.point.approved" type="button" class="admin-btn admin-btn-secondary btn-sm" @click="resetPoint(p)">Intentar de nuevo</button>
                                </div>
                            </template>
                        </div>

                        <div v-else class="pos-field">
                            <span>Referencia {{ methodName(p.payment_method_id) }} (opcional)</span>
                            <input v-model="p.reference" type="text" class="admin-form-input" placeholder="Últimos 4 dígitos / folio" />
                        </div>
                    </template>

                    <div v-if="cashAmount > 0" class="pos-cash">
                        <label class="pos-field">
                            <span>Efectivo recibido</span>
                            <input v-model.number="cashReceived" type="number" min="0" step="0.01" class="admin-form-input" :placeholder="String(cashAmount)" />
                        </label>
                        <div class="pos-quick">
                            <button v-for="q in quickCash" :key="q" type="button" @click="cashReceived = q">{{ money(q) }}</button>
                        </div>
                        <div class="pos-change" :class="{ short: cashShort }">
                            <span>{{ cashShort ? 'Falta' : 'Cambio' }}</span>
                            <strong>{{ cashShort ? money(cashAmount - Number(cashReceived)) : money(change) }}</strong>
                        </div>
                    </div>

                    <div v-if="payments.length && Math.abs(remaining) >= 0.01" class="alert alert-warn" style="margin: 8px 0 0">
                        {{ remaining > 0 ? `Faltan ${money(remaining)} por asignar a una forma de pago.` : `Los pagos exceden el total por ${money(-remaining)}.` }}
                    </div>
                </div>

                <div v-if="errorMsg" class="alert alert-error" style="margin: 0 14px 10px">{{ errorMsg }}</div>

                <button type="button" class="pos-pay" :disabled="!canSubmit" @click="submit">
                    {{ form.processing ? 'Registrando…' : `Cobrar ${money(total)}` }}
                </button>
            </aside>
        </div>

        <!-- SELECTOR DE FRAGANCIA -->
        <div v-if="picker" class="aroma-backdrop" @click.self="closePicker" @keydown.esc="closePicker">
            <div class="aroma-modal">
                <div class="aroma-head">
                    <div>
                        <p class="admin-page-eyebrow" style="margin: 0">{{ picker.line ? 'Cambiar fragancia' : 'Fragancia para' }}</p>
                        <strong>{{ picker.product.name }}</strong>
                    </div>
                    <button type="button" class="pos-clear" @click="closePicker">Cerrar</button>
                </div>

                <input
                    ref="aromaInput"
                    v-model="aromaSearch"
                    type="search"
                    class="aroma-search"
                    placeholder="Clave (M1092, 1092) o nombre… Enter elige el primero"
                    @keydown.enter.prevent="pickFirst"
                    @keydown.esc="closePicker"
                />

                <div class="pos-cats aroma-cats">
                    <button type="button" :class="{ active: aromaGender === null }" @click="aromaGender = null">Todos</button>
                    <button v-for="(label, key) in genderLabel" :key="key" type="button" :class="{ active: aromaGender === key }" @click="aromaGender = key">{{ label }}</button>
                </div>

                <div class="aroma-list">
                    <button
                        v-for="a in filteredAromas"
                        :key="a.id"
                        type="button"
                        class="aroma-item"
                        :class="{ active: pickedAroma?.id === a.id }"
                        @click="pickedAroma = a"
                        @dblclick="pickedAroma = a; confirmPicker()"
                    >
                        <span class="aroma-code">{{ a.code }}</span>
                        {{ a.name }}
                        <span class="muted" style="margin-left: auto">{{ genderLabel[a.gender] }}</span>
                    </button>
                    <p v-if="!filteredAromas.length" class="muted" style="padding: 14px; text-align: center">Sin fragancias con esa búsqueda.</p>
                </div>

                <div v-if="picker.product.concentrated_price" class="conc-choice">
                    <button type="button" :class="{ active: !pickerConcentrated }" @click="pickerConcentrated = false">
                        Normal<small>{{ money(picker.product.price) }}</small>
                    </button>
                    <button type="button" :class="{ active: pickerConcentrated }" @click="pickerConcentrated = true">
                        Concentrado<small>{{ money(picker.product.concentrated_price) }}</small>
                    </button>
                </div>

                <div v-if="!picker.line" class="aroma-foot">
                    <label class="pos-field">
                        <span>{{ isGrams ? 'Gramos' : 'Piezas' }}</span>
                        <input v-model.number="pickerQty" type="number" min="1" class="admin-form-input" @keydown.enter.prevent="confirmPicker" />
                    </label>
                    <label v-if="!isGrams && gramsProduct" class="pos-field">
                        <span>Gramos extras ({{ money(gramsProduct.price) }}/g)</span>
                        <input v-model.number="extraGrams" type="number" min="0" class="admin-form-input" placeholder="0" @keydown.enter.prevent="confirmPicker" />
                    </label>
                </div>

                <div v-if="errorMsg" class="alert alert-error aroma-error">{{ errorMsg }}</div>

                <button type="button" class="pos-pay aroma-confirm" :disabled="!pickedAroma" @click="confirmPicker">
                    <span>{{ pickedAroma ? `${picker.line ? 'Usar' : 'Agregar con'} ${pickedAroma.code} · ${pickedAroma.name}${pickerConcentrated && picker.product.concentrated_price ? ' (concentrada)' : ''}` : 'Elige una fragancia' }}</span>
                </button>
            </div>
        </div>
    </div>
</template>

<style scoped>
.pos-top {
    display: flex;
    align-items: flex-end;
    justify-content: space-between;
    gap: 12px;
    margin-bottom: var(--card-gap);
}

.pos-branch {
    max-width: 260px;
}

.pos-layout {
    display: grid;
    grid-template-columns: minmax(0, 1fr) 400px;
    gap: 16px;
    align-items: start;
}

.pos-products {
    min-width: 0;
}

.pos-search {
    position: relative;
    margin-bottom: 10px;
}

.pos-search input {
    width: 100%;
    height: 44px;
    padding: 0 14px 0 40px;
    border: 1px solid var(--sc-page-border);
    border-radius: 10px;
    background: #fff;
    font-size: 14px;
}

.pos-search input:focus {
    border-color: var(--sc-page-blue);
    outline: none;
    box-shadow: 0 0 0 3px var(--sc-page-blue-light);
}

.pos-search-icon {
    position: absolute;
    top: 14px;
    left: 14px;
    color: var(--sc-page-muted);
}

.pos-cats {
    display: flex;
    flex-wrap: wrap;
    gap: 6px;
    margin-bottom: 12px;
}

.pos-cats button {
    padding: 6px 11px;
    border: 1px solid var(--sc-page-border);
    border-radius: 999px;
    background: #fff;
    color: var(--sc-page-text-secondary);
    font-size: 11px;
    font-weight: 600;
}

.pos-cats button.active {
    border-color: var(--sc-page-blue);
    background: var(--sc-page-blue);
    color: #fff;
}

.pos-grid {
    display: grid;
    grid-template-columns: repeat(auto-fill, minmax(150px, 1fr));
    gap: 10px;
}

.pos-card {
    position: relative;
    display: flex;
    flex-direction: column;
    gap: 4px;
    min-height: 112px;
    padding: 12px;
    border: 1px solid var(--sc-page-border);
    border-radius: 12px;
    background: #fff;
    text-align: left;
    transition: border-color 0.15s, box-shadow 0.15s, transform 0.05s;
}

.pos-card:hover {
    border-color: var(--sc-page-blue);
    box-shadow: 0 4px 14px rgba(36, 158, 219, 0.12);
}

.pos-card:active {
    transform: scale(0.98);
}

.pos-card.selected {
    border-color: var(--sc-page-blue);
    background: #f5fbfe;
}

.pos-card.disabled {
    opacity: 0.5;
}

.pos-card-code {
    color: var(--sc-page-muted);
    font-size: 10px;
    font-weight: 600;
}

.pos-card-name {
    flex: 1;
    color: var(--sc-page-text);
    font-size: 13px;
    font-weight: 700;
    line-height: 1.25;
}

.pos-card-price {
    color: var(--sc-page-blue-dark);
    font-size: 14px;
    font-weight: 700;
}

.pos-card-stock {
    color: var(--sc-page-text-secondary);
    font-size: 10px;
}

.pos-card-stock.low {
    color: var(--sc-page-red);
    font-weight: 700;
}

.pos-card-qty {
    position: absolute;
    top: 8px;
    right: 8px;
    min-width: 22px;
    height: 22px;
    padding: 0 6px;
    border-radius: 999px;
    background: var(--sc-page-blue);
    color: #fff;
    font-size: 11px;
    font-weight: 700;
    line-height: 22px;
    text-align: center;
}

/* ----- Ticket ----- */

.pos-cart {
    position: sticky;
    top: 12px;
    display: flex;
    flex-direction: column;
    border: 1px solid var(--sc-page-border);
    border-radius: 12px;
    background: #fff;
    box-shadow: 0 6px 24px rgba(23, 43, 77, 0.06);
    overflow: hidden;
}

.pos-cart-head {
    display: flex;
    align-items: center;
    gap: 8px;
    padding: 12px 14px;
    border-bottom: 1px solid var(--sc-page-border-soft);
    font-size: 13px;
}

.pos-clear {
    margin-left: auto;
    color: var(--sc-page-red);
    font-size: 11px;
    font-weight: 600;
}

.pos-lines {
    max-height: 32vh;
    overflow-y: auto;
}

.pos-empty {
    padding: 22px;
    color: var(--sc-page-muted);
    font-size: 12px;
    text-align: center;
}

.pos-line {
    display: grid;
    grid-template-columns: 1fr auto auto auto;
    align-items: center;
    gap: 8px;
    padding: 9px 14px;
    border-bottom: 1px solid var(--sc-page-border-soft);
}

.pos-line-info {
    display: flex;
    flex-direction: column;
    min-width: 0;
    font-size: 12px;
}

.pos-line-info strong {
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
}

.pos-line-qty {
    display: flex;
    align-items: center;
    border: 1px solid var(--sc-page-border);
    border-radius: 8px;
}

.pos-line-qty button {
    display: flex;
    align-items: center;
    justify-content: center;
    width: 26px;
    height: 28px;
    color: var(--sc-page-text-secondary);
}

.pos-line-qty input {
    width: 40px;
    height: 28px;
    border: 0;
    font-size: 12px;
    text-align: center;
    -moz-appearance: textfield;
}

.pos-line-qty input::-webkit-inner-spin-button {
    -webkit-appearance: none;
}

.pos-line-total {
    min-width: 72px;
    font-size: 12px;
    font-weight: 700;
    text-align: right;
}

.pos-line-del {
    color: #b8c2cc;
}

.pos-line-del:hover {
    color: var(--sc-page-red);
}

.pos-section {
    display: flex;
    flex-direction: column;
    gap: 8px;
    padding: 12px 14px;
    border-top: 1px solid var(--sc-page-border-soft);
}

.pos-field {
    display: flex;
    flex-direction: column;
    gap: 4px;
}

.pos-field span,
.pos-label {
    color: var(--sc-page-text-secondary);
    font-size: 11px;
    font-weight: 600;
}

.pos-field .admin-form-input {
    height: 36px;
    font-size: 12px;
}

.pos-totals {
    display: flex;
    flex-direction: column;
    gap: 6px;
    padding: 12px 14px;
    border-top: 1px solid var(--sc-page-border-soft);
    background: #fafcfd;
    font-size: 12px;
}

.pos-totals > div {
    display: flex;
    align-items: center;
    justify-content: space-between;
}

.pos-total {
    color: var(--sc-page-text);
    font-size: 20px;
    font-weight: 800;
}

.pos-methods {
    display: grid;
    grid-template-columns: repeat(3, 1fr);
    gap: 6px;
}

.pos-methods button {
    display: flex;
    flex-direction: column;
    align-items: center;
    gap: 4px;
    padding: 10px 6px;
    border: 1px solid var(--sc-page-border);
    border-radius: 10px;
    color: var(--sc-page-text-secondary);
    font-size: 11px;
    font-weight: 700;
}

.pos-methods button.active {
    border-color: var(--sc-page-blue);
    background: var(--sc-page-blue-light);
    color: var(--sc-page-blue-dark);
}

.pos-split-row {
    display: grid;
    grid-template-columns: 1fr 100px auto;
    gap: 6px;
    align-items: center;
}

.pos-split-row .admin-form-input {
    height: 32px;
    font-size: 12px;
}

.pos-link {
    align-self: flex-start;
    color: var(--sc-page-blue-dark);
    font-size: 11px;
    font-weight: 600;
}

.pos-cash {
    display: flex;
    flex-direction: column;
    gap: 10px;
    margin-top: 4px;
    padding: 12px;
    border: 1px solid var(--sc-page-border-soft);
    border-radius: 10px;
    background: #fafcfd;
}

.pos-quick {
    display: flex;
    flex-wrap: wrap;
    gap: 6px;
}

.pos-quick button {
    padding: 6px 10px;
    border: 1px solid var(--sc-page-border);
    border-radius: 8px;
    background: #fff;
    font-size: 11px;
    font-weight: 600;
}

.pos-quick button:hover {
    border-color: var(--sc-page-blue);
    color: var(--sc-page-blue-dark);
}

.pos-change {
    display: flex;
    align-items: center;
    justify-content: space-between;
    padding: 10px 12px;
    border-radius: 10px;
    background: var(--sc-page-green-light);
    color: #0b6e5b;
    font-size: 13px;
}

.pos-change strong {
    font-size: 18px;
}

.pos-change.short {
    background: var(--sc-page-red-light);
    color: #a61e2d;
}

.pos-pay {
    margin: 0 14px 14px;
    height: 50px;
    border-radius: 10px;
    background: var(--sc-page-green);
    color: #fff;
    font-size: 16px;
    font-weight: 800;
}

.pos-pay:disabled {
    background: #cbd5e1;
    cursor: not-allowed;
}

.pos-aroma {
    align-self: flex-start;
    margin: 2px 0;
    padding: 1px 6px;
    border-radius: 6px;
    background: #f1eefb;
    color: var(--sc-page-purple);
    font-size: 10px;
    font-weight: 700;
    text-align: left;
}

.pos-conc {
    align-self: flex-start;
    margin-top: 2px;
    padding: 1px 7px;
    border: 1px solid #dde3ec;
    background: #fff;
    color: #64748b;
    font-size: 10px;
    font-weight: 700;
    cursor: pointer;
    border-radius: 6px;
}

.pos-conc.on {
    border-color: #f2a93b;
    background: #fff7e9;
    color: #b26b00;
}

.conc-choice {
    display: grid;
    grid-template-columns: 1fr 1fr;
    gap: 8px;
    margin-top: 10px;
}

.conc-choice button {
    display: flex;
    flex-direction: column;
    align-items: center;
    padding: 8px;
    border: 1px solid #dde3ec;
    background: #fff;
    color: #182962;
    font-size: 13px;
    font-weight: 700;
    cursor: pointer;
    border-radius: 10px;
}

.conc-choice button small {
    color: #64748b;
    font-size: 12px;
    font-weight: 500;
}

.conc-choice button.active {
    border-color: #006cff;
    background: #e8f1ff;
    color: #006cff;
}

.pos-kind {
    margin-left: 4px;
    padding: 0 5px;
    border-radius: 6px;
    background: #f1eefb;
    color: var(--sc-page-purple);
    font-size: 9px;
}

.pos-kind.sealed {
    background: #f1f5f9;
    color: #64748b;
}

.pos-aroma.empty {
    background: #f1f5f9;
    color: var(--sc-page-muted);
}

.aroma-backdrop {
    position: fixed;
    inset: 0;
    z-index: 60;
    display: flex;
    align-items: center;
    justify-content: center;
    padding: 16px;
    background: rgba(15, 23, 42, 0.45);
}

.aroma-modal {
    display: flex;
    flex-direction: column;
    width: 520px;
    max-width: 100%;
    max-height: 90vh;
    overflow-y: auto;
    padding: 16px;
    border-radius: 16px;
    background: #fff;
    box-shadow: 0 20px 60px rgba(15, 23, 42, 0.3);
}

.aroma-modal > * {
    flex-shrink: 0;
}

.aroma-head {
    display: flex;
    align-items: flex-start;
    justify-content: space-between;
    margin-bottom: 10px;
}

.aroma-search {
    width: 100%;
    height: 44px;
    min-height: 44px;
    margin-bottom: 8px;
    padding: 0 12px;
    border: 1px solid var(--sc-page-border);
    border-radius: 10px;
    font-size: 14px;
}

.aroma-search:focus {
    border-color: var(--sc-page-blue);
    outline: none;
}

.aroma-cats {
    margin: 0 0 8px;
}

/* Alto fijo: la lista no cambia de tamaño al filtrar, solo hace scroll */
.aroma-list {
    height: 320px;
    overflow-y: auto;
    border: 1px solid var(--sc-page-border-soft);
    border-radius: 10px;
}

.aroma-item {
    display: flex;
    align-items: center;
    gap: 10px;
    width: 100%;
    min-height: 40px;
    padding: 8px 12px;
    border-bottom: 1px solid var(--sc-page-border-soft);
    font-size: 13px;
    font-weight: 600;
    text-align: left;
}

.aroma-item:hover {
    background: #f8fafc;
}

.aroma-item.active {
    background: var(--sc-page-blue-light);
    color: var(--sc-page-blue-dark);
}

.aroma-code {
    min-width: 56px;
    color: var(--sc-page-muted);
    font-size: 11px;
    font-weight: 700;
}

.aroma-error {
    margin: 8px 0 0;
}

.aroma-confirm {
    display: flex;
    align-items: center;
    justify-content: center;
    width: 100%;
    height: 50px;
    min-height: 50px;
    margin: 12px 0 0;
    padding: 0 16px;
}

.aroma-confirm > span {
    overflow: hidden;
    white-space: nowrap;
    text-overflow: ellipsis;
}

.aroma-foot {
    display: grid;
    grid-template-columns: 1fr 1fr;
    gap: 10px;
    margin-top: 10px;
}

.mp-box {
    display: flex;
    flex-direction: column;
    gap: 6px;
    padding: 10px 12px;
    border: 1px solid var(--sc-page-border);
    border-radius: 10px;
    background: #f8fafc;
}

.mp-box.wait { border-color: #c8e6f6; background: var(--sc-page-blue-light); }
.mp-box.ok { border-color: #b7ead9; background: var(--sc-page-green-light); }
.mp-box.bad { border-color: #f5c2c7; background: var(--sc-page-red-light); }

.mp-charge {
    display: flex;
    align-items: center;
    justify-content: center;
    gap: 8px;
    width: 100%;
    height: 42px;
    border-radius: 10px;
    background: #009ee3;
    color: #fff;
    font-size: 13px;
    font-weight: 700;
}

.mp-charge:disabled {
    opacity: 0.5;
    cursor: not-allowed;
}

.mp-status {
    display: flex;
    align-items: center;
    gap: 8px;
    font-size: 13px;
}

.mp-amount {
    margin-left: auto;
    font-weight: 700;
    font-variant-numeric: tabular-nums;
}

.mp-dot {
    width: 9px;
    height: 9px;
    border-radius: 50%;
    background: var(--sc-page-muted);
}

.mp-box.wait .mp-dot { background: var(--sc-page-blue); animation: mp-pulse 1s infinite alternate; }
.mp-box.ok .mp-dot { background: var(--sc-page-green); }
.mp-box.bad .mp-dot { background: var(--sc-page-red); }

@keyframes mp-pulse {
    to { opacity: 0.3; }
}

.mp-hint {
    margin: 0;
    color: var(--sc-page-text-secondary);
    font-size: 11px;
}

.mp-actions {
    display: flex;
    gap: 6px;
}

.mp-actions:empty {
    display: none;
}

@media (max-width: 1100px) {
    .pos-layout {
        grid-template-columns: 1fr;
    }

    .pos-cart {
        position: static;
    }
}
</style>
