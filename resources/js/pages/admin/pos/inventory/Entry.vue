<script setup lang="ts">
import { Head, router, useForm } from '@inertiajs/vue3';
import { SearchX } from 'lucide-vue-next';
import { computed, reactive, ref } from 'vue';

import PageHeader from '@/components/admin/PageHeader.vue';
import EmptyState from '@/components/pos/EmptyState.vue';
import admin from '@/routes/admin';

interface Product {
    id: number;
    code: string | null;
    name: string;
    category: string | null;
    unit: string;
    stock: number;
    showcase: number;
    drawer: number;
}

const props = defineProps<{
    branch: { id: number; name: string } | null;
    branches: { id: number; name: string }[];
    canAllBranches: boolean;
    type: string;
    products: Product[];
}>();

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Panel', href: admin.dashboard() },
            { title: 'Existencias', href: admin.inventory.index() },
            { title: 'Entradas y ajustes', href: admin.inventory.entry() },
        ],
    },
});

const types = {
    entrada: {
        label: 'Agregar o quitar piezas',
        help: 'En "Entran" captura las piezas que llegaron; en "Se quitan", las que se capturaron de más. Se aplican en el lugar elegido (cajón o vitrina).',
        col: 'Entran',
    },
    ajuste: {
        label: 'Conteo físico (vitrina y cajón)',
        help: 'Captura lo que contaste en vitrina y en cajón; el sistema calcula la diferencia. Deja vacíos los productos que no contaste.',
        col: '',
    },
    a_vitrina: { label: 'Pasar del cajón a la vitrina', help: 'Surtir la vitrina con piezas del cajón. El total de la sucursal no cambia.', col: 'Piezas a vitrina' },
    a_cajon: { label: 'Regresar de la vitrina al cajón', help: 'Guardar piezas de la vitrina en el cajón. El total de la sucursal no cambia.', col: 'Piezas a cajón' },
    merma: { label: 'Merma / salida', help: 'Producto dañado, roto, muestra regalada, etc. Se resta primero de la vitrina y luego del cajón.', col: 'Piezas que salen' },
} as const;

type TypeKey = keyof typeof types;

const type = ref<TypeKey>((props.type in types ? props.type : 'entrada') as TypeKey);
const location = ref<'cajon' | 'vitrina'>('cajon');
const qty = reactive<Record<number, number | null>>({});
const removeQty = reactive<Record<number, number | null>>({});
const countShowcase = reactive<Record<number, number | null>>({});
const countDrawer = reactive<Record<number, number | null>>({});
const filter = ref('');

const form = useForm({ notes: '' });

const filled = (v: number | null | undefined): boolean => v !== null && v !== undefined && String(v) !== '';

const visible = computed(() => {
    const t = filter.value.trim().toLowerCase();

    return t ? props.products.filter((p) => p.name.toLowerCase().includes(t) || (p.code ?? '').toLowerCase().includes(t)) : props.products;
});

const captured = computed(() => {
    if (type.value === 'ajuste') {
        return props.products
            .filter((p) => filled(countShowcase[p.id]) || filled(countDrawer[p.id]))
            .map((p) => ({
                product_id: p.id,
                showcase: filled(countShowcase[p.id]) ? Number(countShowcase[p.id]) : p.showcase,
                drawer: filled(countDrawer[p.id]) ? Number(countDrawer[p.id]) : p.drawer,
            }));
    }

    if (type.value === 'entrada') {
        return props.products
            .filter((p) => Number(qty[p.id] || 0) > 0 || Number(removeQty[p.id] || 0) > 0)
            .map((p) => ({ product_id: p.id, quantity: Number(qty[p.id] || 0), remove: Number(removeQty[p.id] || 0) }));
    }

    return props.products
        .filter((p) => filled(qty[p.id]) && Number(qty[p.id]) > 0)
        .map((p) => ({ product_id: p.id, quantity: Number(qty[p.id]) }));
});

/** Cómo quedará: [vitrina, cajón]. */
const after = (p: Product): [number, number] | null => {
    if (type.value === 'ajuste') {
        if (!filled(countShowcase[p.id]) && !filled(countDrawer[p.id])) {
            return null;
        }

        return [filled(countShowcase[p.id]) ? Number(countShowcase[p.id]) : p.showcase, filled(countDrawer[p.id]) ? Number(countDrawer[p.id]) : p.drawer];
    }

    if (type.value === 'entrada') {
        if (!filled(qty[p.id]) && !filled(removeQty[p.id])) {
            return null;
        }

        const change = Number(qty[p.id] || 0) - Number(removeQty[p.id] || 0);

        return location.value === 'vitrina' ? [p.showcase + change, p.drawer] : [p.showcase, p.drawer + change];
    }

    if (!filled(qty[p.id])) {
        return null;
    }

    const n = Number(qty[p.id]);

    switch (type.value) {
        case 'a_vitrina':
            return [p.showcase + n, p.drawer - n];
        case 'a_cajon':
            return [p.showcase - n, p.drawer + n];
        default: {
            const fromShowcase = Math.min(p.showcase, n);

            return [p.showcase - fromShowcase, p.drawer - (n - fromShowcase)];
        }
    }
};

