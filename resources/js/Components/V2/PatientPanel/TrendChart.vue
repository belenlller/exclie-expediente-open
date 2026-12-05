<script setup>
/**
 * Gráfica de tendencia del Panel del paciente (ECharts, solo los módulos que usa).
 *
 * - Una sola escala Y por gráfica (nunca doble eje).
 * - Color por entidad, no por orden: `slot` 0/1 de una paleta de dos tonos validada para daltonismo
 *   en claro y en oscuro (teal/naranja; ΔE CVD ≥ 12, contraste ≥ 3:1 contra la superficie).
 * - Lo reportado por el paciente va con línea punteada y marcador hueco (codificación secundaria).
 * - Leyenda solo con 2+ series; etiqueta directa solo en el último punto.
 * - ResizeObserver para el tamaño y re-init al cambiar el tema (modo oscuro).
 */
import { ref, computed, watch, onMounted, onBeforeUnmount, nextTick } from 'vue';
import { useTheme } from 'vuetify';
import * as echarts from 'echarts/core';
import { LineChart } from 'echarts/charts';
import { GridComponent, TooltipComponent, LegendComponent, MarkAreaComponent } from 'echarts/components';
import { CanvasRenderer } from 'echarts/renderers';

echarts.use([LineChart, GridComponent, TooltipComponent, LegendComponent, MarkAreaComponent, CanvasRenderer]);

const props = defineProps({
    /** [{ name, slot: 0|1, dashed?: bool, points: [{ date: 'YYYY-MM-DD', value: number }] }] */
    series: { type: Array, required: true },
    unit: { type: String, default: '' },
    /** Banda de referencia opcional: { from, to, label } */
    band: { type: Object, default: null },
    height: { type: Number, default: 240 },
    decimals: { type: Number, default: 1 },
    ariaLabel: { type: String, default: 'Gráfica de tendencia' },
});

const PALETTE = {
    light: ['#00897B', '#E65100'],
    dark: ['#26A69A', '#E8650A'],
};

const theme = useTheme();
const isDark = computed(() => theme.global.current.value.dark);

const el = ref(null);
let chart = null;
let ro = null;

const parseDate = (iso) => {
    const [y, m, d] = String(iso).split('-').map(Number);
    return new Date(y, (m || 1) - 1, d || 1).getTime();
};
const fmtDate = (ts) => new Intl.DateTimeFormat('es-MX', { day: 'numeric', month: 'short', year: 'numeric' }).format(new Date(ts));
// Con menos de ~3 meses de datos las marcas del eje caen en el mismo mes: se rotulan con el día.
const fmtAxis = (ts, short) => new Intl.DateTimeFormat('es-MX', short ? { day: 'numeric', month: 'short' } : { month: 'short', year: '2-digit' }).format(new Date(ts));
const fmtNum = (v) => Number(v).toLocaleString('es-MX', { maximumFractionDigits: props.decimals });

function cssVar(name, alpha = 1) {
    const root = el.value?.closest('.v-application') || document.documentElement;
    const rgb = getComputedStyle(root).getPropertyValue(`--v-theme-${name}`).trim();
    return rgb ? `rgba(${rgb},${alpha})` : (isDark.value ? `rgba(255,255,255,${alpha})` : `rgba(0,0,0,${alpha})`);
}

