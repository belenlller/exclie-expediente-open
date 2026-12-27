<script setup>
import { ref, computed } from 'vue';
import axios from 'axios';
import { useBlockModel } from './useBlockModel.js';
import { useLocale } from '@/composables/useLocale';

const { tr } = useLocale();

const props = defineProps({
    modelValue:    { type: Object, default: () => ({}) },
    antropometria: { type: Object, default: () => ({}) },
    laboratorios:  { type: Object, default: () => ({}) },
    antecedentes:  { type: Object, default: () => ({}) },
    tamizSintomas: { type: Object, default: () => ({}) },
});
const emit = defineEmits(['update:modelValue']);
const { get, set, getDeep, setDeep } = useBlockModel(props, emit);

const fenotipos = [
    { key: 'adiposidad_central',       label: 'Adiposidad central/visceral',         color: 'red-lighten-2', hint: 'cintura/RCC/grasa visceral alta' },
    { key: 'disglucemia_ir',           label: 'Disglucemia/IR',                      color: 'orange',        hint: 'IFG/A1c alta, acantosis, SOP' },
    { key: 'dislipidemia_aterogenica', label: 'Dislipidemia aterogénica',            color: 'amber',         hint: 'TG↑, HDL↓, ApoB↑' },
    { key: 'hipertensivo_retencion',   label: 'Hipertensivo/retención',              color: 'blue',          hint: 'HAS, edema' },
    { key: 'hepatico_masld',           label: 'Hepático MASLD',                      color: 'brown',         hint: 'FIB-4/USG/elastografía sospecha' },
    { key: 'sueno_apetito',            label: 'Sueño-apetito',                       color: 'indigo',        hint: 'ronquido, apneas, somnolencia' },
    { key: 'sarcopenia_baja_aptitud',  label: 'Sarcopenia/baja aptitud',             color: 'grey',          hint: 'SARC-F, fuerza, limitación OA' },
    { key: 'neuroconductual',          label: 'Neuroconductual',                     color: 'purple',        hint: 'atracón, impulsividad, TDAH, estrés' },
    { key: 'iatrogenico_endocrino',    label: 'Iatrogénico/endocrino secundario',    color: 'teal',          hint: 'esteroides, Cushing/tiroides' },
];

const colorByKey = computed(() => Object.fromEntries(fenotipos.map(f => [f.key, f.color])));
const labelByKey = computed(() => Object.fromEntries(fenotipos.map(f => [f.key, f.label])));

const loading = ref(false);
const suggestion = ref(null); // { fenotipos: [...], dominante, razonamiento }
const errorSnackbar = ref(false);
const errorMsg = ref('');

function isAiSuggested(key) {
    return !!getDeep('_ai_suggested', key, false);
}

function clearAiSuggestedFlag(key) {
    const current = { ...(get('_ai_suggested') ?? {}) };
    if (current[key]) {
        delete current[key];
        set('_ai_suggested', current);
    }
}

function onCheckboxChange(key, value) {
    setDeep('fenotipos', key, !!value);
    // Si el médico cambia manualmente, retiramos el badge "Sugerido por IA"
    if (!value) {
        clearAiSuggestedFlag(key);
    }
}

async function suggestWithAi() {
    loading.value = true;
    suggestion.value = null;
    try {
        const { data } = await axios.post('/v2/ai/phenotype-suggestion', {
            antropometria: props.antropometria ?? {},
            laboratorios:  props.laboratorios  ?? {},
            antecedentes:  props.antecedentes  ?? {},
            tamiz_sintomas: props.tamizSintomas ?? {},
        });
        suggestion.value = data;
    } catch (e) {
        errorMsg.value = 'No se pudo obtener sugerencia. Seleccione manualmente.';
        errorSnackbar.value = true;
    } finally {
        loading.value = false;
    }
}

