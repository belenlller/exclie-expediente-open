<script setup>
import { ref, watch, nextTick, onMounted, onBeforeUnmount, computed } from 'vue';

// Renglón de la nota: un textarea sin caja que crece con el texto; se marca solo al escribir en él.
const props = defineProps({
    id: { type: String, default: undefined },
    placeholder: { type: String, default: '' },
    maxlength: { type: Number, default: undefined },
    invalido: { type: Boolean, default: false },
    etiquetadoPor: { type: String, default: undefined },
    describidoPor: { type: String, default: undefined },
});
const model = defineModel({ type: String, default: '' });
const emit = defineEmits(['blur']);

const el = ref(null);

function ajustar() {
    const t = el.value;
    if (!t) return;
    t.style.height = 'auto';
    t.style.height = `${t.scrollHeight}px`;
}

watch(model, () => nextTick(ajustar));
// La altura depende del ancho (y Chrome cuenta el texto de ejemplo): se recalcula si cambia el ancho de la columna.
let observador = null;
let anchoPrevio = 0;
onMounted(() => {
    ajustar();
    if (el.value && typeof ResizeObserver !== 'undefined') {
        observador = new ResizeObserver(([e]) => {
            const w = Math.round(e.contentRect.width);
            if (w !== anchoPrevio) { anchoPrevio = w; ajustar(); }
        });
        observador.observe(el.value);
    }
});
onBeforeUnmount(() => observador?.disconnect());

const cuenta = computed(() => String(model.value ?? '').length);
const verCuenta = computed(() => props.maxlength && cuenta.value > props.maxlength * 0.9);

defineExpose({ focus: () => el.value?.focus() });
</script>

<template>
    <div class="cd-texto">
        <textarea
            :id="id"
            ref="el"
            v-model="model"
            rows="1"
            class="cd-texto__campo"
            :class="{ 'cd-texto__campo--invalido': invalido }"
            :placeholder="placeholder"
            :maxlength="maxlength"
            :aria-invalid="invalido ? 'true' : undefined"
            :aria-labelledby="etiquetadoPor"
            :aria-describedby="describidoPor"
            @input="ajustar"
            @blur="emit('blur')"
        />
        <span v-if="verCuenta" class="cd-texto__cuenta" aria-live="polite">{{ cuenta.toLocaleString('es-MX') }} de {{ maxlength.toLocaleString('es-MX') }}</span>
    </div>
</template>

<style scoped>
.cd-texto__campo {
    display: block;
    width: 100%;
    border: 0;
    outline: 0;
    resize: none;
    overflow: hidden;
    background: transparent;
    font: inherit;
    font-size: 16px;
    line-height: 1.55;
    color: var(--cd-tinta);
    padding: 4px 0 6px;
    min-height: 1.6em;
    border-bottom: 1.5px solid transparent;
    transition: border-color var(--cd-mov);
}
.cd-texto__campo:focus { border-bottom-color: var(--cd-sub); }
.cd-texto__campo::placeholder { color: var(--cd-tenue); }
.cd-texto__campo--invalido { border-bottom-color: var(--cd-alerta); }
.cd-texto__cuenta { display: block; text-align: right; font-size: 12px; color: var(--cd-tenue); }
</style>
