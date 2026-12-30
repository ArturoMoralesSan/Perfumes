<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import { Edit, Package, Plus, Trash2 } from 'lucide-vue-next';
import Swal from 'sweetalert2';
import { ref } from 'vue';

import PageHeader from '@/components/admin/PageHeader.vue';
import EmptyState from '@/components/pos/EmptyState.vue';
import Pager from '@/components/pos/Pager.vue';
import { applyFilters, money, num  } from '@/lib/pos';
import type {Paginated} from '@/lib/pos';
import admin from '@/routes/admin';

const props = defineProps<{
    products: Paginated<any>;
    filters: { search: string };
}>();

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Panel', href: admin.dashboard() },
            { title: 'Productos', href: admin.products.index() },
        ],
    },
});

const search = ref(props.filters.search ?? '');
const submit = () => applyFilters(admin.products.index().url, { search: search.value });

const toggleRefillable = (p: any, value: boolean) => {
    router.patch(admin.products.refillable(p.id).url, { is_refillable: value }, { preserveScroll: true, preserveState: true });
};

const destroy = async (p: any) => {
    const r = await Swal.fire({
        title: `¿Eliminar "${p.name}"?`,
        text: 'Si el producto ya tiene ventas o movimientos solo se desactivará para conservar el historial.',
        icon: 'warning',
        showCancelButton: true,
        confirmButtonText: 'Sí, continuar',
        cancelButtonText: 'Cancelar',
        reverseButtons: true,
    });

    if (r.isConfirmed) {
        router.delete(admin.products.destroy(p.id).url, { preserveScroll: true });
    }
};
</script>

<template>
    <Head title="Productos" />

    <div class="admin-page">
        <PageHeader
            eyebrow="Inventario"
            title="Productos"
            subtitle="Envases rellenables (se llenan con la fragancia que elija el cliente) y productos cerrados. Los productos sin precio no se pueden vender."
            :actions="[{ label: 'Nuevo producto', href: admin.products.create().url, icon: Plus }]"
        />

        <form class="pos-filters" @submit.prevent="submit">
            <label style="flex: 1">Buscar<input v-model="search" type="search" class="admin-form-input" placeholder="Nombre, código o categoría" style="width: 100%" /></label>
            <button type="submit" class="admin-btn admin-btn-primary">Buscar</button>
        </form>

        <div class="panel">
            <div class="tbl-wrap">
                <table class="tbl">
                    <thead>
                        <tr>
                            <th>Código</th>
                            <th>Producto</th>
                            <th>Categoría</th>
                            <th>Unidad</th>
                            <th class="center">Rellenable</th>
                            <th class="num">Gramos de fragancia</th>
                            <th class="num">Precio</th>
                            <th class="num">Stock mínimo</th>
                            <th class="num">Existencia total</th>
                            <th>Estado</th>
                            <th class="num">Acciones</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="p in products.data" :key="p.id">
                            <td class="muted">{{ p.code }}</td>
                            <td>
                                <strong>{{ p.name }}</strong>
                            </td>
                            <td>{{ p.category }}</td>
                            <td>{{ p.unit }}</td>
                            <td class="center">
                                <label class="admin-switch" :title="p.is_refillable ? 'Rellenable: pide fragancia al vender' : 'Producto cerrado: se vende sin fragancia'">
                                    <input type="checkbox" :checked="p.is_refillable" @change="toggleRefillable(p, ($event.target as HTMLInputElement).checked)" />
                                    <span class="admin-switch-slider"></span>
                                </label>
                                <div class="muted">{{ p.is_refillable ? 'Sí' : 'No (cerrado)' }}</div>
                            </td>
                            <td class="num">
                                <template v-if="!p.is_refillable">—</template>
                                <span v-else-if="p.unit === 'g'" class="muted">1 g por gramo</span>
                                <span v-else-if="Number(p.fragrance_grams) > 0">{{ Number(p.fragrance_grams) }} g c/u</span>
                                <span v-else class="badge badge-red" title="No descuenta gramos del inventario de fragancias hasta capturarlo">Sin capturar</span>
                                <div v-if="p.is_refillable && p.unit !== 'g' && Number(p.perfumol_grams) > 0" class="muted">+ {{ Number(p.perfumol_grams) }} g perfumol (fijador)</div>
                            </td>
                            <td class="num">
                                <span v-if="Number(p.price) > 0">{{ money(p.price) }}</span>
                                <span v-else class="badge badge-red">Sin precio</span>
                            </td>
                            <td class="num">{{ p.track_stock ? p.min_stock : '—' }}</td>
                            <td class="num">
                                <template v-if="p.track_stock">{{ num(p.total_stock ?? 0) }}</template>
                                <span v-else class="badge">Sin inventario</span>
                            </td>
                            <td>
                                <span class="badge" :class="p.is_active ? 'badge-green' : 'badge-red'">{{ p.is_active ? 'Activo' : 'Inactivo' }}</span>
                            </td>
                            <td class="num" style="white-space: nowrap">
                                <Link :href="admin.products.edit(p.id).url" class="admin-btn admin-btn-secondary btn-sm"><Edit :size="13" /></Link>
                                <button type="button" class="admin-btn admin-btn-secondary btn-sm" style="margin-left: 4px" @click="destroy(p)"><Trash2 :size="13" /></button>
                            </td>
                        </tr>
                        <tr v-if="!products.data.length"><td colspan="11" class="tbl-empty-cell"><EmptyState :icon="Package" text="No hay productos" sub="Los productos del catálogo aparecerán aquí." /></td></tr>
                    </tbody>
                </table>
            </div>
            <Pager :links="products.links" :total="products.total" :from="products.from" :to="products.to" />
        </div>
    </div>
</template>