function applySuggestion() {
    if (!suggestion.value) return;
    const aiSuggested = { ...(get('_ai_suggested') ?? {}) };

    for (const key of suggestion.value.fenotipos ?? []) {
        setDeep('fenotipos', key, true);
        aiSuggested[key] = true;
    }
    set('_ai_suggested', aiSuggested);

    if (suggestion.value.dominante) {
        const labelDominante = labelByKey.value[suggestion.value.dominante] ?? suggestion.value.dominante;
        const razonamiento = suggestion.value.razonamiento ?? '';
        const texto = razonamiento
            ? `${labelDominante}. ${razonamiento}`
            : labelDominante;
        set('fenotipo_dominante', texto);
    }

    suggestion.value = null;
}

function dismissSuggestion() {
    suggestion.value = null;
}
</script>

<template>
    <div class="d-flex flex-column ga-4">
        <v-card variant="outlined" class="pa-3">
            <div class="d-flex align-center justify-space-between mb-3 flex-wrap ga-2">
                <div class="text-caption font-weight-bold">
                    Fenotipo de obesidad (combinable)
                </div>
                <v-btn
                    color="primary"
                    variant="outlined"
                    size="small"
                    prepend-icon="mdi-robot"
                    :loading="loading"
                    @click="suggestWithAi"
                >
                    Sugerir fenotipo con IA
                </v-btn>
            </div>

            <v-row dense>
                <v-col v-for="f in fenotipos" :key="f.key" cols="12" sm="6" md="4">
                    <div class="d-flex align-center ga-2">
                        <v-chip :color="f.color" size="small" variant="flat" class="flex-shrink-0">
                            <v-icon size="x-small" start>mdi-tag</v-icon>
                        </v-chip>
                        <div class="flex-grow-1">
                            <v-checkbox
                                :model-value="!!getDeep('fenotipos', f.key, false)"
                                @update:model-value="(v) => onCheckboxChange(f.key, v)"
                                :label="tr(f.label)"
                                :hint="tr(f.hint)"
                                persistent-hint
                                density="compact"
                                hide-details="auto"
                                color="primary"
                            />
                            <v-chip
                                v-if="isAiSuggested(f.key)"
                                size="x-small"
                                color="primary"
                                variant="tonal"
                                class="mt-1"
                            >
                                <v-icon size="x-small" start>mdi-robot-outline</v-icon>
                                Sugerido por IA
                            </v-chip>
                        </div>
                    </div>
                </v-col>
            </v-row>

            <v-textarea
                :model-value="get('fenotipo_dominante', '')"
                @update:model-value="set('fenotipo_dominante', $event)"
                label="Fenotipo dominante (texto libre)"
                variant="outlined"
                density="compact"
                rows="2"
                auto-grow
                hide-details="auto"
                class="mt-4"
            />
        </v-card>

        <v-card
            v-if="suggestion"
            variant="tonal"
            color="primary"
            class="pa-3"
        >
            <div class="d-flex align-center ga-2 mb-2">
                <v-icon>mdi-robot</v-icon>
                <div class="text-subtitle-2 font-weight-bold">Sugerencia IA</div>
            </div>

            <div class="d-flex flex-wrap ga-2 mb-3">
                <v-chip
                    v-for="key in suggestion.fenotipos"
                    :key="key"
                    :color="colorByKey[key] || 'primary'"
                    size="small"
                    variant="flat"
                >
                    <v-icon
                        v-if="key === suggestion.dominante"
                        size="x-small"
                        start
                    >mdi-star</v-icon>
                    {{ tr(labelByKey[key] || key) }}
                </v-chip>
            </div>

            <div v-if="suggestion.razonamiento" class="text-body-2 mb-3">
                {{ suggestion.razonamiento }}
            </div>

            <div class="d-flex ga-2 flex-wrap">
                <v-btn
                    color="primary"
                    variant="flat"
                    size="small"
                    prepend-icon="mdi-check"
                    @click="applySuggestion"
                >
                    Aplicar sugerencia
                </v-btn>
                <v-btn
                    variant="text"
                    size="small"
                    prepend-icon="mdi-close"
                    @click="dismissSuggestion"
                >
                    Descartar
                </v-btn>
            </div>
        </v-card>

        <v-snackbar
            v-model="errorSnackbar"
            color="error"
            :timeout="4000"
            location="top"
        >
            {{ errorMsg }}
        </v-snackbar>
    </div>
</template>
