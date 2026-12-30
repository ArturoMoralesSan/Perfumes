<script setup lang="ts">
import { Head, Link, useForm } from '@inertiajs/vue3';
import { ArrowLeft, Save } from 'lucide-vue-next';

import admin from '@/routes/admin';

const props = defineProps<{
    product: any | null;
    categories: string[];
    units: Record<string, string>;
}>();

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Panel', href: admin.dashboard() },
            { title: 'Productos', href: admin.products.index() },
            { title: 'Producto', href: '#' },
        ],
    },
});

const editing = !!props.product;

const form = useForm({
    code: props.product?.code ?? '',
    name: props.product?.name ?? '',
    category: props.product?.category ?? '',
    unit: props.product?.unit ?? 'pza',
    price: props.product ? Number(props.product.price) : 0,
    min_stock: props.product?.min_stock ?? 0,
    description: props.product?.description ?? '',
    is_active: props.product?.is_active ?? true,
    is_refillable: props.product?.is_refillable ?? false,
    fragrance_grams: props.product ? Number(props.product.fragrance_grams ?? 0) : 0,
    perfumol_grams: props.product ? Number(props.product.perfumol_grams ?? 0) : 0,
    track_stock: props.product?.track_stock ?? true,
});

const submit = () => {
    if (editing) {
        form.put(admin.products.update(props.product.id).url);
    } else {
        form.post(admin.products.store().url);
    }
};
</script>

