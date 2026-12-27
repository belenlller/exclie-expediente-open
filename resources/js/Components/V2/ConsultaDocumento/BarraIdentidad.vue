<script setup>
import { computed } from 'vue';
import AroAvance from './AroAvance.vue';
import { edad, fechaCorta } from './consultaDocumento.js';
import { useLocale } from '@/composables/useLocale';

const { tr } = useLocale();

// Barra fija: quién es el paciente (nombre, fecha de nacimiento y alergias siempre a la vista), el estado honesto
// del guardado y las acciones. En teléfono se parte en dos renglones y abre el índice y el resumen como hojas.
const props = defineProps({
    paciente: { type: Object, default: null },
    allergyState: { type: Object, default: null },
    alergiasNuevas: { type: Array, default: () => [] },
    estado: { type: String, required: true },
    estadoError: { type: Boolean, default: false },
    procesando: { type: Boolean, default: false },
    puedeGuardar: { type: Boolean, default: true },
    volverEtiqueta: { type: String, default: 'Expediente' },
    avance: { type: Object, required: true },
    compacta: { type: Boolean, default: false },
    mostrarResumen: { type: Boolean, default: false },
});
const emit = defineEmits(['volver', 'guardar', 'indice', 'resumen', 'ficha']);

const nombre = computed(() => [props.paciente?.first_name, props.paciente?.paternal_last_name, props.paciente?.maternal_last_name].filter(Boolean).join(' '));
const nacimiento = computed(() => {
    const f = fechaCorta(props.paciente?.birth_date);
    const e = edad(props.paciente?.birth_date);
    return [f, e !== null ? `${e} ${e === 1 ? tr('año') : tr('años')}` : null].filter(Boolean).join(' · ');
});

const alergia = computed(() => {
    const st = props.allergyState;
    const registradas = st?.status === 'present'
        ? (st.allergies || []).map((a) => (a.severity ? `${a.allergen} (${String(a.severity).toLowerCase()})` : a.allergen))
        : [];
    const nuevas = props.alergiasNuevas.map((a) => String(a.allergen || '').trim()).filter(Boolean);
    const todas = [...registradas, ...nuevas.filter((n) => !registradas.some((r) => r.toLowerCase().startsWith(n.toLowerCase())))];
    if (todas.length) return { texto: tr`Alergia: ${todas.join(', ')}`, alerta: true };
    if (st?.status === 'denied') return { texto: tr('Niega alergias'), alerta: false };
    if (!props.paciente) return null;
    return { texto: tr('Alergias sin registro'), alerta: false };
});

const esMac = typeof navigator !== 'undefined' && /Mac|iPhone|iPad/.test(navigator.platform || navigator.userAgent || '');
const atajo = esMac ? '⌘S' : 'Ctrl+S';
</script>

<template>
    <div class="cd-barra" :class="{ 'is-compacta': compacta }">
        <button type="button" class="cd-barra__volver" @click="emit('volver')">‹ {{ volverEtiqueta }}</button>

        <button v-if="paciente" type="button" class="cd-barra__quien" title="Ficha del paciente" @click="emit('ficha')">
            <b>{{ nombre }}</b><span v-if="nacimiento"> · {{ nacimiento }}</span>
        </button>
        <span v-else class="cd-barra__quien cd-barra__quien--vacio">Sin paciente</span>

        <span v-if="alergia" class="cd-barra__alergia" :class="{ 'is-alerta': alergia.alerta }">{{ alergia.texto }}</span>

        <span class="cd-barra__hueco" />

        <span class="cd-barra__estado" :class="{ 'is-error': estadoError }" role="status" aria-live="polite">{{ estado }}</span>

        <button v-if="compacta && avance.aplica" type="button" class="cd-barra__mini" aria-label="Apartados de la nota" @click="emit('indice')">
            <AroAvance :hechos="avance.hechos.length" :total="avance.total" :tamano="30" />
        </button>
        <v-btn v-if="mostrarResumen" variant="text" icon="mdi-card-account-details-outline" aria-label="Lo último del paciente" title="Lo último del paciente" @click="emit('resumen')" />

        <span class="cd-barra__dictado"><slot name="dictado" /></span>

        <v-btn
            color="primary"
            variant="flat"
            rounded="pill"
            class="cd-barra__guardar"
            :loading="procesando"
            :disabled="!puedeGuardar"
            :title="puedeGuardar ? `Guardar la consulta (${atajo})` : 'Elige al paciente para guardar'"
            @click="emit('guardar')"
        >
            Guardar consulta
        </v-btn>
    </div>
</template>

<style scoped>
.cd-barra {
    position: sticky;
    top: var(--v-layout-top, 64px);
    z-index: 5;
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: 8px 14px;
    padding: 10px 0 12px;
    margin: -8px 0 22px;
    background: var(--cd-barra-fondo);
    backdrop-filter: blur(8px);
    border-bottom: 1px solid var(--cd-linea);
}
.cd-barra__volver { color: var(--cd-suave); font-size: 14px; padding: 6px 10px 6px 0; }
.cd-barra__volver:hover { color: var(--cd-tinta); }
.cd-barra__quien { color: var(--cd-suave); text-align: left; padding: 4px 6px; margin-left: -6px; border-radius: 8px; transition: background var(--cd-mov); }
.cd-barra__quien:hover { background: var(--cd-campo); }
.cd-barra__quien b { color: var(--cd-tinta); font-weight: 650; }
.cd-barra__quien--vacio { font-style: italic; }
.cd-barra__alergia { padding: 5px 12px; border-radius: 999px; background: var(--cd-campo); font-size: 13px; color: var(--cd-suave); }
.cd-barra__alergia.is-alerta { background: var(--cd-alerta-suave); color: var(--cd-alerta-tinta); font-weight: 600; }
.cd-barra__hueco { flex: 1; }
.cd-barra__estado { color: var(--cd-tenue); font-size: 13px; }
.cd-barra__estado.is-error { color: var(--cd-alerta); font-weight: 600; }
.cd-barra__dictado { display: inline-flex; }
.cd-barra__mini { display: grid; place-items: center; border-radius: 999px; padding: 2px; }
.cd-barra__guardar { font-weight: 600; letter-spacing: 0; text-transform: none; }
.cd-barra button:focus-visible { outline: 2px solid var(--cd-acento); outline-offset: 2px; }

/* Teléfono: dos renglones; el nombre y la alergia nunca se esconden. */
.cd-barra.is-compacta { gap: 6px 10px; padding: 8px 0 10px; }
.cd-barra.is-compacta .cd-barra__quien { flex: 1 1 60%; }
.cd-barra.is-compacta .cd-barra__alergia { order: 3; }
.cd-barra.is-compacta .cd-barra__hueco { flex-basis: 100%; height: 0; order: 4; }
.cd-barra.is-compacta .cd-barra__estado { order: 3; margin-left: auto; }
.cd-barra.is-compacta .cd-barra__mini,
.cd-barra.is-compacta .v-btn,
.cd-barra.is-compacta .cd-barra__dictado { order: 5; }
.cd-barra.is-compacta .cd-barra__guardar { margin-left: auto; }
</style>
