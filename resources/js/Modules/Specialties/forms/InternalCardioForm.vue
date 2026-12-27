<script setup>
import { computed, ref } from 'vue';
import { useLocale } from '@/composables/useLocale';

const { tr } = useLocale();

const props = defineProps({
    modelValue: { type: Object, default: () => ({}) },
    patient: { type: Object, default: null },
});
const emit = defineEmits(['update:modelValue']);

const data = computed({
    get: () => props.modelValue ?? {},
    set: (v) => emit('update:modelValue', v),
});

function update(section, key, value) {
    const current = { ...data.value };
    current[section] = { ...(current[section] ?? {}), [key]: value };
    data.value = current;
}

function get(section, key, fallback = null) {
    return data.value?.[section]?.[key] ?? fallback;
}

// Medicaci&oacute;n cr&oacute;nica management
const medicaciones = computed(() => data.value?.medicacion_cronica ?? []);

function addMedicacion() {
    const current = [...medicaciones.value, { farmaco: '', dosis: '', frecuencia: '' }];
    data.value = { ...data.value, medicacion_cronica: current };
}

function removeMedicacion(index) {
    const current = [...medicaciones.value];
    current.splice(index, 1);
    data.value = { ...data.value, medicacion_cronica: current };
}

function updateMedicacion(index, field, value) {
    const current = [...medicaciones.value];
    current[index] = { ...current[index], [field]: value };
    data.value = { ...data.value, medicacion_cronica: current };
}

const riesgoOptions = [
    { title: tr('Bajo (<10%)'), value: 'bajo' },
    { title: tr('Moderado (10-20%)'), value: 'moderado' },
    { title: tr('Alto (>20%)'), value: 'alto' },
];

const nyhaOptions = [
    { title: tr('I - Sin limitaci\u00f3n'), value: 'I' },
    { title: tr('II - Limitaci\u00f3n leve'), value: 'II' },
    { title: tr('III - Limitaci\u00f3n marcada'), value: 'III' },
    { title: tr('IV - S\u00edntomas en reposo'), value: 'IV' },
];
</script>

