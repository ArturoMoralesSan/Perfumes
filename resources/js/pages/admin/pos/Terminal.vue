<script setup lang="ts">
import { Head, router, useForm } from '@inertiajs/vue3';
import { Banknote, Check, CreditCard, Gift, Landmark, Minus, Plus, Search, ShoppingCart, Trash2, Wallet } from 'lucide-vue-next';
import { computed, nextTick, onMounted, ref, watch } from 'vue';

import { money } from '@/lib/pos';
import admin from '@/routes/admin';

interface Product {
    id: number;
    code: string | null;
    name: string;
    category: string | null;
    unit: string;
    price: number;
    /** Lleva inventario (envases). Rellenos y gramos no: stock = null. */
    track_stock: boolean;
    stock: number | null;
    showcase: number | null;
    is_refillable: boolean;
    /** Gramos de fragancia por pieza (0 = no descuenta). Los productos en gramos usan la cantidad. */
    fragrance_grams: number;
}

interface Aroma {
    id: number;
    code: string;
    name: string;
    gender: string;
    /** Gramos de esta fragancia en los frascos de la sucursal. */
    grams: number;
    /** Precios especiales de esta fragancia: { id de producto: precio }. */
    prices: Record<number, number>;
}

interface PaymentMethod {
    id: number;
    name: string;
    code: string;
}

interface CartLine {
    product: Product;
    aroma: Aroma | null;
    quantity: number;
    /** Obsequio: va en $0 pero descuenta inventario y fragancia. */
    gift: boolean;
    giftReason: string;
}

