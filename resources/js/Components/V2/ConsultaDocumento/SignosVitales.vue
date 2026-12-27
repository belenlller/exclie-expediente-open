<script setup>
import { computed } from 'vue';
import { categoriaImc, fechaCorta } from './consultaDocumento.js';
import { useLocale } from '@/composables/useLocale';

const { tr } = useLocale();

// Somatometría y signos, los mismos nueve campos y rangos de la pantalla de hoy (ConsultationFormV2), con el
// último valor conocido debajo. El IMC lo calcula la página con el mismo redondeo.
const props = defineProps({
    form: { type: Object, required: true },
    anteriores: { type: Object, default: () => ({}) }, // ultimosSignos()
});

const campos = [
    { k: 'pulse', etiqueta: tr('Pulso'), unidad: tr('lpm'), min: 0, max: 300, step: 1, ph: tr('lpm') },
    { k: 'respiratory_rate', etiqueta: tr('Frec. resp.'), unidad: tr('rpm'), min: 0, max: 100, step: 1, ph: tr('rpm') },
    { k: 'temperature_c', etiqueta: tr('Temp.'), unidad: '°C', min: 30, max: 45, step: 0.1, ph: '°C' },
    { k: 'oxygen_saturation', etiqueta: 'SpO₂', unidad: '%', min: 0, max: 100, step: 1, ph: '%' },
    { k: 'glucose_mg_dl', etiqueta: tr('Glucosa'), unidad: 'mg/dL', min: 0, max: 1000, step: 1, ph: 'mg/dL' },
    { k: 'weight_kg', etiqueta: tr('Peso'), unidad: 'kg', min: 0, max: 500, step: 0.1, ph: 'kg' },
    { k: 'height_m', etiqueta: 'Talla', unidad: 'm', min: 0, max: 3, step: 0.01, ph: 'm' },
];

function antes(k) {
    const a = props.anteriores?.[k];
    return a ? tr`antes ${a.valor}` : '';
}
function titulo(k) {
    const a = props.anteriores?.[k];
    return a ? tr`Último valor, del ${fechaCorta(a.fecha)}` : undefined;
}

const err = (k) => props.form.errors?.[k];
const presionError = computed(() => err('bp_systolic') || err('bp_diastolic'));
const imcTexto = computed(() => (props.form.bmi ? String(props.form.bmi) : '·'));
const imcCategoria = computed(() => categoriaImc(props.form.bmi));
const mensajes = computed(() => ['bp_systolic', 'bp_diastolic', ...campos.map((c) => c.k), 'bmi']
    .map((k) => err(k))
    .filter(Boolean));
</script>

<template>
    <div class="cd-signos" role="group" aria-labelledby="cd-signos-t">
        <label class="cd-signo cd-signo--ancho" :class="{ 'is-invalido': presionError }" :title="titulo('presion')">
            <span class="cd-signo__e">Presión</span>
            <span class="cd-signo__pa">
                <input
                    v-model.number="form.bp_systolic"
                    class="cd-num"
                    type="number"
                    inputmode="numeric"
                    min="0"
                    max="300"
                    placeholder="sist."
                    aria-label="Presión sistólica (mmHg)"
                    :aria-invalid="err('bp_systolic') ? 'true' : undefined"
                >
                <span aria-hidden="true">/</span>
                <input
                    v-model.number="form.bp_diastolic"
                    class="cd-num"
                    type="number"
                    inputmode="numeric"
                    min="0"
                    max="200"
                    placeholder="diast."
                    aria-label="Presión diastólica (mmHg)"
                    :aria-invalid="err('bp_diastolic') ? 'true' : undefined"
                >
            </span>
            <small>{{ antes('presion') || 'mmHg' }}</small>
        </label>
        <label
            v-for="c in campos"
            :key="c.k"
            class="cd-signo"
            :class="{ 'is-invalido': err(c.k) }"
            :title="titulo(c.k)"
        >
            <span class="cd-signo__e">{{ c.etiqueta }}</span>
            <input
                v-model.number="form[c.k]"
                class="cd-num"
                type="number"
                :inputmode="c.step < 1 ? 'decimal' : 'numeric'"
                :min="c.min"
                :max="c.max"
                :step="c.step"
                :placeholder="c.ph"
                :aria-label="`${c.etiqueta} (${c.unidad})`"
                :aria-invalid="err(c.k) ? 'true' : undefined"
            >
            <small>{{ antes(c.k) || '\u00a0' }}</small>
        </label>
        <div class="cd-signo cd-signo--auto">
            <span class="cd-signo__e">IMC</span>
            <output class="cd-num" aria-live="polite" aria-label="Índice de masa corporal">{{ imcTexto }}</output>
            <small>{{ imcCategoria || 'automático' }}</small>
        </div>
    </div>
    <p v-for="(m, i) in mensajes" :key="i" class="cd-signos__error" role="alert">{{ m }}</p>
</template>

<style scoped>
.cd-signos { display: grid; grid-template-columns: repeat(auto-fill, minmax(92px, 1fr)); gap: 6px; margin: 6px 0 4px; }
.cd-signo {
    display: block;
    min-width: 0;
    background: var(--cd-campo);
    border-radius: 12px;
    padding: 8px 9px;
    overflow: hidden;
    cursor: text;
    transition: background var(--cd-mov), box-shadow var(--cd-mov);
}
.cd-signo--ancho { grid-column: span 2; }
.cd-signo:focus-within { background: var(--cd-fondo); box-shadow: 0 0 0 1.5px var(--cd-acento); }
.cd-signo.is-invalido { box-shadow: 0 0 0 1.5px var(--cd-alerta); }
.cd-signo--auto { cursor: default; }
.cd-signo__e { display: block; font-size: 12px; color: var(--cd-suave); }
.cd-signo__pa { display: flex; align-items: baseline; gap: 4px; color: var(--cd-tenue); }
.cd-signo__pa .cd-num { width: 50%; }
.cd-num {
    display: block;
    width: 100%;
    border: 0;
    outline: 0;
    background: transparent;
    font: inherit;
    font-size: 17px;
    font-weight: 650;
    color: var(--cd-tinta);
    padding: 1px 0;
    font-variant-numeric: tabular-nums;
    -moz-appearance: textfield;
}
.cd-num::-webkit-outer-spin-button,
.cd-num::-webkit-inner-spin-button { -webkit-appearance: none; margin: 0; }
.cd-num::placeholder { color: var(--cd-tenue); font-weight: 500; }
.cd-signo small { display: block; font-size: 11px; color: var(--cd-tenue); white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
.cd-signos__error { margin: 4px 0 0; font-size: 13px; color: var(--cd-alerta); }
</style>
