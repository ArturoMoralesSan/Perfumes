<script setup lang="ts">
import { num } from '@/lib/pos';

/** Obsequios (muestras y cortesías) del periodo: no suman a las ventas. */
defineProps<{
    gifts: { product: string; unit: string; aroma: string | null; seller: string; quantity: number; grams: number }[];
}>();
</script>

<template>
    <div v-if="gifts.length" class="panel">
        <div class="panel-header"><h2 class="panel-title">Obsequios (sin cobro)</h2></div>
        <div class="tbl-wrap">
            <table class="tbl">
                <thead>
                    <tr><th>Producto</th><th>Fragancia</th><th>Vendedor</th><th class="center">Cantidad</th><th class="num">Fragancia usada</th></tr>
                </thead>
                <tbody>
                    <tr v-for="(g, i) in gifts" :key="i">
                        <td>{{ g.product }}</td>
                        <td>{{ g.aroma ?? '—' }}</td>
                        <td>{{ g.seller }}</td>
                        <td class="center">{{ num(g.quantity) }}{{ g.unit === 'g' ? ' g' : '' }}</td>
                        <td class="num">{{ g.grams > 0 ? `${g.grams} g` : '—' }}</td>
                    </tr>
                </tbody>
            </table>
        </div>
    </div>
</template>
