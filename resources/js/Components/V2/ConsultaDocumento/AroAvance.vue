<script setup>
import { computed } from 'vue';

// Aro con el avance de los cuatro esenciales (motivo, exploración, diagnóstico, plan).
const props = defineProps({
    hechos: { type: Number, default: 0 },
    total: { type: Number, default: 4 },
    tamano: { type: Number, default: 40 },
});

const CIRC = 2 * Math.PI * 16;
const desfase = computed(() => (props.total ? CIRC * (1 - props.hechos / props.total) : CIRC));
</script>

<template>
    <span
        class="cd-aro"
        :style="{ width: `${tamano}px`, height: `${tamano}px` }"
        role="img"
        :aria-label="`${hechos} de ${total} apartados esenciales`"
    >
        <svg viewBox="0 0 40 40" aria-hidden="true">
            <circle class="cd-aro__f" cx="20" cy="20" r="16" />
            <circle class="cd-aro__v" cx="20" cy="20" r="16" :stroke-dasharray="CIRC" :stroke-dashoffset="desfase" />
        </svg>
        <span class="cd-aro__n" aria-hidden="true">{{ hechos }}/{{ total }}</span>
    </span>
</template>

<style scoped>
.cd-aro { position: relative; display: inline-grid; place-items: center; flex: none; font-weight: 650; color: var(--cd-tinta); font-size: 13px; font-variant-numeric: tabular-nums; }
.cd-aro svg { position: absolute; inset: 0; width: 100%; height: 100%; transform: rotate(-90deg); }
.cd-aro circle { fill: none; stroke-width: 3; }
.cd-aro__f { stroke: var(--cd-linea); }
.cd-aro__v { stroke: var(--cd-acento); stroke-linecap: round; transition: stroke-dashoffset 500ms cubic-bezier(.2, .7, .2, 1); }
@media (prefers-reduced-motion: reduce) { .cd-aro__v { transition: none; } }
</style>
