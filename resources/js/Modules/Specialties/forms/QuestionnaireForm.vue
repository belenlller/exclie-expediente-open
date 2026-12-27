<script setup>
import { computed, onMounted, ref } from 'vue';
import QuestionnaireItems from '@/Components/V2/Questionnaire/QuestionnaireItems.vue';
import { suggestedStart } from '@/composables/useQuestionnaireScale';
import { useLocale } from '@/composables/useLocale';

const { tr } = useLocale();

/**
 * Formulario data-driven del motor de cuestionarios clínicos (instrumento de demostración del repositorio).
 *
 * Reemplaza los campos médicos cuando la especialidad activa es de tipo cuestionario.
 * Captura respuestas + puntos de inicio + recomendaciones. El PUNTAJE BRUTO lo calcula
 * el servidor al guardar (QuestionnaireScorer). Frontera de licencia: solo brutos.
 *
 * El render de ítems vive en el componente compartido QuestionnaireItems (reusado por la
 * página pública del magic link); aquí solo la cabecera del informante + recomendaciones.
 */
const props = defineProps({
    modelValue: { type: Object, default: () => ({}) },
    patient: { type: Object, default: null },
});
const emit = defineEmits(['update:modelValue']);

const INSTRUMENT_CODE = 'demo_adaptativo';

const instrument = ref(null);
const loading = ref(true);
const loadError = ref(null);

const data = computed({
    get: () => props.modelValue ?? {},
    set: (v) => emit('update:modelValue', v),
});

function patch(partial) {
    data.value = { ...data.value, ...partial };
}

// ── Edad del sujeto (para sugerir puntos de inicio) ──────────────────
const patientAgeYears = computed(() => {
    const bd = props.patient?.birth_date;
    if (!bd) return null;
    const diff = Date.now() - new Date(bd).getTime();
    if (Number.isNaN(diff)) return null;
    return Math.round((diff / (365.25 * 24 * 3600 * 1000)) * 10) / 10;
});

const subjectAge = computed(() => {
    const v = data.value.subject_age_years;
    return (v === null || v === undefined || v === '') ? patientAgeYears.value : Number(v);
});

function recOf(subCode) {
    return data.value.recommendations?.[subCode] ?? '';
}
function setRec(subCode, value) {
    const recommendations = { ...(data.value.recommendations ?? {}), [subCode]: value };
    patch({ recommendations });
}

onMounted(async () => {
    try {
        const { data: resp } = await window.axios.get(`/api/questionnaires/${INSTRUMENT_CODE}`);
        instrument.value = resp.instrument;

        // Inicializar payload (sin pisar lo ya capturado)
        const init = {};
        if (!data.value.instrument_code) init.instrument_code = INSTRUMENT_CODE;
        if ((data.value.subject_age_years === undefined || data.value.subject_age_years === null) && patientAgeYears.value !== null) {
            init.subject_age_years = patientAgeYears.value;
        }
        // Prefijar puntos de inicio sugeridos para que viajen en el payload
        if (!data.value.start_items) {
            const start_items = {};
            for (const sd of instrument.value.subdomains) start_items[sd.code] = suggestedStart(sd, subjectAge.value);
            init.start_items = start_items;
        }
        if (Object.keys(init).length) patch(init);
    } catch (e) {
        loadError.value = tr('No se pudo cargar el instrumento. Verifica tu sesión e inténtalo de nuevo.');
    } finally {
        loading.value = false;
    }
});
</script>

<template>
    <div>
        <v-alert
            type="info"
            variant="tonal"
            density="compact"
            class="mb-4"
            text="Solo se captura respuesta y se calcula el puntaje BRUTO por subdominio. La conversión a puntaje estándar/percentil/edad-equivalente la realiza la especialista con su material licenciado."
        />

        <div v-if="loading" class="d-flex justify-center pa-8">
            <v-progress-circular indeterminate color="primary" />
        </div>
        <v-alert v-else-if="loadError" type="error" variant="tonal" :text="loadError" />

        <template v-else-if="instrument">
            <div class="d-flex align-center ga-2 mb-4">
                <v-chip color="primary" variant="flat" size="small">{{ instrument.short_name || instrument.name }}</v-chip>
                <span class="text-caption text-medium-emphasis">v{{ instrument.version }} · {{ instrument.form }}</span>
            </div>

            <!-- Cabecera: informante + edad -->
            <v-row dense class="mb-2">
                <v-col cols="12" sm="5">
                    <v-text-field
                        :model-value="data.informant_name"
                        @update:model-value="patch({ informant_name: $event })"
                        label="Informante (nombre)"
                        variant="outlined" density="compact" hide-details="auto"
                    />
                </v-col>
                <v-col cols="12" sm="4">
                    <v-text-field
                        :model-value="data.informant_relationship"
                        @update:model-value="patch({ informant_relationship: $event })"
                        label="Relación con la persona"
                        placeholder="Madre, padre, otra…"
                        variant="outlined" density="compact" hide-details="auto"
                    />
                </v-col>
                <v-col cols="12" sm="3">
                    <v-text-field
                        :model-value="data.subject_age_years"
                        @update:model-value="patch({ subject_age_years: $event })"
                        label="Edad (años)"
                        type="number" step="0.1" min="0"
                        variant="outlined" density="compact" hide-details="auto"
                    />
                </v-col>
            </v-row>

            <QuestionnaireItems
                :instrument="instrument"
                :responses="data.responses ?? {}"
                @update:responses="patch({ responses: $event })"
                :start-items="data.start_items ?? {}"
                @update:start-items="patch({ start_items: $event })"
                :recommendations="data.recommendations ?? {}"
                @update:recommendations="patch({ recommendations: $event })"
                :subject-age="subjectAge"
                :show-recommendations="true"
            />

            <v-textarea
                :model-value="recOf('global')"
                @update:model-value="setRec('global', $event)"
                label="Recomendaciones generales"
                variant="outlined" density="compact" rows="3" auto-grow
                hide-details="auto" class="mt-4"
            />
        </template>
    </div>
</template>