interface PaymentLine {
    payment_method_id: number;
    amount: number;
    /** Referencia del voucher (tarjeta) o folio de la transferencia. */
    reference: string;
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
    canGift: boolean;
    closedToday: boolean;
    currentUserId: number;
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

/** Precio del producto con esa fragancia: el especial si lo tiene; si no, el normal. */
const priceOf = (p: Product, a: Aroma | null): number => a?.prices[p.id] ?? p.price;
const hasSpecialPrice = (p: Product, a: Aroma | null): boolean => priceOf(p, a) !== p.price;

const unitPrice = (l: CartLine): number => (l.gift ? 0 : priceOf(l.product, l.aroma));

/** El siguiente producto que se agregue va de obsequio (se apaga solo al agregarlo, para no regalar de más). */
const giftMode = ref(false);

/** Va de obsequio si se activó el botón o si el producto no tiene precio (ej. muestras). */
const goesAsGift = (p: Product, a: Aroma | null = null): boolean => props.canGift && (giftMode.value || priceOf(p, a) <= 0);

/** Piezas que aún se pueden vender (Infinity si el producto no lleva inventario). */
const available = (product: Product): number => (product.track_stock ? (product.stock ?? 0) - inCart(product.id) : Infinity);

/* ---------------- Gramos de fragancia ---------------- */

const round2 = (n: number): number => Math.round(n * 100) / 100;
const fmtGrams = (n: number): string => `${round2(n).toLocaleString('es-MX')} g`;

/** Gramos que se descuentan de los frascos por N piezas del producto. */
const gramsFor = (product: Product, qty: number): number => {
    if (!product.is_refillable) {
        return 0;
    }

    return product.unit === 'g' ? qty : round2((product.fragrance_grams || 0) * qty);
};

/** Gramos de una fragancia que ya ocupa el carrito (opcionalmente sin contar una línea). */
const gramsInCart = (aromaId: number, except: CartLine | null = null): number =>
    cart.value.filter((l) => l !== except && l.aroma?.id === aromaId).reduce((s, l) => s + gramsFor(l.product, l.quantity), 0);

const gramsLeft = (aroma: Aroma, except: CartLine | null = null): number => round2(aroma.grams - gramsInCart(aroma.id, except));

/**
 * Mensaje si no alcanzan los gramos; null si sí alcanzan.
 * Aunque el producto no tenga gramos capturados, la fragancia debe tener stock.
 */
const gramsShortage = (aroma: Aroma | null, needed: number, except: CartLine | null = null): string | null => {
    if (!aroma) {
        return null;
    }

    const left = gramsLeft(aroma, except);

    if (Math.max(needed, 0.01) <= left + 0.001) {
        return null;
    }

    return needed > 0
        ? `No se puede rellenar con ${aroma.code} · ${aroma.name} por falta de stock: quedan ${fmtGrams(Math.max(left, 0))} y se necesitan ${fmtGrams(needed)}.`
        : `No se puede rellenar con ${aroma.code} · ${aroma.name}: no hay stock de esta fragancia.`;
};

const addLine = (product: Product, aroma: Aroma | null, qty = 1, gift = false): boolean => {
    errorMsg.value = null;

    if (!gift && priceOf(product, aroma) <= 0) {
        errorMsg.value = `"${product.name}" no tiene precio. Captúralo en Inventario › Productos.`;

        return false;
    }

    if (qty > available(product)) {
        errorMsg.value = `Sin existencia suficiente de "${product.name}" (disponible: ${available(product)}).`;

        return false;
    }

    const shortage = gramsShortage(aroma, gramsFor(product, qty));

    if (shortage) {
        errorMsg.value = shortage;

        return false;
    }

    const line = cart.value.find((l) => l.product.id === product.id && (l.aroma?.id ?? null) === (aroma?.id ?? null) && l.gift === gift);

    if (line) {
        line.quantity += qty;
    } else {
        cart.value.push({ product, aroma, quantity: qty, gift, giftReason: '' });
    }

    return true;
};

/** Al tocar un producto: si lleva fragancia se abre el selector. */
/** Rellenable (que no se vende por gramo) sin gramos de fragancia capturados. */
const missingGrams = (p: Product): boolean => p.is_refillable && p.unit !== 'g' && !(p.fragrance_grams > 0);

const add = (product: Product): void => {
    errorMsg.value = null;

    if (missingGrams(product)) {
        errorMsg.value = `Faltan los gramos de fragancia de "${product.name}". Captúralos en Inventario › Productos / envases.`;

        return;
    }

    if (product.is_refillable) {
        openPicker(product);

        return;
    }

    if (addLine(product, null, 1, goesAsGift(product))) {
        giftMode.value = false;
    }
};

const increment = (line: CartLine): void => {
    addLine(line.product, line.aroma, 1, line.gift);
};

/** Marca o desmarca una línea como obsequio (si ya hay otra igual, se juntan). */
const toggleGift = (line: CartLine): void => {
    errorMsg.value = null;
    const gift = !line.gift;
    const twin = cart.value.find((l) => l !== line && l.product.id === line.product.id && l.aroma?.id === line.aroma?.id && l.gift === gift);

    if (twin) {
        twin.quantity += line.quantity;
        remove(line);

        return;
    }

    line.gift = gift;
    line.giftReason = '';
};

const setQty = (line: CartLine, qty: number): void => {
    errorMsg.value = null;
    const value = Math.max(1, Math.floor(Number(qty) || 1));
    const others = inCart(line.product.id) - line.quantity;

    if (line.product.track_stock && value + others > (line.product.stock ?? 0)) {
        errorMsg.value = `Sin existencia suficiente de "${line.product.name}" (disponible: ${(line.product.stock ?? 0) - others}).`;
        line.quantity = Math.max(1, (line.product.stock ?? 0) - others);

        return;
    }

    const shortage = gramsShortage(line.aroma, gramsFor(line.product, value), line);

    if (shortage) {
        errorMsg.value = shortage;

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

            // Luego las que tienen stock suficiente; las agotadas al final.
            const usable = (x: Aroma) => (canUse(x) ? 0 : 1);

            return exact(a) - exact(b) || usable(a) - usable(b) || a.name.localeCompare(b.name);
        })
        .slice(0, 60);
});

const isGrams = computed(() => picker.value?.product.unit === 'g');

const openPicker = (product: Product, line: CartLine | null = null): void => {
    errorMsg.value = null;
    picker.value = { product, line };
    aromaSearch.value = '';
    aromaGender.value = null;
    pickedAroma.value = line?.aroma ?? null;
    pickerQty.value = line ? line.quantity : 1;
    extraGrams.value = null;
    nextTick(() => aromaInput.value?.focus());
};

