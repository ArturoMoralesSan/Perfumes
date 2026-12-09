<script setup lang="ts">
import type { ApexOptions } from 'apexcharts';
import { computed, ref } from 'vue';
import VueApexCharts from 'vue3-apexcharts';

import { money } from '@/lib/pos';

const props = defineProps<{
    by: 'hour' | 'day';
    points: { label: string; sales: number; total: number }[];
}>();

const asTable = ref(false);

const series = computed(() => [{ name: 'Vendido', data: props.points.map((p) => p.total) }]);
const hasData = computed(() => props.points.some((p) => p.total > 0));
const best = computed(() => props.points.reduce((a, p) => (p.total > a.total ? p : a), props.points[0] ?? { label: '', sales: 0, total: 0 }));

const ink = '#182962';
const muted = '#94a3b8';

const options = computed<ApexOptions>(() => ({
    chart: { type: 'bar', toolbar: { show: false }, zoom: { enabled: false }, fontFamily: 'inherit', animations: { enabled: false } },
    colors: ['#006cff'],
    plotOptions: { bar: { columnWidth: props.points.length > 20 ? '70%' : '55%', borderRadius: 4, borderRadiusApplication: 'end' } },
    dataLabels: { enabled: false },
    stroke: { show: true, width: 2, colors: ['transparent'] },
    legend: { show: false },
    grid: { borderColor: '#f0f3f6', strokeDashArray: 0, xaxis: { lines: { show: false } } },
    states: { hover: { filter: { type: 'darken', value: 0.85 } } },
    xaxis: {
        categories: props.points.map((p) => p.label),
        axisBorder: { color: '#e2e8f0' },
        axisTicks: { show: false },
        labels: { style: { colors: muted, fontSize: '11px' }, rotate: -45, hideOverlappingLabels: true },
        tooltip: { enabled: false },
    },
    yaxis: {
        labels: { style: { colors: muted, fontSize: '11px' }, formatter: (v: number) => '$' + Math.round(v).toLocaleString('es-MX') },
        min: 0,
        forceNiceScale: true,
    },
    tooltip: {
        custom: ({ dataPointIndex }: { dataPointIndex: number }) => {
            const p = props.points[dataPointIndex];

            return `<div style="padding:8px 10px;font-size:12px;color:${ink}">
                <div style="font-weight:700;margin-bottom:2px">${props.by === 'hour' ? 'Hora ' : ''}${p.label}</div>
                <div>${money(p.total)}</div>
                <div style="color:#64748b">${p.sales} ${p.sales === 1 ? 'venta' : 'ventas'}</div>
            </div>`;
        },
    },
}));
</script>

<template>
    <div class="panel">
        <div class="panel-header">
            <h2 class="panel-title">{{ by === 'hour' ? 'Ventas por hora' : 'Ventas por día' }}</h2>
            <span v-if="hasData" class="muted">Mejor {{ by === 'hour' ? 'hora' : 'día' }}: <strong>{{ best.label }}</strong> · {{ money(best.total) }}</span>
            <button type="button" class="link" style="font-size: 11px; margin-left: auto; background: none; border: 0; cursor: pointer" @click="asTable = !asTable">
                {{ asTable ? 'Ver gráfica' : 'Ver tabla' }}
            </button>
        </div>
        <div v-if="!hasData" class="tbl-empty" style="padding: 40px 0">Sin ventas en el periodo.</div>
        <div v-else-if="asTable" class="tbl-wrap" style="max-height: 300px; overflow-y: auto">
            <table class="tbl">
                <thead><tr><th>{{ by === 'hour' ? 'Hora' : 'Día' }}</th><th class="center">Ventas</th><th class="num">Total</th></tr></thead>
                <tbody>
                    <tr v-for="p in points.filter((x) => x.sales > 0)" :key="p.label">
                        <td>{{ p.label }}</td><td class="center">{{ p.sales }}</td><td class="num">{{ money(p.total) }}</td>
                    </tr>
                </tbody>
            </table>
        </div>
        <div v-else style="padding: 0 8px 4px">
            <VueApexCharts type="bar" height="280" :options="options" :series="series" />
        </div>
    </div>
</template>
