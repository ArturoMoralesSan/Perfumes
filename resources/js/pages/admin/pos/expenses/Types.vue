<script setup lang="ts">
import { Head, router, useForm } from '@inertiajs/vue3';
import { Pencil, Plus, Save, Tag, Trash2, X } from 'lucide-vue-next';
import Swal from 'sweetalert2';
import { ref } from 'vue';

import PageHeader from '@/components/admin/PageHeader.vue';
import EmptyState from '@/components/pos/EmptyState.vue';
import admin from '@/routes/admin';

type ExpenseType = { id: number; name: string; expenses_count: number };

defineProps<{ types: ExpenseType[] }>();

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Panel', href: admin.dashboard() },
            { title: 'Gastos', href: admin.expenses.index() },
            { title: 'Tipos de gasto', href: admin.expenseTypes.index() },
        ],
    },
});

const editing = ref<ExpenseType | null>(null);
const form = useForm({ name: '' });

const edit = (t: ExpenseType | null) => {
    editing.value = t;
    form.name = t?.name ?? '';
    form.clearErrors();
};
const submit = () => {
    const options = { preserveScroll: true, onSuccess: () => edit(null) };

    if (editing.value) {
        form.put(admin.expenseTypes.update(editing.value.id).url, options);
    } else {
        form.post(admin.expenseTypes.store().url, options);
    }
};

const remove = async (t: ExpenseType) => {
    const r = await Swal.fire({
        title: `¿Eliminar "${t.name}"?`,
        icon: 'warning',
        showCancelButton: true,
        confirmButtonText: 'Eliminar',
        cancelButtonText: 'Cancelar',
    });

    if (r.isConfirmed) {
        router.delete(admin.expenseTypes.destroy(t.id).url, {
            preserveScroll: true,
            onSuccess: () => edit(null),
            onError: (errors) => void Swal.fire({ title: 'No se pudo eliminar', text: errors.name, icon: 'error' }),
        });
    }
};
</script>

<template>
    <Head title="Tipos de gasto" />

    <div class="admin-page">
        <PageHeader eyebrow="Gastos" title="Tipos de gasto" subtitle="Opciones que se eligen al registrar un gasto." />

        <form class="pos-filters" @submit.prevent="submit">
            <label>
                {{ editing ? `Cambiar nombre de "${editing.name}"` : 'Nuevo tipo de gasto' }}
                <input v-model="form.name" type="text" maxlength="100" class="admin-form-input" :class="{ 'has-error': form.errors.name }" />
            </label>
            <button type="submit" class="admin-btn admin-btn-primary" :disabled="form.processing || !form.name.trim()">
                <component :is="editing ? Save : Plus" :size="14" /> {{ editing ? 'Guardar' : 'Agregar' }}
            </button>
            <button v-if="editing" type="button" class="admin-btn admin-btn-secondary" @click="edit(null)"><X :size="14" /> Cancelar</button>
        </form>
        <p v-if="form.errors.name" class="admin-form-error">{{ form.errors.name }}</p>

        <div class="panel">
            <table class="tbl">
                <thead><tr><th>Nombre</th><th class="center">Gastos registrados</th><th></th></tr></thead>
                <tbody>
                    <tr v-for="t in types" :key="t.id">
                        <td><strong>{{ t.name }}</strong></td>
                        <td class="center">{{ t.expenses_count }}</td>
                        <td>
                            <div style="display: flex; justify-content: flex-end; gap: 6px">
                                <button type="button" class="action-btn action-btn-edit" title="Editar" @click="edit(t)"><Pencil :size="14" /></button>
                                <button v-if="!t.expenses_count" type="button" class="action-btn action-btn-delete" title="Eliminar" @click="remove(t)"><Trash2 :size="14" /></button>
                            </div>
                        </td>
                    </tr>
                    <tr v-if="!types.length"><td colspan="3" class="tbl-empty-cell"><EmptyState :icon="Tag" text="No hay tipos de gasto" sub="Agrega el primero arriba." /></td></tr>
                </tbody>
            </table>
        </div>
    </div>
</template>
