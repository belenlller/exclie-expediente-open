<script setup>
import { ref, computed } from 'vue';
import { useLocale } from '@/composables/useLocale';

const { tr, trEn } = useLocale();

// Aviso NO bloqueante al guardar si faltan diagnóstico, exploración física o plan
// (auditoría calidad 2026-10-02: exploración 15 %, plan 14 %, sin Dx 36 %).
const props = defineProps({
    form: { type: Object, required: true },
});

const show = ref(false);
let proceed = null;

const filled = (v) => String(v ?? '').replace(/<[^>]*>/g, '').trim() !== '';

const missing = computed(() => {
    const f = props.form;
    // Cuestionarios clínicos (psicología) no llevan nota médica
    if (f.specialty_code === 'questionnaires') return [];
    const out = [];
    if (!Array.isArray(f.diagnoses) || f.diagnoses.length === 0) out.push(tr('Diagnóstico'));
    if (!filled(f.objective) && !filled(f.physical_exam)) out.push(tr('Exploración física'));
    if (!filled(f.plan)) out.push(trEn('soap')('Plan'));
    return out;
});

/** Devuelve true si mostró el aviso (el padre no debe guardar todavía). */
function check(onProceed) {
    if (missing.value.length === 0) return false;
    proceed = onProceed;
    show.value = true;
    return true;
}

function saveAnyway() {
    show.value = false;
    if (proceed) proceed();
}

defineExpose({ check });
</script>

<template>
    <v-dialog v-model="show" max-width="480">
        <v-card rounded="xl">
            <v-card-title class="text-h6 pa-4 d-flex align-center">
                <v-icon class="mr-2" color="warning">mdi-clipboard-alert-outline</v-icon>
                Faltan datos clínicos
            </v-card-title>
            <v-card-text class="pa-4 pt-0">
                <p class="text-body-2 mb-3">
                    Faltan: <strong>{{ missing.join(' · ') }}</strong>.
                </p>
                <p class="text-caption text-medium-emphasis mb-0">
                    Una nota completa (diagnóstico codificado, exploración y plan) es la que sirve para informes de
                    aseguradora y protege al médico (NOM-004). Puedes guardar de todos modos.
                </p>
            </v-card-text>
            <v-card-actions class="pa-4 pt-0">
                <v-spacer />
                <v-btn variant="text" @click="saveAnyway">Guardar de todos modos</v-btn>
                <v-btn color="primary" variant="flat" @click="show = false">Completar</v-btn>
            </v-card-actions>
        </v-card>
    </v-dialog>
</template>