<template>
    <Head :title="editing ? 'Editar producto' : 'Nuevo producto'" />

    <div class="admin-page">
        <div class="admin-page-header">
            <div>
                <p class="admin-page-eyebrow">Productos</p>
                <h1 class="admin-page-title">{{ editing ? product.name : 'Nuevo producto' }}</h1>
                <p class="admin-page-subtitle">La existencia se maneja por sucursal desde Inventario › Entradas y ajustes.</p>
            </div>
            <div class="admin-page-header-actions">
                <Link :href="admin.products.index().url" class="admin-btn admin-btn-secondary"><ArrowLeft :size="14" /> Regresar</Link>
            </div>
        </div>

        <div class="admin-form-card">
            <form class="admin-form" @submit.prevent="submit">
                <div class="admin-form-grid">
                    <div class="admin-form-group">
                        <label class="admin-form-label" for="code">Código</label>
                        <input id="code" v-model="form.code" type="text" class="admin-form-input" :class="{ 'has-error': form.errors.code }" placeholder="Ej. P001 o código de barras" />
                        <p v-if="form.errors.code" class="admin-form-error">{{ form.errors.code }}</p>
                    </div>
                    <div class="admin-form-group">
                        <label class="admin-form-label" for="name">Nombre *</label>
                        <input id="name" v-model="form.name" type="text" class="admin-form-input" :class="{ 'has-error': form.errors.name }" placeholder="Ej. C. 70ML" />
                        <p v-if="form.errors.name" class="admin-form-error">{{ form.errors.name }}</p>
                    </div>
                    <div class="admin-form-group">
                        <label class="admin-form-label" for="category">Categoría</label>
                        <input id="category" v-model="form.category" type="text" list="categories" class="admin-form-input" placeholder="Ej. Rellenos" />
                        <datalist id="categories"><option v-for="c in categories" :key="c" :value="c" /></datalist>
                    </div>
                    <div class="admin-form-group">
                        <label class="admin-form-label" for="unit">Unidad</label>
                        <select id="unit" v-model="form.unit" class="admin-form-input">
                            <option v-for="(label, key) in units" :key="key" :value="key">{{ label }}</option>
                        </select>
                    </div>
                    <div class="admin-form-group">
                        <label class="admin-form-label" for="price">Precio de venta *</label>
                        <input id="price" v-model.number="form.price" type="number" min="0" step="0.01" class="admin-form-input" :class="{ 'has-error': form.errors.price }" />
                        <p v-if="form.errors.price" class="admin-form-error">{{ form.errors.price }}</p>
                    </div>
                    <div v-if="form.track_stock" class="admin-form-group">
                        <label class="admin-form-label" for="min_stock">Stock mínimo (alerta)</label>
                        <input id="min_stock" v-model.number="form.min_stock" type="number" min="0" class="admin-form-input" />
                        <p class="admin-form-help">Se marcará en rojo cuando la existencia de una sucursal llegue a este número.</p>
                    </div>
                </div>

                <div class="admin-form-group">
                    <label class="admin-form-label" for="description">Descripción</label>
                    <textarea id="description" v-model="form.description" rows="3" class="admin-form-input admin-form-textarea" />
                </div>

                <div class="admin-form-status">
                    <div class="admin-form-status-content">
                        <div class="admin-form-status-icon"><span></span></div>
                        <div>
                            <p class="admin-form-status-title">Rellenable</p>
                            <p class="admin-form-status-description">Se llena con la fragancia que elija el cliente (envases, rellenos, esencieros, gramos); el punto de venta pedirá la fragancia. Desactívalo para productos cerrados como cremas o atomizadores.</p>
                        </div>
                    </div>
                    <label class="admin-switch">
                        <input v-model="form.is_refillable" type="checkbox" />
                        <span class="admin-switch-slider"></span>
                    </label>
                </div>

                <div v-if="form.is_refillable && form.unit !== 'g'" class="admin-form-group">
                    <label class="admin-form-label" for="fragrance_grams">Gramos de esencia (fragancia) por pieza *</label>
                    <input id="fragrance_grams" v-model.number="form.fragrance_grams" type="number" min="0.01" step="0.01" class="admin-form-input" :class="{ 'has-error': form.errors.fragrance_grams }" style="max-width: 220px" />
                    <p v-if="form.errors.fragrance_grams" class="admin-form-error">{{ form.errors.fragrance_grams }}</p>
                    <p class="admin-form-help">Gramos que se descuentan de los frascos de la fragancia por cada pieza vendida (ej. un relleno de 30 ml lleva 20 g). Sin este dato el producto no se puede vender.</p>
                </div>
                <div v-if="form.is_refillable && form.unit !== 'g'" class="admin-form-group">
                    <label class="admin-form-label" for="perfumol_grams">Gramos de perfumol (fijador) por pieza</label>
                    <input id="perfumol_grams" v-model.number="form.perfumol_grams" type="number" min="0" step="0.01" class="admin-form-input" :class="{ 'has-error': form.errors.perfumol_grams }" style="max-width: 220px" />
                    <p v-if="form.errors.perfumol_grams" class="admin-form-error">{{ form.errors.perfumol_grams }}</p>
                    <p class="admin-form-help">Gramos que se descuentan de los frascos de tipo Fijador (en Fragancias) por cada pieza vendida. Déjalo en 0 si no lleva.</p>
                </div>
                <p v-if="form.is_refillable && form.unit === 'g'" class="admin-form-help">Producto en gramos: se descuenta del frasco la misma cantidad de gramos que se vende.</p>

                <div class="admin-form-status">
                    <div class="admin-form-status-content">
                        <div class="admin-form-status-icon"><span></span></div>
                        <div>
                            <p class="admin-form-status-title">Lleva inventario</p>
                            <p class="admin-form-status-description">Envases y productos físicos que se cuentan por pieza. Desactívalo para lo que no se almacena por pieza, como los rellenos (líquido en la botella del cliente) y los gramos.</p>
                        </div>
                    </div>
                    <label class="admin-switch">
                        <input v-model="form.track_stock" type="checkbox" />
                        <span class="admin-switch-slider"></span>
                    </label>
                </div>

                <div class="admin-form-status">
                    <div class="admin-form-status-content">
                        <div class="admin-form-status-icon"><span></span></div>
                        <div>
                            <p class="admin-form-status-title">Producto activo</p>
                            <p class="admin-form-status-description">Los productos inactivos no aparecen en el punto de venta.</p>
                        </div>
                    </div>
                    <label class="admin-switch">
                        <input v-model="form.is_active" type="checkbox" />
                        <span class="admin-switch-slider"></span>
                    </label>
                </div>

                <div class="admin-form-actions">
                    <Link :href="admin.products.index().url" class="admin-btn admin-btn-secondary">Cancelar</Link>
                    <button type="submit" class="admin-btn admin-btn-primary" :disabled="form.processing"><Save :size="14" /> Guardar</button>
                </div>
            </form>
        </div>
    </div>
</template>