const closePicker = (): void => {
    picker.value = null;
    nextTick(() => searchInput.value?.focus());
};

/** Cerrar sin agregar: también quita el aviso que haya quedado. */
const cancelPicker = (): void => {
    errorMsg.value = null;
    closePicker();
};

/** Gramos que pide lo que se está agregando (o la línea que cambia de fragancia). */
const pickerNeeded = computed((): number => {
    if (!picker.value) {
        return 0;
    }

    const { product, line } = picker.value;

    return gramsFor(product, line ? line.quantity : Math.max(1, Math.floor(Number(pickerQty.value) || 1)));
});

/** Solo se pueden elegir fragancias con gramos suficientes. */
const canUse = (a: Aroma): boolean => !gramsShortage(a, pickerNeeded.value, picker.value?.line ?? null);

const pick = (a: Aroma): void => {
    if (canUse(a)) {
        pickedAroma.value = a;
        errorMsg.value = null;
    } else {
        errorMsg.value = gramsShortage(a, pickerNeeded.value, picker.value?.line ?? null);
    }
};

const pickFirst = (): void => {
    const first = filteredAromas.value.find(canUse);

    if (first) {
        pickedAroma.value = first;
    } else if (filteredAromas.value.length) {
        pick(filteredAromas.value[0]);
    }
};

// Al buscar otra fragancia, el aviso de la anterior ya no aplica.
watch([aromaSearch, aromaGender], () => {
    if (picker.value) {
        errorMsg.value = null;
    }
});

// Si al cambiar las piezas la fragancia elegida ya no alcanza, se quita la selección.
watch(pickerNeeded, () => {
    if (!picker.value) {
        return;
    }

    errorMsg.value = null;

    if (pickedAroma.value && !canUse(pickedAroma.value)) {
        pickedAroma.value = null;
    }
});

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
        // Cambiar la fragancia de una línea existente
        const shortage = gramsShortage(aroma, gramsFor(line.product, line.quantity), line);

        if (shortage) {
            errorMsg.value = shortage;

            return;
        }

        line.aroma = aroma;
        closePicker();

        return;
    }

    const qty = Math.max(1, Math.floor(Number(pickerQty.value) || 1));
    const gift = goesAsGift(product, aroma);
    const grams = gift ? 0 : Math.floor(Number(extraGrams.value) || 0);
    const extra = grams > 0 && gramsProduct.value && !isGrams.value ? gramsFor(gramsProduct.value, grams) : 0;

    // Revisa juntos la pieza y los gramos extras antes de agregar cualquiera de los dos.
    const shortage = gramsShortage(aroma, gramsFor(product, qty) + extra);

    if (shortage) {
        errorMsg.value = shortage;

        return;
    }

    if (!addLine(product, aroma, qty, gift)) {
        return;
    }

    giftMode.value = false;

    if (grams > 0 && gramsProduct.value && !isGrams.value) {
        addLine(gramsProduct.value, aroma, grams);
    }

    closePicker();
};

