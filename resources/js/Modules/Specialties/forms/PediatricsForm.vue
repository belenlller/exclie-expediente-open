<script setup>
import { computed } from 'vue';
import { useLocale } from '@/composables/useLocale';

const { tr, trEn } = useLocale();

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

// Age in months for percentile context
const ageMonths = computed(() => {
    if (!props.patient?.birth_date) return null;
    const diff = Date.now() - new Date(props.patient.birth_date).getTime();
    return Math.floor(diff / (30.44 * 24 * 60 * 60 * 1000));
});

const alimentacionOptions = [
    { title: tr('Lactancia materna exclusiva'), value: 'lactancia_materna_exclusiva' },
    { title: tr('Lactancia mixta'), value: 'lactancia_mixta' },
    { title: trEn('pediatria')('F\u00f3rmula'), value: 'formula' },
    { title: tr('Alimentaci\u00f3n complementaria'), value: 'complementaria' },
    { title: tr('Dieta familiar'), value: 'familiar' },
];

const fuenteOptions = [
    { title: tr('OMS'), value: 'OMS' },
    { title: 'CDC', value: 'CDC' },
];
</script>

<template>
    <div class="d-flex flex-column ga-4">
        <!-- Somatometr&iacute;a Pedi&aacute;trica -->
        <div>
            <div class="text-subtitle-2 font-weight-medium mb-3">
                <v-icon size="small" class="mr-1" color="teal">mdi-human-male-height</v-icon>
                Somatometr&iacute;a Pedi&aacute;trica
            </div>
            <v-chip v-if="ageMonths !== null" size="small" variant="tonal" color="primary" class="mb-3">
                Edad del paciente: {{ ageMonths }} meses
            </v-chip>
            <v-row dense>
                <v-col cols="6" sm="4">
                    <v-text-field
                        :model-value="get('somatometria_ped', 'perimetro_cefalico_cm', '')"
                        @update:model-value="update('somatometria_ped', 'perimetro_cefalico_cm', +$event)"
                        label="Per&iacute;metro cef&aacute;lico (cm)"
                        type="number"
                        step="0.1"
                        variant="outlined"
                        density="compact"
                        hide-details="auto"
                    />
                </v-col>
                <v-col cols="6" sm="4">
                    <v-text-field
                        :model-value="get('somatometria_ped', 'perimetro_toracico_cm', '')"
                        @update:model-value="update('somatometria_ped', 'perimetro_toracico_cm', +$event)"
                        label="Per&iacute;metro tor&aacute;cico (cm)"
                        type="number"
                        step="0.1"
                        variant="outlined"
                        density="compact"
                        hide-details="auto"
                    />
                </v-col>
                <v-col cols="6" sm="4">
                    <v-text-field
                        :model-value="get('somatometria_ped', 'perimetro_abdominal_cm', '')"
                        @update:model-value="update('somatometria_ped', 'perimetro_abdominal_cm', +$event)"
                        label="Per&iacute;metro abdominal (cm)"
                        type="number"
                        step="0.1"
                        variant="outlined"
                        density="compact"
                        hide-details="auto"
                    />
                </v-col>
                <v-col cols="6" sm="4">
                    <v-text-field
                        :model-value="get('somatometria_ped', 'talla_cm', '')"
                        @update:model-value="update('somatometria_ped', 'talla_cm', +$event)"
                        label="Talla (cm)"
                        type="number"
                        step="0.1"
                        variant="outlined"
                        density="compact"
                        hide-details="auto"
                    />
                </v-col>
                <v-col cols="6" sm="4">
                    <v-text-field
                        :model-value="get('somatometria_ped', 'peso_kg', '')"
                        @update:model-value="update('somatometria_ped', 'peso_kg', +$event)"
                        label="Peso (kg)"
                        type="number"
                        step="0.01"
                        variant="outlined"
                        density="compact"
                        hide-details="auto"
                    />
                </v-col>
                <v-col cols="6" sm="4">
                    <v-text-field
                        :model-value="get('somatometria_ped', 'edad_gestacional_semanas', '')"
                        @update:model-value="update('somatometria_ped', 'edad_gestacional_semanas', +$event)"
                        label="Edad gestacional (sem)"
                        type="number"
                        min="20"
                        max="44"
                        variant="outlined"
                        density="compact"
                        hide-details="auto"
                    />
                </v-col>
            </v-row>
        </div>

        <v-divider />

        <!-- Percentilas -->
        <div>
            <div class="text-subtitle-2 font-weight-medium mb-3">
                <v-icon size="small" class="mr-1" color="blue">mdi-chart-line</v-icon>
                Percentilas
            </div>
            <v-row dense>
                <v-col cols="6" sm="4" md>
                    <v-text-field
                        :model-value="get('percentiles', 'peso_edad', '')"
                        @update:model-value="update('percentiles', 'peso_edad', +$event)"
                        label="Peso/Edad"
                        type="number"
                        min="0"
                        max="100"
                        variant="outlined"
                        density="compact"
                        hide-details="auto"
                    />
                </v-col>
                <v-col cols="6" sm="4" md>
                    <v-text-field
                        :model-value="get('percentiles', 'talla_edad', '')"
                        @update:model-value="update('percentiles', 'talla_edad', +$event)"
                        label="Talla/Edad"
                        type="number"
                        min="0"
                        max="100"
                        variant="outlined"
                        density="compact"
                        hide-details="auto"
                    />
                </v-col>
                <v-col cols="6" sm="4" md>
                    <v-text-field
                        :model-value="get('percentiles', 'pc_edad', '')"
                        @update:model-value="update('percentiles', 'pc_edad', +$event)"
                        label="PC/Edad"
                        type="number"
                        min="0"
                        max="100"
                        variant="outlined"
                        density="compact"
                        hide-details="auto"
                    />
                </v-col>
                <v-col cols="6" sm="4" md>
                    <v-text-field
                        :model-value="get('percentiles', 'imc_edad', '')"
                        @update:model-value="update('percentiles', 'imc_edad', +$event)"
                        label="IMC/Edad"
                        type="number"
                        min="0"
                        max="100"
                        variant="outlined"
                        density="compact"
                        hide-details="auto"
                    />
                </v-col>
                <v-col cols="6" sm="4" md>
                    <v-select
                        :model-value="get('percentiles', 'fuente', 'OMS')"
                        @update:model-value="update('percentiles', 'fuente', $event)"
                        :items="fuenteOptions"
                        label="Fuente"
                        variant="outlined"
                        density="compact"
                        hide-details="auto"
                    />
                </v-col>
            </v-row>
        </div>

        <v-divider />

        <!-- Alimentaci&oacute;n -->
        <div>
            <div class="text-subtitle-2 font-weight-medium mb-3">
                <v-icon size="small" class="mr-1" color="orange">mdi-baby-bottle-outline</v-icon>
                Alimentaci&oacute;n
            </div>
            <v-row dense>
                <v-col cols="12" sm="4">
                    <v-select
                        :model-value="get('alimentacion', 'tipo', '')"
                        @update:model-value="update('alimentacion', 'tipo', $event)"
                        :items="alimentacionOptions"
                        label="Tipo"
                        variant="outlined"
                        density="compact"
                        hide-details="auto"
                        clearable
                    />
                </v-col>
                <v-col cols="12" sm="4">
                    <v-text-field
                        :model-value="get('alimentacion', 'inicio_complementaria', '')"
                        @update:model-value="update('alimentacion', 'inicio_complementaria', $event)"
                        label="Inicio complementaria"
                        type="date"
                        variant="outlined"
                        density="compact"
                        hide-details="auto"
                    />
                </v-col>
                <v-col cols="12" sm="4">
                    <v-text-field
                        :model-value="get('alimentacion', 'notas', '')"
                        @update:model-value="update('alimentacion', 'notas', $event)"
                        label="Notas alimentaci&oacute;n"
                        variant="outlined"
                        density="compact"
                        hide-details="auto"
                    />
                </v-col>
            </v-row>
        </div>

        <v-divider />

        <!-- Desarrollo Psicomotor -->
        <div>
            <div class="text-subtitle-2 font-weight-medium mb-3">
                <v-icon size="small" class="mr-1" color="green">mdi-run</v-icon>
                Desarrollo Psicomotor
            </div>
            <v-row dense>
                <v-col cols="6" sm="4">
                    <v-checkbox
                        :model-value="get('desarrollo_psicomotor', 'sostiene_cabeza', false)"
                        @update:model-value="update('desarrollo_psicomotor', 'sostiene_cabeza', $event)"
                        label="Sostiene cabeza"
                        density="compact"
                        hide-details
                        color="primary"
                    />
                </v-col>
                <v-col cols="6" sm="4">
                    <v-checkbox
                        :model-value="get('desarrollo_psicomotor', 'sedestacion', false)"
                        @update:model-value="update('desarrollo_psicomotor', 'sedestacion', $event)"
                        label="Sedestaci&oacute;n"
                        density="compact"
                        hide-details
                        color="primary"
                    />
                </v-col>
                <v-col cols="6" sm="4">
                    <v-checkbox
                        :model-value="get('desarrollo_psicomotor', 'bipedestacion', false)"
                        @update:model-value="update('desarrollo_psicomotor', 'bipedestacion', $event)"
                        label="Bipedestaci&oacute;n"
                        density="compact"
                        hide-details
                        color="primary"
                    />
                </v-col>
                <v-col cols="6" sm="4">
                    <v-checkbox
                        :model-value="get('desarrollo_psicomotor', 'deambulacion', false)"
                        @update:model-value="update('desarrollo_psicomotor', 'deambulacion', $event)"
                        label="Deambulaci&oacute;n"
                        density="compact"
                        hide-details
                        color="primary"
                    />
                </v-col>
                <v-col cols="6" sm="4">
                    <v-checkbox
                        :model-value="get('desarrollo_psicomotor', 'lenguaje_primeras_palabras', false)"
                        @update:model-value="update('desarrollo_psicomotor', 'lenguaje_primeras_palabras', $event)"
                        label="Primeras palabras"
                        density="compact"
                        hide-details
                        color="primary"
                    />
                </v-col>
            </v-row>
            <v-text-field
                :model-value="get('desarrollo_psicomotor', 'notas', '')"
                @update:model-value="update('desarrollo_psicomotor', 'notas', $event)"
                label="Notas desarrollo"
                variant="outlined"
                density="compact"
                hide-details="auto"
                class="mt-3"
            />
        </div>

        <v-divider />

        <!-- Notas pedi&aacute;tricas -->
        <v-textarea
            :model-value="data.notas_peds ?? ''"
            @update:model-value="data = { ...data, notas_peds: $event }"
            label="Notas pedi&aacute;tricas adicionales"
            variant="outlined"
            density="compact"
            hide-details="auto"
            rows="2"
            auto-grow
        />
    </div>
</template>