function buildOption() {
    const colors = PALETTE[isDark.value ? 'dark' : 'light'];
    const ink = cssVar('on-surface', 0.87);
    const muted = cssVar('on-surface', 0.6);
    const hairline = cssVar('on-surface', 0.08);
    const surface = cssVar('surface', 1);
    const visible = props.series.filter((s) => s.points?.length);
    const multi = visible.length > 1;
    const stamps = visible.flatMap((s) => s.points.map((p) => parseDate(p.date)));
    const shortSpan = stamps.length ? (Math.max(...stamps) - Math.min(...stamps)) < 90 * 86400000 : false;

    return {
        backgroundColor: 'transparent',
        animationDuration: 300,
        grid: { left: 8, right: 56, top: multi ? 36 : 16, bottom: 8, containLabel: true },
        legend: multi ? {
            top: 0, left: 0, icon: 'roundRect', itemWidth: 14, itemHeight: 4,
            textStyle: { color: muted, fontSize: 12 },
        } : undefined,
        tooltip: {
            trigger: 'axis',
            axisPointer: { type: 'line', lineStyle: { color: cssVar('on-surface', 0.3), width: 1 } },
            backgroundColor: surface,
            borderColor: hairline,
            textStyle: { color: ink, fontSize: 12 },
            formatter: (items) => {
                const list = Array.isArray(items) ? items : [items];
                if (!list.length) return '';
                const head = `<div style="margin-bottom:4px;opacity:.7">${fmtDate(list[0].value[0])}</div>`;
                return head + list.map((i) => `${i.marker} ${i.seriesName}: <b>${fmtNum(i.value[1])}</b> ${props.unit}`).join('<br>');
            },
        },
        xAxis: {
            type: 'time',
            axisLine: { lineStyle: { color: hairline } },
            axisTick: { show: false },
            splitLine: { show: false },
            axisLabel: { color: muted, fontSize: 11, hideOverlap: true, formatter: (v) => fmtAxis(v, shortSpan) },
            minInterval: shortSpan ? 86400000 : undefined,
        },
        yAxis: {
            type: 'value',
            scale: true,
            // Con banda de referencia, el eje alcanza su borde más cercano: se ve qué tan lejos está del rango.
            min: props.band ? (v) => Math.floor(Math.min(v.min, props.band.to) - 1) : undefined,
            max: props.band ? (v) => Math.ceil(Math.max(v.max, props.band.from) + 1) : undefined,
            axisLine: { show: false },
            splitLine: { lineStyle: { color: hairline, type: 'solid' } },
            axisLabel: { color: muted, fontSize: 11, formatter: (v) => fmtNum(v) },
        },
        series: visible.map((s, idx) => {
            const color = colors[s.slot ?? 0] ?? colors[0];
            const data = s.points.map((p) => [parseDate(p.date), p.value]);
            return {
                name: s.name,
                type: 'line',
                data,
                showSymbol: true,
                symbol: 'circle',
                symbolSize: 8,
                lineStyle: { width: 2, color, type: s.dashed ? 'dashed' : 'solid' },
                itemStyle: s.dashed
                    ? { color: surface, borderColor: color, borderWidth: 2 }
                    : { color, borderColor: surface, borderWidth: 2 },
                emphasis: { focus: 'series' },
                endLabel: {
                    show: !s.dashed,
                    color: ink,
                    fontSize: 12,
                    fontWeight: 600,
                    formatter: (p) => fmtNum(p.value[1]),
                },
                markArea: idx === 0 && props.band ? {
                    silent: true,
                    itemStyle: { color: cssVar('on-surface', 0.05) },
                    label: { show: true, position: 'insideTopLeft', color: muted, fontSize: 11, formatter: props.band.label || '' },
                    data: [[{ yAxis: props.band.from }, { yAxis: props.band.to }]],
                } : undefined,
            };
        }),
    };
}

function render() {
    if (!el.value) return;
    chart?.dispose();
    chart = echarts.init(el.value, null, { renderer: 'canvas' });
    chart.setOption(buildOption());
}

onMounted(async () => {
    await nextTick();
    render();
    ro = new ResizeObserver(() => chart?.resize());
    ro.observe(el.value);
});

onBeforeUnmount(() => {
    ro?.disconnect();
    chart?.dispose();
    chart = null;
});

// Modo oscuro: dispose + re-init (las variables de color cambian de valor).
watch(isDark, async () => {
    await nextTick();
    render();
});
watch(() => [props.series, props.band], () => chart?.setOption(buildOption(), true), { deep: true });
</script>

<template>
    <div ref="el" role="img" :aria-label="ariaLabel" :style="{ height: `${height}px`, width: '100%' }" />
</template>