const remove = (line: CartLine): void => {
    errorMsg.value = null;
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

/** Descuento en % sobre el subtotal (0 a 100). */
const discountPercent = ref<number | string | null>(null);
const subtotal = computed(() =>
    round(cart.value.reduce((s, l) => s + unitPrice(l) * l.quantity, 0)),
);
const percent = computed(() => (props.canDiscount ? round(Math.min(Math.max(Number(discountPercent.value) || 0, 0), 100)) : 0));
/** Importe del descuento, en centavos enteros igual que en el servidor. */
const discountAmount = computed(() => Math.floor((Math.round(subtotal.value * 100) * Math.round(percent.value * 100) + 5000) / 10000) / 100);
const total = computed(() => round(Math.max(subtotal.value - discountAmount.value, 0)));

/** Al salir del campo se deja el porcentaje que realmente se aplica. */
const fixPercent = (): void => {
    discountPercent.value = percent.value || null;
};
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
const isSelected = (method: PaymentMethod): boolean => payments.value.some((p) => p.payment_method_id === method.id);

/**
 * Formas de pago como interruptores: se pueden combinar todas (efectivo, tarjeta, transferencia).
 * La primera toma el total; cada una que se agrega toma lo que falta.
 */
const toggleMethod = (method: PaymentMethod): void => {
    const index = payments.value.findIndex((p) => p.payment_method_id === method.id);

    if (index >= 0) {
        payments.value.splice(index, 1);
        rebalance();
    } else {
        const rest = round(Math.max(total.value - paid.value, 0));
        payments.value.push({ payment_method_id: method.id, amount: payments.value.length ? rest : total.value, reference: '' });
    }

    if (cashAmount.value <= 0) {
        cashReceived.value = null;
    }
};

/** Ajusta una línea para que la suma cuadre con el total. */
const rebalance = (except: PaymentLine | null = null): void => {
    const target = [...payments.value].reverse().find((p) => p !== except);

    if (!target) {
        return;
    }

    const others = payments.value.filter((p) => p !== target).reduce((sum, p) => sum + (Number(p.amount) || 0), 0);
    target.amount = round(Math.max(total.value - others, 0));
};

/** Al escribir un monto, la otra forma de pago toma el resto. */
const onAmountInput = (p: PaymentLine): void => {
    if (payments.value.length > 1) {
        rebalance(p);
    }
};

/** Llena esta línea con lo que falta por cubrir. */
const fillRest = (p: PaymentLine): void => {
    const others = payments.value.filter((x) => x !== p).reduce((sum, x) => sum + (Number(x.amount) || 0), 0);
    p.amount = round(Math.max(total.value - others, 0));
};

// Si cambia el total, la última forma de pago absorbe la diferencia.
watch(total, () => {
    if (payments.value.length === 1) {
        payments.value[0].amount = total.value;
    } else if (payments.value.length > 1) {
        rebalance();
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

const cardId = computed(() => props.paymentMethods.find((m) => m.code === 'card')?.id);
const isCard = (p: PaymentLine): boolean => p.payment_method_id === cardId.value;

/** La tarjeta se cobra en la terminal bancaria: falta la referencia del voucher. */
const missingCardReference = computed(() => payments.value.some((p) => isCard(p) && Number(p.amount) > 0 && !p.reference.trim()));

/* ---------------- Venta ---------------- */

const sellerId = ref<number>(props.currentUserId);
const customerName = ref('');
const notes = ref('');

const form = useForm({});

const canSubmit = computed(
    () =>
        !props.closedToday &&
        cart.value.length > 0 &&
        (total.value === 0 || payments.value.length > 0) &&
        Math.abs(remaining.value) < 0.01 &&
        !cashShort.value &&
        !missingCardReference.value &&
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
        discount_percent: percent.value,
        notes: notes.value || null,
        cash_received: cashAmount.value > 0 ? Number(cashReceived.value || cashAmount.value) : null,
        items: cart.value.map((l) => ({ product_id: l.product.id, aroma_id: l.aroma?.id ?? null, quantity: l.quantity, is_gift: l.gift, gift_reason: l.gift ? l.giftReason.trim() || null : null })),
        payments: payments.value
            .filter((p) => Number(p.amount) > 0)
            .map((p) => ({
                payment_method_id: p.payment_method_id,
                amount: Number(p.amount),
                reference: p.reference.trim() || null,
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
    cart.value = [];
    giftMode.value = false;
    payments.value = [];
    discountPercent.value = null;
    cashReceived.value = null;
    customerName.value = '';
    notes.value = '';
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

                <button v-if="canGift" type="button" class="pos-gift-mode" :class="{ active: giftMode }" :aria-pressed="giftMode" @click="((giftMode = !giftMode), (errorMsg = null))">
                    <Gift :size="16" />
                    {{ giftMode ? 'Elige el producto que va de obsequio ($0)' : 'Agregar como obsequio' }}
                </button>

                <div class="pos-grid">
                    <button
                        v-for="p in filtered"
                        :key="p.id"
                        type="button"
                        class="pos-card"
                        :class="{ disabled: available(p) <= 0 || (p.price <= 0 && !goesAsGift(p)) || missingGrams(p), selected: inCart(p.id) > 0 }"
                        @click="add(p)"
                    >
                        <span class="pos-card-code">
                            {{ p.code }}
                            <span class="pos-kind" :class="{ sealed: !p.is_refillable }">{{ p.is_refillable ? 'Rellenable' : 'Cerrado' }}</span>
                        </span>
                        <span class="pos-card-name">{{ p.name }}</span>
                        <span class="pos-card-price">{{ goesAsGift(p) ? 'Obsequio $0' : p.price > 0 ? money(p.price) : 'Sin precio' }}{{ p.unit === 'g' && !goesAsGift(p) ? ' /g' : '' }}</span>
                        <span v-if="p.track_stock" class="pos-card-stock" :class="{ low: available(p) <= 0 }">
                            Exist.: {{ available(p) }} {{ p.unit }}<template v-if="p.showcase !== null"> · vitrina {{ p.showcase }}</template>
                        </span>
                        <span v-else class="pos-card-stock">Sin inventario</span>
                        <span v-if="missingGrams(p)" class="pos-card-stock low">Faltan gramos de fragancia</span>
                        <span v-else-if="p.is_refillable && p.unit !== 'g'" class="pos-card-stock">Lleva {{ p.fragrance_grams }} g de fragancia</span>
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
                    <div v-for="line in cart" :key="line.product.id + '-' + (line.aroma?.id ?? 0) + (line.gift ? '-g' : '')" class="pos-line">
                        <div class="pos-line-info">
                            <strong>{{ line.product.name }}</strong>
                            <button v-if="line.product.is_refillable" type="button" class="pos-aroma" title="Cambiar fragancia" @click="openPicker(line.product, line)">
                                {{ line.aroma?.code }} · {{ line.aroma?.name }}
                            </button>
                            <span v-else class="pos-aroma empty">Producto cerrado</span>
                            <span class="muted">{{ money(unitPrice(line)) }} c/u{{ !line.gift && hasSpecialPrice(line.product, line.aroma) ? ' (precio especial)' : '' }}<template v-if="line.aroma && gramsFor(line.product, line.quantity) > 0"> · {{ fmtGrams(gramsFor(line.product, line.quantity)) }} de fragancia</template></span>
                            <button
                                v-if="canGift && (!line.gift || priceOf(line.product, line.aroma) > 0)"
                                type="button"
                                class="pos-gift"
                                :class="{ active: line.gift }"
                                :title="line.gift ? 'Volver a cobrar este producto' : 'Dar gratis este producto'"
                                @click="toggleGift(line)"
                            >
                                <Gift :size="11" /> {{ line.gift ? 'Obsequio · quitar' : 'Dar de obsequio' }}
                            </button>
                            <span v-else-if="line.gift" class="pos-gift active"><Gift :size="11" /> Obsequio</span>
                            <input v-if="line.gift" v-model="line.giftReason" type="text" maxlength="255" class="pos-gift-reason" placeholder="Motivo (opcional)" />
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
                        <span>Descuento %</span>
                        <span>
                            <span v-if="discountAmount > 0" style="margin-right: 8px">-{{ money(discountAmount) }}</span>
                            <input v-model.number="discountPercent" type="number" min="0" max="100" step="any" placeholder="0" aria-label="Descuento en porcentaje" class="qty-input" @blur="fixPercent" />
                        </span>
                    </div>
                    <div class="pos-total"><span>Total</span><span>{{ money(total) }}</span></div>
                </div>

                <!-- PAGO -->
                <div v-if="cart.length && total === 0" class="pos-section">
                    <p class="pos-hint">El total es $0: no se pide forma de pago y el ticket sale en $0.</p>
                </div>
                <div v-else class="pos-section">
                    <span class="pos-label">Forma de pago</span>

                    <div class="pos-methods">
                        <button
                            v-for="m in paymentMethods"
                            :key="m.id"
                            type="button"
                                                        :class="{ active: isSelected(m) }"
                            :aria-pressed="isSelected(m)"
                            @click="toggleMethod(m)"
                        >
                            <span v-if="isSelected(m) && payments.length > 1" class="pos-method-check"><Check :size="10" :stroke-width="3" /></span>
                            <component :is="methodIcon(m.code)" :size="16" />
                            {{ m.name }}
                        </button>
                    </div>

                    <p class="pos-hint">
                        {{ payments.length > 1 ? 'Pago combinado: reparte el total entre las formas elegidas.' : 'Toca otra forma de pago para combinarlas (ej. efectivo + tarjeta).' }}
                    </p>

                    <div v-if="payments.length > 1" class="pos-split">
                        <div v-for="p in payments" :key="p.payment_method_id" class="pos-split-row">
                            <span class="pos-split-name">
                                <component :is="methodIcon(paymentMethods.find((m) => m.id === p.payment_method_id)?.code ?? '')" :size="14" />
                                {{ methodName(p.payment_method_id) }}
                            </span>
                            <input
                                v-model.number="p.amount"
                                type="number"
                                min="0"
                                step="0.01"
                                class="qty-input"
                                @input="onAmountInput(p)"
                            />
                            <button type="button" class="pos-rest" :disabled="remaining <= 0" title="Llenar con lo que falta" @click="fillRest(p)">Resto</button>
                        </div>
                    </div>

                    <template v-for="(p, i) in payments.filter((x) => x.payment_method_id !== cashId)" :key="'ref' + i">
                        <label class="pos-field">
                            <span v-if="isCard(p)">Referencia del voucher · {{ money(Number(p.amount) || 0) }} <b class="req">*</b></span>
                            <span v-else>Referencia {{ methodName(p.payment_method_id) }} (opcional)</span>
                            <input
                                v-model="p.reference"
                                type="text"
                                maxlength="255"
                                class="admin-form-input"
                                :class="{ 'is-missing': isCard(p) && Number(p.amount) > 0 && !p.reference.trim() }"
                                :placeholder="isCard(p) ? 'No. de autorización o últimos 4 dígitos' : 'Folio o clave de rastreo'"
                            />
                        </label>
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

                    <div v-if="missingCardReference && Math.abs(remaining) < 0.01" class="alert alert-warn" style="margin: 8px 0 0">
                        Escribe la referencia del voucher de la terminal para poder cobrar.
                    </div>

                    <div v-if="payments.length && Math.abs(remaining) >= 0.01" class="alert alert-warn" style="margin: 8px 0 0">
                        {{ remaining > 0 ? `Faltan ${money(remaining)} por asignar a una forma de pago.` : `Los pagos exceden el total por ${money(-remaining)}.` }}
                    </div>
                </div>

                <div v-if="errorMsg" class="alert alert-error" style="margin: 0 14px 10px">{{ errorMsg }}</div>

                <button type="button" class="pos-pay" :disabled="!canSubmit" @click="submit">
                    {{ form.processing ? 'Registrando…' : cart.length && total === 0 ? 'Registrar sin cobro ($0)' : `Cobrar ${money(total)}` }}
                </button>
            </aside>
        </div>

        <!-- SELECTOR DE FRAGANCIA -->
        <div v-if="picker" class="aroma-backdrop" @click.self="cancelPicker" @keydown.esc="cancelPicker">
            <div class="aroma-modal">
                <div class="aroma-head">
                    <div>
                        <p class="admin-page-eyebrow" style="margin: 0">{{ picker.line ? 'Cambiar fragancia' : goesAsGift(picker.product, pickedAroma) ? 'Obsequio · fragancia para' : 'Fragancia para' }}</p>
                        <strong>{{ picker.product.name }}</strong>
                    </div>
                    <button type="button" class="pos-clear" @click="cancelPicker">Cerrar</button>
                </div>

                <input
                    ref="aromaInput"
                    v-model="aromaSearch"
                    type="search"
                    class="aroma-search"
                    placeholder="Clave (M1092, 1092) o nombre… Enter elige el primero"
                    @keydown.enter.prevent="pickFirst"
                    @keydown.esc.stop="cancelPicker"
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
                        :class="{ active: pickedAroma?.id === a.id, disabled: !canUse(a) }"
                        :aria-disabled="!canUse(a)"
                        :title="canUse(a) ? '' : 'Sin stock suficiente de esta fragancia'"
                        @click="pick(a)"
                        @dblclick="canUse(a) && (pick(a), confirmPicker())"
                    >
                        <span class="aroma-code">{{ a.code }}</span>
                        {{ a.name }}
                        <span v-if="hasSpecialPrice(picker.product, a) && !goesAsGift(picker.product, a)" class="badge badge-amber">{{ money(priceOf(picker.product, a)) }}{{ isGrams ? '/g' : '' }}</span>
                        <span class="muted" style="margin-left: auto">{{ genderLabel[a.gender] }}</span>
                        <span class="aroma-grams" :class="{ out: !canUse(a) }">
                            {{ gramsLeft(a, picker.line) > 0 ? fmtGrams(gramsLeft(a, picker.line)) : 'Sin stock' }}
                        </span>
                    </button>
                    <p v-if="!filteredAromas.length" class="muted" style="padding: 14px; text-align: center">Sin fragancias con esa búsqueda.</p>
                </div>

                <div v-if="!picker.line" class="aroma-foot">
                    <label class="pos-field">
                        <span>{{ isGrams ? 'Gramos' : 'Piezas' }}</span>
                        <input v-model.number="pickerQty" type="number" min="1" class="admin-form-input" @keydown.enter.prevent="confirmPicker" />
                    </label>
                    <label v-if="!isGrams && gramsProduct && !goesAsGift(picker.product, pickedAroma)" class="pos-field">
                        <span>Gramos extras ({{ money(priceOf(gramsProduct, pickedAroma)) }}/g)</span>
                        <input v-model.number="extraGrams" type="number" min="0" class="admin-form-input" placeholder="0" @keydown.enter.prevent="confirmPicker" />
                    </label>
                </div>

                <div v-if="errorMsg" class="alert alert-error aroma-error">{{ errorMsg }}</div>

                <button type="button" class="pos-pay aroma-confirm" :disabled="!pickedAroma" @click="confirmPicker">
                    <span>{{ pickedAroma ? `${picker.line ? 'Usar' : 'Agregar con'} ${pickedAroma.code} · ${pickedAroma.name}` : 'Elige una fragancia' }}</span>
                </button>
            </div>
        </div>
    </div>
</template>

<style scoped>
.pos-gift-mode {
    display: flex;
    align-items: center;
    gap: 8px;
    margin-bottom: 12px;
    padding: 9px 14px;
    border: 1px dashed var(--sc-page-border);
    border-radius: 10px;
    background: #fff;
    color: var(--sc-page-text-secondary);
    font-size: 12px;
    font-weight: 600;
}

.pos-gift-mode.active {
    border: 1px solid #0f8a72;
    background: var(--sc-page-green-light);
    color: #0f8a72;
}

.pos-gift {
    display: inline-flex;
    align-items: center;
    align-self: flex-start;
    gap: 4px;
    margin-top: 3px;
    padding: 2px 7px;
    border: 1px solid var(--sc-page-border);
    border-radius: 6px;
    background: #fff;
    color: var(--sc-page-text-secondary);
    font-size: 10px;
    font-weight: 600;
}

.pos-gift.active {
    border-color: transparent;
    background: var(--sc-page-green-light);
    color: #0f8a72;
}

.pos-gift-reason {
    width: 100%;
    margin-top: 4px;
    padding: 3px 7px;
    border: 1px solid var(--sc-page-border);
    border-radius: 6px;
    font-size: 11px;
}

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

.pos-split {
    display: flex;
    flex-direction: column;
    gap: 6px;
}

.pos-split-name {
    display: flex;
    align-items: center;
    gap: 6px;
    color: var(--sc-page-text);
    font-size: 12px;
    font-weight: 600;
}

.pos-rest {
    height: 32px;
    padding: 0 10px;
    border: 1px solid #dfe3e9;
    border-radius: 8px;
    background: #fff;
    color: var(--sc-page-text-secondary);
    font-size: 11px;
    font-weight: 600;
}

.pos-rest:hover:not(:disabled) {
    border-color: #c4cbd6;
    color: var(--navy);
}

.pos-rest:disabled {
    opacity: 0.45;
    cursor: not-allowed;
}

.pos-hint {
    margin: 0;
    color: var(--sc-page-muted);
    font-size: 11px;
}

.pos-methods button {
    position: relative;
}

.pos-method-check {
    position: absolute;
    top: 6px;
    right: 6px;
    display: flex;
    align-items: center;
    justify-content: center;
    width: 16px;
    height: 16px;
    border-radius: 999px;
    background: var(--ui-accent);
    color: #fff;
}

.pos-split-row {
    display: grid;
    grid-template-columns: 1fr 110px auto;
    gap: 6px;
    align-items: center;
}

.pos-split-row .admin-form-input {
    height: 32px;
    font-size: 12px;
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

.aroma-item.disabled {
    cursor: not-allowed;
    opacity: 0.5;
    background: #fafafa;
}

.aroma-item.disabled:hover {
    background: #fafafa;
}

.aroma-item.active {
    background: var(--sc-page-blue-light);
    color: var(--sc-page-blue-dark);
}

.aroma-grams {
    min-width: 64px;
    font-size: 12px;
    font-weight: 600;
    text-align: right;
    color: #0f8a72;
}

.aroma-grams.out {
    color: var(--sc-page-red);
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

.pos-field .req {
    color: var(--sc-page-red);
}

.pos-field .admin-form-input.is-missing {
    border-color: #f2b8be;
    background: #fffafa;
}

@media (max-width: 1100px) {
    .pos-layout {
        grid-template-columns: 1fr;
    }

    .pos-cart {
        position: static;
    }
}
/* =========================================================
   Capa visual del punto de venta (sobria)
   ========================================================= */

.pos-search input {
    border-color: var(--card-border);
    box-shadow: var(--card-shadow);
}

.pos-search input:focus {
    border-color: #6ea6ff;
    box-shadow: var(--ring-focus);
}

.pos-cats button {
    border-color: #dfe3e9;
    transition: border-color 0.15s ease, color 0.15s ease, background-color 0.15s ease;
}

.pos-cats button:hover {
    border-color: #c4cbd6;
    color: var(--navy);
}

.pos-cats button.active {
    border-color: var(--navy);
    background: var(--navy);
    color: #fff;
}

.pos-card {
    border-color: var(--card-border);
    box-shadow: var(--card-shadow);
    transition: border-color 0.15s ease, box-shadow 0.2s ease;
}

.pos-card:hover {
    border-color: #cdd5e1;
    box-shadow: var(--card-shadow-hover);
}

.pos-card.selected {
    border-color: var(--ui-accent);
    background: #fff;
    box-shadow: 0 0 0 1px var(--ui-accent), var(--card-shadow);
}

.pos-card-price {
    color: var(--navy);
    font-size: 15px;
}

.pos-card-qty {
    background: var(--ui-accent);
}

.pos-cart {
    border-color: var(--card-border);
    box-shadow: var(--card-shadow-hover);
}

.pos-cart-head {
    font-weight: 700;
}

.pos-totals {
    background: #fafbfc;
}

.pos-total {
    font-size: 22px;
}

.pos-methods button {
    border-color: #dfe3e9;
    background: #fff;
    transition: border-color 0.15s ease, color 0.15s ease, background-color 0.15s ease;
}

.pos-methods button:hover:not(:disabled) {
    border-color: #c4cbd6;
    color: var(--navy);
}

.pos-methods button.active {
    border-color: var(--ui-accent);
    background: #f3f8ff;
    color: #0050c8;
    box-shadow: 0 0 0 1px var(--ui-accent);
}

.pos-cash {
    border-color: var(--card-border);
    background: #fafbfc;
}

.pos-quick button:hover {
    border-color: #c4cbd6;
    color: var(--navy);
}

.pos-pay {
    background: var(--sc-page-green);
    box-shadow: 0 1px 2px rgba(16, 24, 40, 0.08);
    transition: background-color 0.15s ease;
}

.pos-pay:hover:not(:disabled) {
    background: #13a287;
}

.pos-pay:disabled {
    background: #d5dbe3;
    color: #fff;
}

.aroma-modal {
    box-shadow: 0 20px 50px rgba(16, 24, 40, 0.18);
}
</style>
