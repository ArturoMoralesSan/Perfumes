<script setup lang="ts">
defineProps<{
    branches: { id: number; name: string }[];
    allLabel?: string | null;
}>();

const model = defineModel<number | null>();
</script>

<template>
    <label>
        Sucursal
        <select v-model="model" class="admin-form-input">
            <option v-if="allLabel !== null" :value="null">{{ allLabel ?? 'Todas las sucursales' }}</option>
            <option v-for="b in branches" :key="b.id" :value="b.id">{{ b.name }}</option>
        </select>
    </label>
</template>
