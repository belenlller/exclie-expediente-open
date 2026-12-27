<script setup>
import { computed } from 'vue';
import { useLocale } from '@/composables/useLocale';

const { tr, trEn } = useLocale();

const props = defineProps({
    modelValue: { type: Object, default: () => ({}) },
    patient: { type: Object, default: null },
    specialtyData: { type: Object, default: () => ({}) },
});
const emit = defineEmits(['update:modelValue']);

const vdata = computed({
    get: () => props.modelValue ?? {},
    set: (v) => emit('update:modelValue', v),
});

function update(section, key, value) {
    const current = { ...vdata.value };
    current[section] = { ...(current[section] ?? {}), [key]: value };
    vdata.value = current;
}

function get(section, key, fallback = null) {
    return vdata.value?.[section]?.[key] ?? fallback;
}

const placentaOptions = [
    { title: trEn('placenta')('Anterior'), value: 'anterior' },
    { title: trEn('placenta')('Posterior'), value: 'posterior' },
    { title: trEn('placenta')('Fúndica'), value: 'fundica' },
    { title: trEn('placenta')('Previa total'), value: 'previa_total' },
    { title: trEn('placenta')('Previa parcial'), value: 'previa_parcial' },
    { title: trEn('placenta')('Previa marginal'), value: 'previa_marginal' },
    { title: trEn('placenta')('Lateral derecha'), value: 'lateral_der' },
    { title: trEn('placenta')('Lateral izquierda'), value: 'lateral_izq' },
    { title: trEn('placenta')('De inserción baja'), value: 'insercion_baja' },
];

const sexoFetalOptions = [
    { title: tr('Femenino'), value: 'Femenino' },
    { title: tr('Masculino'), value: 'Masculino' },
    { title: tr('No determinado'), value: 'No determinado' },
];
</script>

<template>
    <div class="d-flex flex-column ga-4">
        <!-- Datos Ecográficos -->
        <div>
            <div class="text-subtitle-2 font-weight-medium mb-3">
                <v-icon size="small" class="mr-1" color="purple">mdi-ultrasound</v-icon>
                Datos Ecográficos
            </div>
            <v-row dense>
                <v-col cols="6" sm="3">
                    <v-text-field
                        :model-value="get('eco_datos', 'fecha_eco', '')"
                        @update:model-value="update('eco_datos', 'fecha_eco', $event)"
                        label="Fecha eco"
                        type="date"
                        variant="outlined"
                        density="compact"
                        hide-details="auto"
                    />
                </v-col>
                <v-col cols="6" sm="3">
                    <v-text-field
                        :model-value="get('eco_datos', 'dbp', '')"
                        @update:model-value="update('eco_datos', 'dbp', +$event)"
                        label="DBP (mm)"
                        type="number"
                        step="0.1"
                        variant="outlined"
                        density="compact"
                        hide-details="auto"
                    />
                </v-col>
                <v-col cols="6" sm="3">
                    <v-text-field
                        :model-value="get('eco_datos', 'lf', '')"
                        @update:model-value="update('eco_datos', 'lf', +$event)"
                        label="LF (mm)"
                        type="number"
                        step="0.1"
                        variant="outlined"
                        density="compact"
                        hide-details="auto"
                    />
                </v-col>
                <v-col cols="6" sm="3">
                    <v-text-field
                        :model-value="get('eco_datos', 'ca', '')"
                        @update:model-value="update('eco_datos', 'ca', +$event)"
                        label="CA (mm)"
                        type="number"
                        step="0.1"
                        variant="outlined"
                        density="compact"
                        hide-details="auto"
                    />
                </v-col>
            </v-row>
            <v-row dense class="mt-1">
                <v-col cols="6" sm="3">
                    <v-text-field
                        :model-value="get('eco_datos', 'peso_estimado_g', '')"
                        @update:model-value="update('eco_datos', 'peso_estimado_g', +$event)"
                        label="Peso estimado (g)"
                        type="number"
                        variant="outlined"
                        density="compact"
                        hide-details="auto"
                    />
                </v-col>
                <v-col cols="6" sm="3">
                    <v-text-field
                        :model-value="get('eco_datos', 'ila', '')"
                        @update:model-value="update('eco_datos', 'ila', +$event)"
                        label="ILA (cm)"
                        type="number"
                        step="0.1"
                        variant="outlined"
                        density="compact"
                        hide-details="auto"
                    />
                </v-col>
                <v-col cols="6" sm="3">
                    <v-select
                        :model-value="get('eco_datos', 'placenta', '')"
                        @update:model-value="update('eco_datos', 'placenta', $event)"
                        :items="placentaOptions"
                        label="Placenta"
                        variant="outlined"
                        density="compact"
                        hide-details="auto"
                        clearable
                    />
                </v-col>
                <v-col cols="6" sm="3">
                    <v-select
                        :model-value="get('eco_datos', 'sexo_fetal', '')"
                        @update:model-value="update('eco_datos', 'sexo_fetal', $event)"
                        :items="sexoFetalOptions"
                        label="Sexo fetal"
                        variant="outlined"
                        density="compact"
                        hide-details="auto"
                        clearable
                    />
                </v-col>
            </v-row>
            <v-row dense class="mt-1">
                <v-col cols="12">
                    <v-text-field
                        :model-value="get('eco_datos', 'notas_eco', '')"
                        @update:model-value="update('eco_datos', 'notas_eco', $event)"
                        label="Notas eco"
                        variant="outlined"
                        density="compact"
                        hide-details="auto"
                    />
                </v-col>
            </v-row>
        </div>

        <v-divider />

        <!-- Partograma simplificado -->
        <div>
            <div class="text-subtitle-2 font-weight-medium mb-2">
                <v-icon size="small" class="mr-1" color="teal">mdi-chart-timeline-variant</v-icon>
                Registro Partográfico
            </div>
            <div class="text-caption text-medium-emphasis mb-3">
                Registra evolución del trabajo de parto (dilatación, descenso, FCF).
                En fases futuras se implementará gráfica interactiva.
            </div>
            <v-textarea
                :model-value="get('partograma', 'notas', '')"
                @update:model-value="update('partograma', 'notas', $event)"
                label="Datos partográficos"
                variant="outlined"
                density="compact"
                hide-details="auto"
                rows="4"
                auto-grow
                placeholder="Hora | Dilatación (cm) | Descenso | FC Fetal&#10;08:00 | 4 | -2 | 140&#10;09:00 | 5 | -1 | 138"
            />
        </div>
    </div>
</template>
