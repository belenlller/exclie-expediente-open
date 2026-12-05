<script setup lang="ts">
// Número que cuenta hasta su valor (420 ms, con desaceleración). Sin animación si el sistema pide movimiento reducido.
// El lector de pantalla lee solo el valor final.
import { onBeforeUnmount, ref, watch } from 'vue';

const props = defineProps<{
    value: number;
}>();

const mostrado = ref(0);
let cuadro = 0;

function animar(desde: number, hasta: number): void {
    cancelAnimationFrame(cuadro);
    const reducido = typeof window === 'undefined'
        || window.matchMedia?.('(prefers-reduced-motion: reduce)').matches;
    if (reducido || desde === hasta) {
        mostrado.value = hasta;

        return;
    }

    const inicio = performance.now();
    const duracion = 420;
    const paso = (t: number) => {
        const k = Math.min(1, (t - inicio) / duracion);
        const suave = 1 - Math.pow(1 - k, 3);
        mostrado.value = Math.round(desde + (hasta - desde) * suave);
        if (k < 1) {
            cuadro = requestAnimationFrame(paso);
        }
    };
    cuadro = requestAnimationFrame(paso);
}

watch(() => props.value, (nuevo, anterior) => animar(anterior ?? 0, nuevo), { immediate: true });

onBeforeUnmount(() => cancelAnimationFrame(cuadro));
</script>

<template>
    <span class="cifra-animada">
        <span aria-hidden="true">{{ mostrado.toLocaleString('es-MX') }}</span>
        <span class="solo-lector">{{ value.toLocaleString('es-MX') }}</span>
    </span>
</template>

<style scoped>
.cifra-animada {
    font-variant-numeric: tabular-nums;
}

.solo-lector {
    position: absolute;
    width: 1px;
    height: 1px;
    padding: 0;
    margin: -1px;
    overflow: hidden;
    clip: rect(0, 0, 0, 0);
    white-space: nowrap;
    border: 0;
}
</style>
