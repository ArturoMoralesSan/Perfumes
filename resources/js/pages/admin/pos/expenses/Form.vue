<script setup lang="ts">
import { Head, Link, useForm } from '@inertiajs/vue3';
import { ArrowLeft, Save } from 'lucide-vue-next';

import PageHeader from '@/components/admin/PageHeader.vue';
import { dateOnly } from '@/lib/pos';
import admin from '@/routes/admin';

type Option = { id: number; name: string };

const props = defineProps<{
    expense: null | { id: number; branch_id: number; expense_type_id: number; person_name: string; amount: string };
    date: string;
    defaultBranchId: number | null;
    branches: Option[];
    types: Option[];
}>();

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Panel', href: admin.dashboard() },
            { title: 'Gastos', href: admin.expenses.index() },
            { title: 'Registro', href: '#' },
        ],
    },
});

const e = props.expense;
const form = useForm({
    branch_id: e?.branch_id ?? props.defaultBranchId,
    expense_type_id: e?.expense_type_id ?? null,
    amount: e?.amount ?? '',
    person_name: e?.person_name ?? '',
});
const submit = () => (e ? form.put(admin.expenses.update(e.id).url) : form.post(admin.expenses.store().url));
</script>

<template>
    <Head :title="expense ? 'Editar gasto' : 'Registrar gasto'" />

    <div class="admin-page">
        <PageHeader
            eyebrow="Gastos"
            :title="expense ? 'Editar gasto' : 'Registrar gasto'"
            :subtitle="`${dateOnly(date)} · El gasto se resta del efectivo de la caja.`"
            :actions="[{ label: 'Regresar', href: admin.expenses.index().url, icon: ArrowLeft, variant: 'secondary' }]"
        />

        <div v-if="!branches.length" class="alert alert-warn">Tu usuario no tiene sucursal asignada.</div>
        <div v-if="(form.errors as Record<string, string>).expense" class="alert alert-error">{{ (form.errors as Record<string, string>).expense }}</div>

        <div class="admin-form-card">
            <form class="admin-form" @submit.prevent="submit">
                <div v-if="branches.length > 1" class="admin-form-group">
                    <label for="branch_id" class="admin-form-label">Sucursal</label>
                    <select id="branch_id" v-model="form.branch_id" class="admin-form-input">
                        <option v-for="b in branches" :key="b.id" :value="b.id">{{ b.name }}</option>
                    </select>
                </div>
                <p v-if="form.errors.branch_id" class="admin-form-error">{{ form.errors.branch_id }}</p>

                <div class="admin-form-group">
                    <label for="expense_type_id" class="admin-form-label">Tipo de gasto</label>
                    <select id="expense_type_id" v-model="form.expense_type_id" class="admin-form-input" :class="{ 'has-error': form.errors.expense_type_id }">
                        <option :value="null" disabled>Elige un tipo</option>
                        <option v-for="t in types" :key="t.id" :value="t.id">{{ t.name }}</option>
                    </select>
                    <p v-if="form.errors.expense_type_id" class="admin-form-error">{{ form.errors.expense_type_id }}</p>
                </div>

                <div class="admin-form-group">
                    <label for="amount" class="admin-form-label">Monto</label>
                    <input id="amount" v-model="form.amount" type="number" min="0.01" step="0.01" class="admin-form-input" :class="{ 'has-error': form.errors.amount }" />
                    <p v-if="form.errors.amount" class="admin-form-error">{{ form.errors.amount }}</p>
                </div>

                <div class="admin-form-group">
                    <label for="person_name" class="admin-form-label">Nombre</label>
                    <input id="person_name" v-model="form.person_name" type="text" maxlength="255" class="admin-form-input" :class="{ 'has-error': form.errors.person_name }" />
                    <p class="admin-form-help">Persona o comercio a quien se le pagó.</p>
                    <p v-if="form.errors.person_name" class="admin-form-error">{{ form.errors.person_name }}</p>
                </div>

                <div class="admin-form-actions">
                    <Link :href="admin.expenses.index().url" class="admin-btn admin-btn-secondary">Cancelar</Link>
                    <button type="submit" class="admin-btn admin-btn-primary" :disabled="form.processing || !branches.length"><Save :size="14" /> Guardar gasto</button>
                </div>
            </form>
        </div>
    </div>
</template>
