<script setup lang="ts">
// Selector de periodo del tablero (7 días a 12 meses), con la pastilla que se desliza como en la muestra aprobada.
// Los periodos sin historia suficiente salen deshabilitados.
import { nextTick, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import { useLocale } from '@/composables/useLocale';

const { tr } = useLocale();

interface Opcion {
    id: string;
    label: string;
    enabled: boolean;
}

const props = defineProps<{
    options: Opcion[];
    modelValue: string;
    busy?: boolean;
}>();

const emit = defineEmits<{
    (e: 'update:modelValue', value: string): void;
}>();

// En teléfono no caben los seis nombres completos.
const CORTOS: Record<string, string> = { '7d': '7 d', '15d': '15 d', mes: tr('Mes'), '3m': '3 m', '6m': '6 m', '12m': '12 m' };

const grupo = ref<HTMLElement | null>(null);
const pastilla = ref({ ancho: 0, x: 0 });
let observador: ResizeObserver | null = null;

function medir(): void {
    const elegido = grupo.value?.querySelector<HTMLElement>('button[aria-pressed="true"]');
    pastilla.value = elegido ? { ancho: elegido.offsetWidth, x: elegido.offsetLeft } : { ancho: 0, x: 0 };
}

function elegir(opcion: Opcion): void {
    if (!opcion.enabled || props.busy || opcion.id === props.modelValue) {
        return;
    }
    emit('update:modelValue', opcion.id);
}

onMounted(() => {
    medir();
    if (grupo.value && typeof ResizeObserver !== 'undefined') {
        observador = new ResizeObserver(() => medir());
        observador.observe(grupo.value);
    }
});

onBeforeUnmount(() => observador?.disconnect());

watch(() => props.modelValue, () => nextTick(medir));
</script>

<template>
    <div ref="grupo" class="selector" role="group" aria-label="Periodo" :aria-busy="busy ? 'true' : 'false'">
        <span
            class="pastilla"
            aria-hidden="true"
            :style="{ width: `${pastilla.ancho}px`, transform: `translateX(${pastilla.x}px)` }"
        />
        <button
            v-for="opcion in options"
            :key="opcion.id"
            type="button"
            :aria-pressed="opcion.id === modelValue ? 'true' : 'false'"
            :aria-label="opcion.enabled ? opcion.label : `${opcion.label}: disponible cuando tengas más historia`"
            :title="opcion.enabled ? opcion.label : 'Disponible cuando tengas más historia'"
            :disabled="!opcion.enabled"
            @click="elegir(opcion)"
        >
            <span class="largo" aria-hidden="true">{{ opcion.label }}</span>
            <span class="corto" aria-hidden="true">{{ CORTOS[opcion.id] ?? opcion.label }}</span>
        </button>
    </div>
</template>

<style scoped>
.selector {
    position: relative;
    display: inline-flex;
    padding: 3px;
    border-radius: 999px;
    background: rgba(var(--v-theme-on-surface), 0.06);
}

.selector button {
    position: relative;
    z-index: 1;
    padding: 7px 14px;
    border: 0;
    border-radius: 999px;
    background: none;
    font: inherit;
    font-size: 14px;
    color: rgba(var(--v-theme-on-surface), 0.68);
    cursor: pointer;
    white-space: nowrap;
    transition: color 200ms cubic-bezier(0.2, 0.7, 0.2, 1);
}

.selector button[aria-pressed='true'] {
    color: rgb(var(--v-theme-on-surface));
    font-weight: 600;
}

.selector button:disabled {
    color: rgba(var(--v-theme-on-surface), 0.32);
    cursor: not-allowed;
}

.selector button:focus-visible {
    outline: 2px solid rgb(var(--v-theme-primary));
    outline-offset: 2px;
}

.pastilla {
    position: absolute;
    top: 3px;
    bottom: 3px;
    left: 0;
    width: 0;
    border-radius: 999px;
    background: rgb(var(--v-theme-surface));
    border: 1px solid rgba(var(--v-theme-on-surface), 0.08);
    box-shadow: 0 1px 3px rgba(var(--v-theme-on-surface), 0.14);
    transition: transform 200ms cubic-bezier(0.2, 0.7, 0.2, 1), width 200ms cubic-bezier(0.2, 0.7, 0.2, 1);
}

.corto {
    display: none;
}

@media (max-width: 600px) {
    .selector {
        display: flex;
        width: 100%;
    }

    .selector button {
        flex: 1 1 0;
        padding: 7px 4px;
        font-size: 13px;
    }

    .largo {
        display: none;
    }

    .corto {
        display: inline;
    }
}

@media (prefers-reduced-motion: reduce) {
    .selector button,
    .pastilla {
        transition: none;
    }
}
</style>