<template>
    <div class="d-flex flex-column ga-4">
        <!-- Factores de Riesgo Cardiovascular -->
        <div>
            <div class="text-subtitle-2 font-weight-medium mb-3">
                <v-icon size="small" class="mr-1" color="red">mdi-heart-pulse</v-icon>
                Factores de Riesgo Cardiovascular
            </div>
            <v-row dense>
                <v-col cols="6" sm="3">
                    <v-checkbox
                        :model-value="get('factores_riesgo_cv', 'tabaquismo', false)"
                        @update:model-value="update('factores_riesgo_cv', 'tabaquismo', $event)"
                        label="Tabaquismo"
                        density="compact"
                        hide-details
                        color="primary"
                    />
                </v-col>
                <v-col cols="6" sm="3">
                    <v-checkbox
                        :model-value="get('factores_riesgo_cv', 'diabetes', false)"
                        @update:model-value="update('factores_riesgo_cv', 'diabetes', $event)"
                        label="Diabetes"
                        density="compact"
                        hide-details
                        color="primary"
                    />
                </v-col>
                <v-col cols="6" sm="3">
                    <v-checkbox
                        :model-value="get('factores_riesgo_cv', 'hipertension', false)"
                        @update:model-value="update('factores_riesgo_cv', 'hipertension', $event)"
                        label="Hipertensi&oacute;n"
                        density="compact"
                        hide-details
                        color="primary"
                    />
                </v-col>
                <v-col cols="6" sm="3">
                    <v-checkbox
                        :model-value="get('factores_riesgo_cv', 'dislipidemia', false)"
                        @update:model-value="update('factores_riesgo_cv', 'dislipidemia', $event)"
                        label="Dislipidemia"
                        density="compact"
                        hide-details
                        color="primary"
                    />
                </v-col>
                <v-col cols="6" sm="3">
                    <v-checkbox
                        :model-value="get('factores_riesgo_cv', 'obesidad', false)"
                        @update:model-value="update('factores_riesgo_cv', 'obesidad', $event)"
                        label="Obesidad"
                        density="compact"
                        hide-details
                        color="primary"
                    />
                </v-col>
                <v-col cols="6" sm="3">
                    <v-checkbox
                        :model-value="get('factores_riesgo_cv', 'sedentarismo', false)"
                        @update:model-value="update('factores_riesgo_cv', 'sedentarismo', $event)"
                        label="Sedentarismo"
                        density="compact"
                        hide-details
                        color="primary"
                    />
                </v-col>
                <v-col cols="6" sm="3">
                    <v-checkbox
                        :model-value="get('factores_riesgo_cv', 'antecedentes_familiares_cv', false)"
                        @update:model-value="update('factores_riesgo_cv', 'antecedentes_familiares_cv', $event)"
                        label="Antec. familiares CV"
                        density="compact"
                        hide-details
                        color="primary"
                    />
                </v-col>
            </v-row>
            <v-row dense class="mt-2">
                <v-col cols="12" sm="6">
                    <v-text-field
                        :model-value="get('factores_riesgo_cv', 'puntuacion_framingham', '')"
                        @update:model-value="update('factores_riesgo_cv', 'puntuacion_framingham', +$event)"
                        label="Puntuaci&oacute;n Framingham"
                        type="number"
                        min="0"
                        max="100"
                        variant="outlined"
                        density="compact"
                        hide-details="auto"
                    />
                </v-col>
                <v-col cols="12" sm="6">
                    <v-select
                        :model-value="get('factores_riesgo_cv', 'riesgo_nivel', '')"
                        @update:model-value="update('factores_riesgo_cv', 'riesgo_nivel', $event)"
                        :items="riesgoOptions"
                        label="Nivel de riesgo"
                        variant="outlined"
                        density="compact"
                        hide-details="auto"
                        clearable
                    />
                </v-col>
            </v-row>
        </div>

        <v-divider />

        <!-- Perfil Lip&iacute;dico -->
        <div>
            <div class="text-subtitle-2 font-weight-medium mb-3">
                <v-icon size="small" class="mr-1" color="teal">mdi-test-tube</v-icon>
                Perfil Lip&iacute;dico
            </div>
            <v-row dense>
                <v-col cols="6" sm="4" md>
                    <v-text-field
                        :model-value="get('perfil_lipidico', 'colesterol_total', '')"
                        @update:model-value="update('perfil_lipidico', 'colesterol_total', +$event)"
                        label="Colesterol total"
                        type="number"
                        variant="outlined"
                        density="compact"
                        hide-details="auto"
                    />
                </v-col>
                <v-col cols="6" sm="4" md>
                    <v-text-field
                        :model-value="get('perfil_lipidico', 'hdl', '')"
                        @update:model-value="update('perfil_lipidico', 'hdl', +$event)"
                        label="HDL"
                        type="number"
                        variant="outlined"
                        density="compact"
                        hide-details="auto"
                    />
                </v-col>
                <v-col cols="6" sm="4" md>
                    <v-text-field
                        :model-value="get('perfil_lipidico', 'ldl', '')"
                        @update:model-value="update('perfil_lipidico', 'ldl', +$event)"
                        label="LDL"
                        type="number"
                        variant="outlined"
                        density="compact"
                        hide-details="auto"
                    />
                </v-col>
                <v-col cols="6" sm="4" md>
                    <v-text-field
                        :model-value="get('perfil_lipidico', 'trigliceridos', '')"
                        @update:model-value="update('perfil_lipidico', 'trigliceridos', +$event)"
                        label="Triglic&eacute;ridos"
                        type="number"
                        variant="outlined"
                        density="compact"
                        hide-details="auto"
                    />
                </v-col>
                <v-col cols="6" sm="4" md>
                    <v-text-field
                        :model-value="get('perfil_lipidico', 'fecha_muestra', '')"
                        @update:model-value="update('perfil_lipidico', 'fecha_muestra', $event)"
                        label="Fecha muestra"
                        type="date"
                        variant="outlined"
                        density="compact"
                        hide-details="auto"
                    />
                </v-col>
            </v-row>
        </div>

        <v-divider />

        <!-- Clasificaci&oacute;n NYHA -->
        <div>
            <v-select
                :model-value="data.clasificacion_nyha ?? ''"
                @update:model-value="data = { ...data, clasificacion_nyha: $event }"
                :items="nyhaOptions"
                label="Clasificaci&oacute;n NYHA"
                variant="outlined"
                density="compact"
                hide-details="auto"
                clearable
                style="max-width: 400px;"
            />
        </div>

        <v-divider />

        <!-- Medicaci&oacute;n Cr&oacute;nica -->
        <div>
            <div class="text-subtitle-2 font-weight-medium mb-3">
                <v-icon size="small" class="mr-1" color="blue">mdi-pill</v-icon>
                Medicaci&oacute;n Cr&oacute;nica
            </div>
            <div v-for="(med, i) in medicaciones" :key="i" class="mb-2">
                <v-row dense align="center">
                    <v-col cols="12" sm="4">
                        <v-text-field
                            :model-value="med.farmaco"
                            @update:model-value="updateMedicacion(i, 'farmaco', $event)"
                            label="F&aacute;rmaco"
                            variant="outlined"
                            density="compact"
                            hide-details
                        />
                    </v-col>
                    <v-col cols="12" sm="3">
                        <v-text-field
                            :model-value="med.dosis"
                            @update:model-value="updateMedicacion(i, 'dosis', $event)"
                            label="Dosis"
                            variant="outlined"
                            density="compact"
                            hide-details
                        />
                    </v-col>
                    <v-col cols="12" sm="3">
                        <v-text-field
                            :model-value="med.frecuencia"
                            @update:model-value="updateMedicacion(i, 'frecuencia', $event)"
                            label="Frecuencia"
                            variant="outlined"
                            density="compact"
                            hide-details
                        />
                    </v-col>
                    <v-col cols="12" sm="2" class="d-flex justify-end">
                        <v-btn
                            icon="mdi-close"
                            variant="text"
                            color="error"
                            size="small"
                            @click="removeMedicacion(i)"
                        />
                    </v-col>
                </v-row>
            </div>
            <v-btn
                variant="text"
                color="primary"
                prepend-icon="mdi-plus"
                size="small"
                @click="addMedicacion"
            >
                Agregar medicamento
            </v-btn>
        </div>

        <v-divider />

        <!-- Notas cardiologicas -->
        <v-textarea
            :model-value="data.notas_cardio ?? ''"
            @update:model-value="data = { ...data, notas_cardio: $event }"
            label="Notas cardiol&oacute;gicas"
            variant="outlined"
            density="compact"
            hide-details="auto"
            rows="2"
            auto-grow
        />
    </div>
</template>
