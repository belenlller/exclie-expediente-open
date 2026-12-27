<script setup lang="ts">
// Barras apiladas por periodo: pacientes nuevos (abajo, color principal) y subsecuentes (arriba, tono suave), con el
// total escrito encima. HTML y CSS, sin biblioteca de gráficas, como en la muestra aprobada.
import { computed, onMounted, ref } from 'vue';
import { useLocale } from '@/composables/useLocale';

const { tr } = useLocale();

interface Barra {
    label: string;
    title: string;
    partial: boolean;
    total: number;
    first_time: number;
    follow_up: number;
}

const props = defineProps<{
    buckets: Barra[];
}>();

const maximo = computed(() => Math.max(1, ...props.buckets.map((b) => b.total)));

// Las barras crecen desde cero al montar; después, la transición de CSS las lleva de un periodo al siguiente.
const montada = ref(false);
onMounted(() => requestAnimationFrame(() => (montada.value = true)));

function altura(b: Barra): string {
    return `${montada.value ? (b.total / maximo.value) * 100 : 0}%`;
}

function cifra(n: number): string {
    if (n >= 10000) {
        return `${Math.round(n / 1000).toLocaleString('es-MX')} mil`;
    }

    return n.toLocaleString('es-MX');
}

function detalle(b: Barra): string {
    const nuevos = b.first_time === 1 ? tr('1 nuevo') : tr`${b.first_time} nuevos`;
    const subs = b.follow_up === 1 ? tr('1 subsecuente') : tr`${b.follow_up} subsecuentes`;
    const enCurso = b.partial ? tr(' (en curso)') : '';

    return `${b.title}${enCurso}: ${b.total.toLocaleString('es-MX')} consultas, ${nuevos} y ${subs}`;
}

const descripcion = computed(() => tr`Consultas por periodo. ${props.buckets.map(detalle).join('. ')}.`);
</script>

<template>
    <div class="grafica" role="img" :aria-label="descripcion" :style="{ '--barras': buckets.length }">
        <div
            v-for="(b, i) in buckets"
            :key="`${i}-${b.label}`"
            class="col"
            :class="{ parcial: b.partial }"
            :title="detalle(b)"
        >
            <span class="tot num">{{ b.total ? cifra(b.total) : '' }}</span>
            <div class="pila" :style="{ height: altura(b) }">
                <div class="s" :style="{ flexGrow: b.follow_up }" />
                <div class="n" :style="{ flexGrow: b.first_time }" />
            </div>
        </div>
    </div>
    <div class="ejes" aria-hidden="true">
        <span v-for="(b, i) in buckets" :key="`${i}-${b.label}`">{{ b.label }}</span>
    </div>
</template>

<style scoped>
.grafica {
    display: flex;
    align-items: flex-end;
    gap: 10px;
    height: 230px;
    padding: 24px 4px 0;
    border-bottom: 1px solid rgba(var(--v-theme-on-surface), 0.12);
}

.col {
    flex: 1;
    min-width: 0;
    height: 100%;
    display: flex;
    flex-direction: column;
    align-items: center;
    justify-content: flex-end;
}

.tot {
    margin-bottom: 6px;
    font-size: 13px;
    font-weight: 600;
    color: rgb(var(--v-theme-on-surface));
    white-space: nowrap;
}

.pila {
    width: min(100%, 46px);
    display: flex;
    flex-direction: column;
    border-radius: 8px 8px 0 0;
    overflow: hidden;
    transition: height 320ms cubic-bezier(0.2, 0.7, 0.2, 1);
}

/* Subsecuentes: gris pizarra del tema, otro tono que «nuevos» y que la barra tenue del periodo en curso, con 3:1 o más
   contra el fondo (claro 3.2:1, oscuro 3.5:1; tests/js/tableroColores.test.mjs). La muestra de la leyenda
   (Dashboard.vue, .muestra-s) usa los mismos valores. */
.s {
    background: rgba(var(--v-theme-on-surface-variant), 0.75);
    transition: flex-grow 320ms;
}

.v-theme--dark .s {
    background: rgba(var(--v-theme-on-surface-variant), 0.55);
}

.n {
    background: rgb(var(--v-theme-primary));
    transition: flex-grow 320ms;
}

.col.parcial .pila {
    opacity: 0.55;
}

.ejes {
    display: flex;
    gap: 10px;
    padding: 8px 4px 0;
    font-size: 12px;
    color: rgba(var(--v-theme-on-surface), 0.68);
}

.ejes span {
    flex: 1;
    min-width: 0;
    text-align: center;
    white-space: nowrap;
    overflow: hidden;
    text-overflow: ellipsis;
}

.num {
    font-variant-numeric: tabular-nums;
}

@media (max-width: 900px) {
    .grafica,
    .ejes {
        gap: 4px;
    }

    .grafica {
        height: 190px;
    }
}

@media (max-width: 600px) {
    .tot {
        font-size: 11px;
    }

    .ejes {
        font-size: 11px;
    }
}

@media (prefers-reduced-motion: reduce) {
    .pila,
    .s,
    .n {
        transition: none;
    }
}
</style>
