<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import { Edit, Plus, SprayCan, Trash2 } from 'lucide-vue-next';
import Swal from 'sweetalert2';
import { reactive } from 'vue';

import PageHeader from '@/components/admin/PageHeader.vue';
import EmptyState from '@/components/pos/EmptyState.vue';
import Pager from '@/components/pos/Pager.vue';
import { applyFilters, num  } from '@/lib/pos';
import type {Paginated} from '@/lib/pos';
import admin from '@/routes/admin';

const props = defineProps<{
    aromas: Paginated<any>;
    filters: { search: string; gender: string };
    genders: Record<string, string>;
}>();

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Panel', href: admin.dashboard() },
            { title: 'Fragancias', href: admin.aromas.index() },
        ],
    },
});

const f = reactive({ ...props.filters });
const search = () => applyFilters(admin.aromas.index().url, f);

const destroy = async (a: any) => {
    const r = await Swal.fire({
        title: `¿Eliminar ${a.code} ${a.name}?`,
        text: 'Si ya tiene ventas solo se desactivará.',
        icon: 'warning',
        showCancelButton: true,
        confirmButtonText: 'Sí, continuar',
        cancelButtonText: 'Cancelar',
        reverseButtons: true,
    });

    if (r.isConfirmed) {
        router.delete(admin.aromas.destroy(a.id).url, { preserveScroll: true });
    }
};

const genderBadge: Record<string, string> = { M: 'badge-blue', F: 'badge-purple', MF: 'badge-green' };
</script>

<template>
    <Head title="Fragancias" />

    <div class="admin-page">
        <PageHeader
            eyebrow="Inventario"
            title="Fragancias"
            subtitle="Clave y nombre de cada fragancia. M = caballero, F = dama, MF = unisex."
            :actions="[{ label: 'Nueva fragancia', href: admin.aromas.create().url, icon: Plus }]"
        />

        <form class="pos-filters" @submit.prevent="search">
            <label style="flex: 1">Buscar<input v-model="f.search" type="search" class="admin-form-input" placeholder="Clave o nombre" style="width: 100%" /></label>
            <label>
                Tipo
                <select v-model="f.gender" class="admin-form-input">
                    <option value="">Todos</option>
                    <option v-for="(label, key) in genders" :key="key" :value="key">{{ label }}</option>
                </select>
            </label>
            <button type="submit" class="admin-btn admin-btn-primary">Buscar</button>
        </form>

        <div class="panel">
            <div class="tbl-wrap">
                <table class="tbl">
                    <thead>
                        <tr><th>Clave</th><th>Fragancia</th><th>Tipo</th><th class="num">Piezas vendidas</th><th>Estado</th><th class="num">Acciones</th></tr>
                    </thead>
                    <tbody>
                        <tr v-for="a in aromas.data" :key="a.id">
                            <td><strong>{{ a.code }}</strong></td>
                            <td>{{ a.name }}</td>
                            <td><span class="badge" :class="genderBadge[a.gender]">{{ genders[a.gender] }}</span></td>
                            <td class="num">{{ num(a.units_sold ?? 0) }}</td>
                            <td><span class="badge" :class="a.is_active ? 'badge-green' : 'badge-red'">{{ a.is_active ? 'Activa' : 'Inactiva' }}</span></td>
                            <td class="num" style="white-space: nowrap">
                                <Link :href="admin.aromas.edit(a.id).url" class="admin-btn admin-btn-secondary btn-sm"><Edit :size="13" /></Link>
                                <button type="button" class="admin-btn admin-btn-secondary btn-sm" style="margin-left: 4px" @click="destroy(a)"><Trash2 :size="13" /></button>
                            </td>
                        </tr>
                        <tr v-if="!aromas.data.length"><td colspan="6" class="tbl-empty-cell"><EmptyState :icon="SprayCan" text="No hay fragancias" sub="Las fragancias del catálogo aparecerán aquí." /></td></tr>
                    </tbody>
                </table>
            </div>
            <Pager :links="aromas.links" :total="aromas.total" :from="aromas.from" :to="aromas.to" />
        </div>
    </div>
</template>
