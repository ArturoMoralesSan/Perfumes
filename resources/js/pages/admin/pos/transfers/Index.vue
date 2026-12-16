<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { ArrowLeftRight, Plus } from 'lucide-vue-next';
import { reactive } from 'vue';

import PageHeader from '@/components/admin/PageHeader.vue';
import EmptyState from '@/components/pos/EmptyState.vue';
import Pager from '@/components/pos/Pager.vue';
import { applyFilters, dateTime, requestStatus  } from '@/lib/pos';
import type {Paginated} from '@/lib/pos';
import admin from '@/routes/admin';

const props = defineProps<{
    transfers: Paginated<any>;
    filters: { status: string; branch_id: number | null };
    statuses: Record<string, string>;
    branches: { id: number; name: string }[];
    canAllBranches: boolean;
    canCreate: boolean;
}>();

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Panel', href: admin.dashboard() },
            { title: 'Traspasos', href: admin.transfers.index() },
        ],
    },
});

const f = reactive({ ...props.filters });
const search = () => applyFilters(admin.transfers.index().url, f);
</script>

<template>
    <Head title="Traspasos" />

    <div class="admin-page">
        <PageHeader
            eyebrow="Inventario"
            title="Traspasos entre sucursales"
            subtitle="Las solicitudes quedan pendientes hasta que el SuperAdmin las aprueba; al aprobar se mueve el inventario."
            :actions="canCreate ? [{ label: 'Solicitar traspaso', href: admin.transfers.create().url, icon: Plus }] : []"
        />

        <form class="pos-filters" @submit.prevent="search">
            <label>
                Estado
                <select v-model="f.status" class="admin-form-input">
                    <option value="all">Todos</option>
                    <option v-for="(label, key) in statuses" :key="key" :value="key">{{ label }}</option>
                </select>
            </label>
            <label v-if="canAllBranches">
                Sucursal (origen o destino)
                <select v-model="f.branch_id" class="admin-form-input">
                    <option :value="null">Todas</option>
                    <option v-for="b in branches" :key="b.id" :value="b.id">{{ b.name }}</option>
                </select>
            </label>
            <button type="submit" class="admin-btn admin-btn-primary">Filtrar</button>
        </form>

        <div class="panel">
            <div class="tbl-wrap">
                <table class="tbl">
                    <thead>
                        <tr>
                            <th>Folio</th>
                            <th>Fecha</th>
                            <th>Origen</th>
                            <th>Destino</th>
                            <th class="center">Productos</th>
                            <th class="center">Piezas</th>
                            <th>Solicitó</th>
                            <th>Estado</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="t in transfers.data" :key="t.id">
                            <td><Link :href="admin.transfers.show(t.id).url" class="link">{{ t.folio }}</Link></td>
                            <td>{{ dateTime(t.created_at) }}</td>
                            <td>{{ t.from_branch?.name }}</td>
                            <td>{{ t.to_branch?.name }}</td>
                            <td class="center">{{ t.items_count }}</td>
                            <td class="center">{{ t.units }}</td>
                            <td>{{ t.requester?.name }}</td>
                            <td>
                                <span class="badge" :class="requestStatus[t.status]?.badge">{{ statuses[t.status] }}</span>
                                <div v-if="t.reviewer" class="muted">{{ t.reviewer.name }}</div>
                            </td>
                        </tr>
                        <tr v-if="!transfers.data.length"><td colspan="8" class="tbl-empty-cell"><EmptyState :icon="ArrowLeftRight" text="No hay traspasos" sub="Los traspasos entre sucursales aparecerán aquí." /></td></tr>
                    </tbody>
                </table>
            </div>
            <Pager :links="transfers.links" :total="transfers.total" :from="transfers.from" :to="transfers.to" />
        </div>
    </div>
</template>
