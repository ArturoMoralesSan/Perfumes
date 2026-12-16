<script setup lang="ts">
import type { ApexOptions } from 'apexcharts';
import { ChartSpline } from 'lucide-vue-next';
import { computed, ref } from 'vue';
import VueApexCharts from 'vue3-apexcharts';


import EmptyState from '@/components/pos/EmptyState.vue';
import { money } from '@/lib/pos';

const props = defineProps<{
    by: 'hour' | 'day';
    points: { label: string; sales: number; total: number }[];
}>();

const view = ref<'total' | 'sales' | 'table'>('total');

const series = computed(() => [
    view.value === 'sales'
        ? { name: 'Ventas', data: props.points.map((p) => p.sales) }
        : { name: 'Vendido', data: props.points.map((p) => p.total) },
]);
const totals = computed(() => props.points.reduce((t, p) => ({ sales: t.sales + p.sales, total: t.total + p.total }), { sales: 0, total: 0 }));
const hasData = computed(() => props.points.some((p) => p.total > 0));
const best = computed(() => props.points.reduce((a, p) => (p.total > a.total ? p : a), props.points[0] ?? { label: '', sales: 0, total: 0 }));
const unit = computed(() => (props.by === 'hour' ? 'hora' : 'día'));

const navy = '#182962';
const blue = '#006cff';
const muted = '#98a2b3';

const options = computed<ApexOptions>(() => ({
    chart: {
        type: 'area',
        toolbar: { show: false },
        zoom: { enabled: false },
        fontFamily: 'inherit',
        animations: { enabled: true, speed: 500, animateGradually: { enabled: false } },
        parentHeightOffset: 0,
    },
    colors: [blue],
    stroke: { curve: 'smooth', width: 2.2 },
    fill: { type: 'gradient', gradient: { shadeIntensity: 1, opacityFrom: 0.22, opacityTo: 0, stops: [0, 95] } },
    dataLabels: { enabled: false },
    markers: { size: 0, strokeWidth: 2, strokeColors: '#fff', hover: { size: 5 } },
    legend: { show: false },
    grid: { borderColor: '#f0f2f5', strokeDashArray: 4, xaxis: { lines: { show: false } }, padding: { left: 8, right: 8 } },
    xaxis: {
        categories: props.points.map((p) => p.label),
        axisBorder: { show: false },
        axisTicks: { show: false },
        crosshairs: { stroke: { color: '#d0d5dd', width: 1, dashArray: 3 } },
        labels: { style: { colors: muted, fontSize: '11px' }, rotate: 0, hideOverlappingLabels: true },
        tooltip: { enabled: false },
    },
    yaxis: {
        labels: {
            style: { colors: muted, fontSize: '11px' },
            formatter: (v: number) => (view.value === 'sales' ? String(Math.round(v)) : '$' + Math.round(v).toLocaleString('es-MX')),
        },
        min: 0,
        forceNiceScale: true,
    },
    tooltip: {
        custom: ({ dataPointIndex }: { dataPointIndex: number }) => {
            const p = props.points[dataPointIndex];

            return `<div class="chart-tip">
                <div class="chart-tip-label">${props.by === 'hour' ? 'Hora ' : ''}${p.label}</div>
                <div class="chart-tip-value" style="color:${navy}">${money(p.total)}</div>
                <div class="chart-tip-sub">${p.sales} ${p.sales === 1 ? 'venta' : 'ventas'}</div>
            </div>`;
        },
    },
}));
</script>

<template>
    <div class="panel dash-card">
        <div class="panel-header">
            <div class="dash-heading">
                <span class="stat-icon"><ChartSpline :size="18" /></span>
                <div>
                    <h2 class="panel-title">{{ by === 'hour' ? 'Ventas por hora' : 'Ventas por día' }}</h2>
                    <p v-if="hasData" class="dash-card-sub">Mejor {{ unit }}: <strong>{{ best.label }}</strong> · {{ money(best.total) }}</p>
                </div>
            </div>
            <div class="seg" role="tablist">
                <button type="button" :class="{ on: view === 'total' }" @click="view = 'total'">Importe</button>
                <button type="button" :class="{ on: view === 'sales' }" @click="view = 'sales'">Ventas</button>
                <button type="button" :class="{ on: view === 'table' }" @click="view = 'table'">Tabla</button>
            </div>
        </div>
        <EmptyState v-if="!hasData" :icon="ChartSpline" text="Aún no hay ventas en el periodo" :sub="`La gráfica se llenará ${by === 'hour' ? 'hora por hora' : 'día por día'} con cada venta.`" />
        <div v-else-if="view === 'table'" class="tbl-wrap" style="max-height: 300px; overflow-y: auto">
            <table class="tbl">
                <thead>
                    <tr><th>{{ by === 'hour' ? 'Hora' : 'Día' }}</th><th class="num">Ventas</th><th class="num">Ticket promedio</th><th class="num">Total</th></tr>
                </thead>
                <tbody>
                    <tr v-for="p in points.filter((x) => x.sales > 0)" :key="p.label">
                        <td><strong>{{ p.label }}</strong></td>
                        <td class="num">{{ p.sales }}</td>
                        <td class="num">{{ money(p.total / p.sales) }}</td>
                        <td class="num"><strong>{{ money(p.total) }}</strong></td>
                    </tr>
                </tbody>
                <tfoot>
                    <tr><td>Total</td><td class="num">{{ totals.sales }}</td><td class="num">{{ money(totals.sales ? totals.total / totals.sales : 0) }}</td><td class="num">{{ money(totals.total) }}</td></tr>
                </tfoot>
            </table>
        </div>
        <div v-else class="dash-chart">
            <VueApexCharts type="area" height="270" :options="options" :series="series" />
        </div>
    </div>
</template>
