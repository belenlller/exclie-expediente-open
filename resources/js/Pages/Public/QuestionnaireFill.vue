<script setup>
import { ref, reactive, computed } from 'vue';
import { Head, router } from '@inertiajs/vue3';
import QuestionnaireItems from '@/Components/V2/Questionnaire/QuestionnaireItems.vue';
import { tFor } from '@/i18n';

/**
 * Llenado público de un cuestionario clínico vía magic link (SIN login).
 *
 * Layout propio mínimo (sin sidebar). Frontera de licencia: no muestra puntajes ni
 * recomendaciones. El servidor calcula el bruto cuando el médico importa y firma.
 */
const props = defineProps({
    token: { type: String, required: true },
    instrument: { type: Object, required: true },
    draft: { type: Object, default: () => ({}) },
    remainingOpens: { type: Number, default: 0 },
    subjectAgeYears: { type: [Number, null], default: null },
    patientFirstName: { type: String, default: null },
});

// Idioma del CUESTIONARIO (no del navegador): página pública sin usuario.
const qt = tFor(props.instrument.language || 'es');
const isSelf = props.instrument.form === 'self';

const responses = ref({ ...(props.draft.responses ?? {}) });
const startItems = ref({ ...(props.draft.start_items ?? {}) });
const header = reactive({
    informant_name: props.draft.informant_name ?? '',
    informant_relationship: props.draft.informant_relationship ?? '',
    subject_age_years: props.draft.subject_age_years ?? props.subjectAgeYears ?? null,
});

const saving = ref(false);
const submitting = ref(false);
const savedAt = ref(null);
const errorMsg = ref(null);
const submitted = ref(false);

const subjectAge = computed(() => {
    const v = header.subject_age_years;
    return (v === null || v === undefined || v === '') ? null : Number(v);
});

function payload() {
    return {
        responses: responses.value,
        start_items: startItems.value,
        informant_name: header.informant_name || null,
        informant_relationship: header.informant_relationship || null,
        subject_age_years: subjectAge.value,
    };
}

// Autosave con debounce al cambiar respuestas.
let debounceTimer = null;
function scheduleAutosave() {
    clearTimeout(debounceTimer);
    debounceTimer = setTimeout(() => saveDraft(true), 1500);
}

async function saveDraft(silent = false) {
    if (saving.value || submitted.value) return;
    saving.value = true;
    errorMsg.value = null;
    try {
        const { data } = await window.axios.post(`/q/${props.token}/draft`, payload());
        savedAt.value = data?.saved_at ?? new Date().toISOString();
    } catch (e) {
        if (e?.response?.status === 410) {
            errorMsg.value = qt('q.err_gone');
        } else if (!silent) {
            errorMsg.value = qt('q.err_save');
        }
    } finally {
        saving.value = false;
    }
}

function onResponses(v) { responses.value = v; scheduleAutosave(); }
function onStartItems(v) { startItems.value = v; scheduleAutosave(); }

function submit() {
    submitting.value = true;
    router.post(`/q/${props.token}/submit`, payload(), {
        onFinish: () => { submitting.value = false; },
        onSuccess: () => { submitted.value = true; },
    });
}
</script>

<template>
    <Head :title="instrument.short_name || instrument.name || 'Cuestionario'" />
    <v-app>
        <v-main class="bg-surface">
            <v-container style="max-width: 880px" class="py-6">
                <div class="d-flex align-center ga-2 mb-2">
                    <v-icon color="primary">mdi-clipboard-text-outline</v-icon>
                    <span class="text-h6">{{ instrument.short_name || instrument.name }}</span>
                    <v-chip size="x-small" variant="tonal" class="ml-1">v{{ instrument.version }}</v-chip>
                </div>
                <p class="text-body-2 text-medium-emphasis mb-4">
                    <template v-if="patientFirstName">{{ qt('q.for').replace('{name}', patientFirstName) }} </template>
                    {{ isSelf ? qt('q.intro_self') : qt('q.intro_caregiver') }}
                </p>

                <v-alert
                    v-if="remainingOpens <= 1"
                    type="warning" variant="tonal" density="compact" class="mb-4"
                    :text="`Te quedan ${remainingOpens} entrada(s) a este enlace. Procura terminar y enviar en esta sesión.`"
                />
                <v-alert v-if="errorMsg" type="error" variant="tonal" density="compact" class="mb-4" :text="errorMsg" />

                <v-card variant="outlined" class="mb-4">
                    <v-card-text>
                        <v-row dense>
                            <v-col cols="12" sm="5">
                                <v-text-field
                                    v-model="header.informant_name"
                                    @update:model-value="scheduleAutosave"
                                    :label="isSelf ? qt('q.your_name_self') : qt('q.your_name')"
                                    variant="outlined" density="compact" hide-details="auto"
                                />
                            </v-col>
                            <v-col v-if="!isSelf" cols="12" sm="4">
                                <v-text-field
                                    v-model="header.informant_relationship"
                                    @update:model-value="scheduleAutosave"
                                    :label="qt('q.relationship')"
                                    placeholder="Madre, padre, otra…"
                                    variant="outlined" density="compact" hide-details="auto"
                                />
                            </v-col>
                            <v-col cols="12" sm="3">
                                <v-text-field
                                    v-model="header.subject_age_years"
                                    @update:model-value="scheduleAutosave"
                                    :label="qt('q.age')"
                                    type="number" step="0.1" min="0"
                                    variant="outlined" density="compact" hide-details="auto"
                                />
                            </v-col>
                        </v-row>
                    </v-card-text>
                </v-card>

                <QuestionnaireItems
                    :instrument="instrument"
                    :responses="responses"
                    @update:responses="onResponses"
                    :start-items="startItems"
                    @update:start-items="onStartItems"
                    :subject-age="subjectAge"
                    :show-recommendations="false"
                />

                <div class="d-flex align-center ga-3 mt-6">
                    <v-btn
                        variant="tonal" color="primary"
                        :loading="saving" @click="saveDraft(false)"
                        prepend-icon="mdi-content-save-outline"
                    >{{ qt('q.save') }}</v-btn>
                    <v-btn
                        variant="flat" color="primary"
                        :loading="submitting" @click="submit"
                        prepend-icon="mdi-send-outline"
                    >{{ qt('q.send') }}</v-btn>
                    <span v-if="savedAt" class="text-caption text-medium-emphasis">{{ qt('q.saved') }}</span>
                </div>
            </v-container>
        </v-main>
    </v-app>
</template>