const submit = () => {
    form.transform((data) => ({
        ...data,
        branch_id: props.branch?.id,
        type: type.value,
        location: location.value,
        items: captured.value,
    })).post(admin.inventory.store().url);
};

const changeBranch = (e: Event) =>
    router.get(admin.inventory.entry().url, { branch_id: (e.target as HTMLSelectElement).value, type: type.value });

const notesRequired = computed(() => type.value === 'ajuste' || type.value === 'merma');
</script>

<template>
    <Head title="Entradas y ajustes" />

    <div class="admin-page">
        <PageHeader eyebrow="Inventario" title="Entradas y ajustes de inventario" :subtitle="branch ? `Sucursal: ${branch.name}` : ''" />

        <div v-if="!branch" class="alert alert-warn">Tu usuario no tiene sucursal asignada.</div>

        <template v-else>
            <div class="pos-filters">
                <label v-if="canAllBranches">
                    Sucursal
                    <select class="admin-form-input" :value="branch.id" @change="changeBranch">
                        <option v-for="b in branches" :key="b.id" :value="b.id">{{ b.name }}</option>
                    </select>
                </label>
                <label>
                    Tipo de movimiento
                    <select v-model="type" class="admin-form-input">
                        <option v-for="(t, key) in types" :key="key" :value="key">{{ t.label }}</option>
                    </select>
                </label>
                <label v-if="type === 'entrada'">
                    Lugar
                    <select v-model="location" class="admin-form-input">
                        <option value="cajon">Cajón</option>
                        <option value="vitrina">Vitrina</option>
                    </select>
                </label>
                <label style="flex: 1">
                    Notas / motivo {{ notesRequired ? '(obligatorio)' : '(opcional: proveedor, factura…)' }}
                    <input v-model="form.notes" type="text" class="admin-form-input" style="width: 100%" />
                </label>
            </div>

            <div class="alert alert-info">{{ types[type].help }} Los rellenos y los gramos no llevan inventario, por eso no aparecen aquí.</div>
            <div v-if="(form.errors as Record<string, string>).items || form.errors.notes" class="alert alert-error">
                {{ (form.errors as Record<string, string>).items || form.errors.notes }}
            </div>

            <div class="panel">
                <div class="panel-header">
                    <input v-model="filter" type="search" class="admin-form-input" placeholder="Filtrar productos…" style="max-width: 280px; height: 34px" />
                    <span class="muted">{{ captured.length }} productos capturados</span>
                </div>
                <div class="tbl-wrap">
                    <table class="tbl">
                        <thead>
                            <tr>
                                <th>Código</th>
                                <th>Producto</th>
                                <th class="num">Vitrina</th>
                                <th class="num">Cajón</th>
                                <th class="num">Total</th>
                                <template v-if="type === 'ajuste'">
                                    <th class="num">Conteo vitrina</th>
                                    <th class="num">Conteo cajón</th>
                                </template>
                                <th v-else class="num">{{ types[type].col }}</th>
                                <th v-if="type === 'entrada'" class="num">Se quitan</th>
                                <th class="num">Quedará (vitrina / cajón)</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-for="p in visible" :key="p.id">
                                <td class="muted">{{ p.code }}</td>
                                <td>
                                    <strong>{{ p.name }}</strong>
                                    <div class="muted">{{ p.category }}</div>
                                </td>
                                <td class="num">{{ p.showcase }}</td>
                                <td class="num">{{ p.drawer }}</td>
                                <td class="num"><strong>{{ p.stock }}</strong></td>
                                <template v-if="type === 'ajuste'">
                                    <td class="num"><input v-model.number="countShowcase[p.id]" type="number" min="0" class="qty-input" :placeholder="String(p.showcase)" /></td>
                                    <td class="num"><input v-model.number="countDrawer[p.id]" type="number" min="0" class="qty-input" :placeholder="String(p.drawer)" /></td>
                                </template>
                                <td v-else class="num"><input v-model.number="qty[p.id]" type="number" min="0" class="qty-input" :aria-label="`${types[type].col}: ${p.name}`" /></td>
                                <td v-if="type === 'entrada'" class="num"><input v-model.number="removeQty[p.id]" type="number" min="0" class="qty-input" :aria-label="`Se quitan: ${p.name}`" /></td>
                                <td class="num">
                                    <template v-if="after(p)">
                                        <strong :style="after(p)![0] < 0 || after(p)![1] < 0 ? 'color: var(--sc-page-red)' : ''">
                                            {{ after(p)![0] }} / {{ after(p)![1] }}
                                        </strong>
                                        <div class="muted">total {{ after(p)![0] + after(p)![1] }}</div>
                                    </template>
                                </td>
                            </tr>
                            <tr v-if="!visible.length"><td colspan="8" class="tbl-empty-cell"><EmptyState :icon="SearchX" small text="No se encontraron productos" sub="Prueba con otro nombre o código." /></td></tr>
                        </tbody>
                    </table>
                </div>
            </div>

            <div class="admin-form-actions">
                <button type="button" class="admin-btn admin-btn-primary" :disabled="form.processing || !captured.length" @click="submit">
                    {{ type === 'entrada' ? 'Guardar cambios' : `Registrar ${types[type].label.toLowerCase()}` }} ({{ captured.length }})
                </button>
            </div>
        </template>
    </div>
</template>
