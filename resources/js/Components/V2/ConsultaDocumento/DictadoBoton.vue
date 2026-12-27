<script setup>
import { ref } from 'vue';
import axios from 'axios';
import { useLocale } from '@/composables/useLocale';

const { tr } = useLocale();

// Acceso al «Dictado Inteligente» de hoy, sin rediseñarlo. Comprobado en el código (a87eccb2): el botón de hoy
// crea otra consulta vacía (ConsultationController::createDraft) y abre el dictado de ESA consulta en otra
// pestaña (VoiceDictationController::start); lo escrito aquí no pasa al dictado. Por eso se explica antes de abrir.
const props = defineProps({
    patientId: { type: [Number, String], default: null },
    doctorId: { type: [Number, String], default: null },
    visitKind: { type: String, default: null },
    compacto: { type: Boolean, default: false },
});
// 'borrador': id de la consulta vacía que crea el dictado; la pantalla la excluye al buscar si ya se guardó (B-1).
const emit = defineEmits(['error', 'borrador']);

const dialogo = ref(false);
const cargando = ref(false);

async function abrir() {
    cargando.value = true;
    try {
        const { data } = await axios.post(route('v2.consultations.draft'), {
            patient_id: props.patientId,
            doctor_id: props.doctorId,
            visit_kind: props.visitKind,
        });
        if (data?.consultation_id) emit('borrador', data.consultation_id);
        window.open(data.voice_dictation_url, '_blank', 'noopener,noreferrer');
        dialogo.value = false;
    } catch (e) {
        emit('error', e?.response?.data?.message || tr('No se pudo iniciar el Dictado Inteligente.'));
    } finally {
        cargando.value = false;
    }
}
</script>

<template>
    <!-- Dos botones y no uno: con slot por omisión, VBtn pinta el slot (vacío) en lugar del ícono. -->
    <v-btn
        v-if="compacto"
        icon="mdi-microphone-outline"
        variant="text"
        :disabled="!patientId"
        aria-label="Dictado Inteligente"
        :title="patientId ? 'Dictado Inteligente' : 'Elige al paciente para dictar'"
        @click="dialogo = true"
    />
    <v-btn
        v-else
        prepend-icon="mdi-microphone-outline"
        variant="text"
        class="text-none"
        :disabled="!patientId"
        :title="patientId ? 'Dictado Inteligente' : 'Elige al paciente para dictar'"
        @click="dialogo = true"
    >
        Dictar
    </v-btn>

    <v-dialog v-model="dialogo" max-width="500">
        <v-card rounded="xl" class="pa-2">
            <v-card-title class="text-h6">El dictado se abre aparte</v-card-title>
            <v-card-text class="d-flex flex-column ga-3">
                <p class="mb-0">
                    El Dictado Inteligente crea en otra pestaña una consulta nueva y vacía para este paciente, y ahí se
                    dicta. Lo que ya escribiste en esta pantalla no pasa al dictado.
                </p>
                <p class="mb-0">
                    Si dictas, termina la consulta en esa pestaña y no guardes también esta, o quedarán dos consultas.
                </p>
            </v-card-text>
            <v-card-actions class="flex-wrap ga-2">
                <v-spacer />
                <v-btn variant="text" class="text-none" @click="dialogo = false">Seguir aquí</v-btn>
                <v-btn color="primary" variant="flat" class="text-none" :loading="cargando" prepend-icon="mdi-open-in-new" @click="abrir">
                    Abrir el dictado
                </v-btn>
            </v-card-actions>
        </v-card>
    </v-dialog>
</template>
