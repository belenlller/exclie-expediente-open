<script setup>
// Apartado de la nota: sin caja, una línea arriba y su título. `modulo` envuelve un componente existente
// (órdenes, vacunas, nota quirúrgica…) sin tocarlo: le quita fondos blancos fijos para que se lea en oscuro.
defineProps({
    id: { type: String, required: true },
    etiqueta: { type: String, required: true },
    quitable: { type: Boolean, default: false },
    error: { type: Boolean, default: false },
    modulo: { type: Boolean, default: false },
});
const emit = defineEmits(['quitar']);
</script>

<template>
    <section
        :id="`cd-${id}`"
        class="cd-apt"
        :class="{ 'cd-apt--error': error, 'cd-apt--modulo': modulo }"
        :aria-labelledby="`cd-${id}-t`"
        tabindex="-1"
    >
        <div class="cd-apt__cab">
            <h2 :id="`cd-${id}-t`" class="cd-apt__t">{{ etiqueta }}</h2>
            <slot name="cab" />
            <button v-if="quitable" type="button" class="cd-apt__quitar" @click="emit('quitar')">Quitar</button>
        </div>
        <slot />
    </section>
</template>

<style scoped>
.cd-apt {
    padding: 16px 0 10px;
    border-top: 1px solid var(--cd-linea);
    scroll-margin-top: calc(var(--v-layout-top, 64px) + 96px);
    outline: none;
}
.cd-apt--error { border-top-color: var(--cd-alerta); }
.cd-apt__cab { display: flex; align-items: baseline; gap: 10px; margin-bottom: 2px; }
.cd-apt__t {
    margin: 0;
    font-size: 13px;
    font-weight: 600;
    color: var(--cd-suave);
    letter-spacing: 0;
    text-transform: none;
}
.cd-apt--error .cd-apt__t { color: var(--cd-alerta); }
.cd-apt__quitar {
    margin-left: auto;
    font-size: 12.5px;
    color: var(--cd-tenue);
    padding: 2px 8px;
    border-radius: 999px;
    transition: background var(--cd-mov), color var(--cd-mov);
}
.cd-apt__quitar:hover { color: var(--cd-tinta); background: var(--cd-campo); }
.cd-apt__quitar:focus-visible { outline: 2px solid var(--cd-acento); outline-offset: 2px; }

/* Componentes existentes dentro de la nota: sin fondos blancos ni grises fijos (en oscuro dejaban bloques claros). */
.cd-apt--modulo { padding-bottom: 18px; }
.cd-apt--modulo :deep(.bg-white),
.cd-apt--modulo :deep(.bg-grey-lighten-3),
.cd-apt--modulo :deep(.bg-grey-lighten-4),
.cd-apt--modulo :deep(.bg-indigo-lighten-5),
.cd-apt--modulo :deep(.bg-teal-lighten-5) {
    background-color: transparent !important;
    color: inherit !important;
}
.cd-apt--modulo :deep([style*="background-color: white"]),
.cd-apt--modulo :deep([style*="background: white"]) {
    background-color: transparent !important;
}
.cd-apt--modulo :deep([style*="#E2E8F0"]) { border-color: var(--cd-linea) !important; }
.cd-apt--modulo :deep(.v-card--variant-outlined) { border-color: var(--cd-linea) !important; }
.cd-apt--modulo :deep(.text-indigo-darken-4) { color: rgb(var(--v-theme-on-surface)) !important; }
.cd-apt--modulo :deep(.border-indigo-lighten-3) { border-color: var(--cd-linea) !important; }
.v-theme--dark .cd-apt--modulo :deep(.ql-snow .ql-stroke) { stroke: currentColor; }
.v-theme--dark .cd-apt--modulo :deep(.ql-snow .ql-fill) { fill: currentColor; }
.v-theme--dark .cd-apt--modulo :deep(.ql-snow .ql-picker) { color: inherit; }
.v-theme--dark .cd-apt--modulo :deep(.ql-toolbar),
.v-theme--dark .cd-apt--modulo :deep(.ql-container) { border-color: var(--cd-linea); color: rgb(var(--v-theme-on-surface)); }
</style>
