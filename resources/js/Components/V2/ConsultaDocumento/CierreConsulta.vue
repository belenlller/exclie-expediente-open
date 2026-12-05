<script setup>
import { computed, onMounted, ref } from 'vue';
import { router } from '@inertiajs/vue3';
import { tomarCierre, resumenCierre } from './consultaDocumento.js';

// Hoja breve de cierre para Pages/V2/Consultations/Show.vue (la monta Auditoría al integrar). Sale solo cuando se
// llega de guardar en la pantalla nueva: esa pantalla deja en sessionStorage una marca con la hora (sin datos
// clínicos), que aquí se consume una vez. Además la consulta debe ser recién creada.
const props = defineProps({
    consultation: { type: Object, required: true },
});
const emit = defineEmits(['imprimir-receta']);

const abierta = ref(false);
const resumen = computed(() => resumenCierre(props.consultation));

function recienCreada(c) {
    const t = Date.parse(c?.created_at ?? '');
    if (!Number.isFinite(t)) return true;
    return Math.abs(Date.now() - t) <= 10 * 60 * 1000;
}

onMounted(() => {
    let almacen = null;
    try { almacen = window.sessionStorage; } catch { almacen = null; }
    abierta.value = tomarCierre(almacen) && recienCreada(props.consultation);
});

function imprimir() {
    abierta.value = false;
    emit('imprimir-receta');
}
function irA(url) {
    abierta.value = false;
    router.visit(url);
}
</script>

<template>
    <v-dialog v-model="abierta" max-width="440" :scrim="true">
        <v-card rounded="xl" class="cc pa-6 text-center">
            <svg class="cc__palomita" viewBox="0 0 52 52" aria-hidden="true">
                <circle cx="26" cy="26" r="24" />
                <path d="M15 27l8 8 15-17" />
            </svg>
            <h2 class="cc__t">Consulta guardada</h2>
            <p class="cc__d">{{ resumen.texto }}</p>
            <p v-if="resumen.faltan.length" class="cc__f">Quedó sin {{ resumen.faltan.map((f) => f.toLowerCase()).join(', ') }}. Puedes completarla con «Editar».</p>
            <div class="cc__acc">
                <v-btn v-if="resumen.conReceta" color="primary" variant="flat" rounded="pill" block @click="imprimir">Imprimir receta</v-btn>
                <v-btn variant="tonal" rounded="pill" block @click="irA(route('v2.clinical.agenda.index'))">Agendar seguimiento</v-btn>
                <v-btn v-if="consultation.patient_id" variant="text" color="primary" rounded="pill" block @click="irA(route('v2.patients.show', consultation.patient_id))">
                    Volver al expediente
                </v-btn>
                <v-btn variant="text" rounded="pill" block @click="abierta = false">Ver la consulta</v-btn>
            </div>
        </v-card>
    </v-dialog>
</template>

<style scoped>
.cc__palomita { display: block; width: 56px; height: 56px; margin: 0 auto 12px; fill: none; stroke: rgb(var(--v-theme-primary)); stroke-width: 3; stroke-linecap: round; stroke-linejoin: round; }
.cc__palomita circle { opacity: .25; }
.cc__palomita path { stroke-dasharray: 40; stroke-dashoffset: 40; animation: cc-trazo 420ms 180ms cubic-bezier(.2, .7, .2, 1) forwards; }
@keyframes cc-trazo { to { stroke-dashoffset: 0; } }
@media (prefers-reduced-motion: reduce) { .cc__palomita path { animation: none; stroke-dashoffset: 0; } }
.cc__t { margin: 0 0 4px; font-size: 20px; font-weight: 650; letter-spacing: -.01em; }
.cc__d { margin: 0 0 6px; color: rgba(var(--v-theme-on-surface), .7); }
.cc__f { margin: 0 0 8px; font-size: 13px; color: rgba(var(--v-theme-on-surface), .6); }
.cc__acc { display: flex; flex-direction: column; gap: 8px; margin-top: 12px; }
.cc__acc :deep(.v-btn) { text-transform: none; letter-spacing: 0; font-weight: 600; }
</style>
