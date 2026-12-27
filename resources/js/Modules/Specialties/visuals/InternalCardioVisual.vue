<script setup>
import { computed } from 'vue';
import { useLocale } from '@/composables/useLocale';

const { tr } = useLocale();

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

// Tendencia SV
const historial = computed(() => vdata.value?.tendencia_sv?.historial ?? []);

function addEntry() {
    const entries = [...historial.value, { fecha: new Date().toISOString().slice(0, 10), ta_s: null, ta_d: null, fc: null, peso: null }];
    vdata.value = { ...vdata.value, tendencia_sv: { ...(vdata.value?.tendencia_sv ?? {}), historial: entries } };
}

function removeEntry(index) {
    const entries = [...historial.value];
    entries.splice(index, 1);
    vdata.value = { ...vdata.value, tendencia_sv: { ...(vdata.value?.tendencia_sv ?? {}), historial: entries } };
}

function updateEntry(index, field, value) {
    const entries = [...historial.value];
    entries[index] = { ...entries[index], [field]: value };
    vdata.value = { ...vdata.value, tendencia_sv: { ...(vdata.value?.tendencia_sv ?? {}), historial: entries } };
}

const svHeaders = [
    { title: tr('Fecha'), key: 'fecha', sortable: false },
    { title: tr('TA Sist.'), key: 'ta_s', sortable: false },
    { title: tr('TA Diast.'), key: 'ta_d', sortable: false },
    { title: tr('FC'), key: 'fc', sortable: false },
    { title: tr('Peso (kg)'), key: 'peso', sortable: false },
    { title: '', key: 'actions', sortable: false, align: 'center', width: 60 },
];

const ritmoOptions = [
    { title: tr('Sinusal'), value: 'sinusal' },
    { title: tr('Fibrilaci\u00f3n auricular'), value: 'fa' },
    { title: tr('Flutter auricular'), value: 'flutter' },
    { title: tr('Taquicardia SV'), value: 'taquicardia_sv' },
    { title: tr('Bradicardia sinusal'), value: 'bradicardia_sinusal' },
    { title: tr('Otro'), value: 'otro' },
];

const ejeOptions = [
    { title: tr('Normal'), value: 'normal' },
    { title: tr('Desviado izquierda'), value: 'desviado_izquierda' },
    { title: tr('Desviado derecha'), value: 'desviado_derecha' },
];
</script>

<template>
    <div class="d-flex flex-column ga-4">
        <!-- Tendencia Signos Vitales -->
        <div>
            <div class="text-subtitle-2 font-weight-medium mb-2">
                <v-icon size="small" class="mr-1" color="blue">mdi-chart-line</v-icon>
                Tendencia de Signos Vitales
            </div>
            <div class="text-caption text-medium-emphasis mb-3">
                Registra valores hist&oacute;ricos para seguimiento longitudinal.
                Las gr&aacute;ficas de tendencia se implementar&aacute;n en fase posterior.
            </div>

            <v-data-table
                v-if="historial.length > 0"
                :headers="svHeaders"
                :items="historial"
                density="compact"
                hide-default-footer
                disable-sort
            >
                <template v-slot:item.fecha="{ item, index }">
                    <v-text-field
                        :model-value="item.fecha"
                        @update:model-value="updateEntry(index, 'fecha', $event)"
                        type="date"
                        variant="plain"
                        density="compact"
                        hide-details
                        style="max-width: 150px;"
                    />
                </template>
                <template v-slot:item.ta_s="{ item, index }">
                    <v-text-field
                        :model-value="item.ta_s"
                        @update:model-value="updateEntry(index, 'ta_s', +$event)"
                        type="number"
                        variant="plain"
                        density="compact"
                        hide-details
                        style="max-width: 80px;"
                    />
                </template>
                <template v-slot:item.ta_d="{ item, index }">
                    <v-text-field
                        :model-value="item.ta_d"
                        @update:model-value="updateEntry(index, 'ta_d', +$event)"
                        type="number"
                        variant="plain"
                        density="compact"
                        hide-details
                        style="max-width: 80px;"
                    />
                </template>
                <template v-slot:item.fc="{ item, index }">
                    <v-text-field
                        :model-value="item.fc"
                        @update:model-value="updateEntry(index, 'fc', +$event)"
                        type="number"
                        variant="plain"
                        density="compact"
                        hide-details
                        style="max-width: 80px;"
                    />
                </template>
                <template v-slot:item.peso="{ item, index }">
                    <v-text-field
                        :model-value="item.peso"
                        @update:model-value="updateEntry(index, 'peso', +$event)"
                        type="number"
                        step="0.1"
                        variant="plain"
                        density="compact"
                        hide-details
                        style="max-width: 90px;"
                    />
                </template>
                <template v-slot:item.actions="{ index }">
                    <v-btn icon="mdi-close" variant="text" color="error" size="x-small" @click="removeEntry(index)" />
                </template>
            </v-data-table>

            <v-btn variant="text" color="primary" prepend-icon="mdi-plus" size="small" @click="addEntry" class="mt-2">
                Agregar registro
            </v-btn>
        </div>

        <v-divider />

        <!-- ECG Notas -->
        <div>
            <div class="text-subtitle-2 font-weight-medium mb-3">
                <v-icon size="small" class="mr-1" color="red">mdi-heart-pulse</v-icon>
                Notas ECG
            </div>
            <v-row dense>
                <v-col cols="6" sm="3">
                    <v-select
                        :model-value="get('ecg_notas', 'ritmo', '')"
                        @update:model-value="update('ecg_notas', 'ritmo', $event)"
                        :items="ritmoOptions"
                        label="Ritmo"
                        variant="outlined"
                        density="compact"
                        hide-details="auto"
                        clearable
                    />
                </v-col>
                <v-col cols="6" sm="3">
                    <v-text-field
                        :model-value="get('ecg_notas', 'frecuencia', '')"
                        @update:model-value="update('ecg_notas', 'frecuencia', +$event)"
                        label="Frecuencia"
                        type="number"
                        variant="outlined"
                        density="compact"
                        hide-details="auto"
                    />
                </v-col>
                <v-col cols="6" sm="3">
                    <v-select
                        :model-value="get('ecg_notas', 'eje', '')"
                        @update:model-value="update('ecg_notas', 'eje', $event)"
                        :items="ejeOptions"
                        label="Eje"
                        variant="outlined"
                        density="compact"
                        hide-details="auto"
                        clearable
                    />
                </v-col>
                <v-col cols="6" sm="3">
                    <v-text-field
                        :model-value="get('ecg_notas', 'fecha_ecg', '')"
                        @update:model-value="update('ecg_notas', 'fecha_ecg', $event)"
                        label="Fecha ECG"
                        type="date"
                        variant="outlined"
                        density="compact"
                        hide-details="auto"
                    />
                </v-col>
            </v-row>
            <v-row dense class="mt-1">
                <v-col cols="4">
                    <v-text-field :model-value="get('ecg_notas', 'pr_ms', '')" @update:model-value="update('ecg_notas', 'pr_ms', +$event)" label="PR (ms)" type="number" variant="outlined" density="compact" hide-details="auto" />
                </v-col>
                <v-col cols="4">
                    <v-text-field :model-value="get('ecg_notas', 'qrs_ms', '')" @update:model-value="update('ecg_notas', 'qrs_ms', +$event)" label="QRS (ms)" type="number" variant="outlined" density="compact" hide-details="auto" />
                </v-col>
                <v-col cols="4">
                    <v-text-field :model-value="get('ecg_notas', 'qt_ms', '')" @update:model-value="update('ecg_notas', 'qt_ms', +$event)" label="QT (ms)" type="number" variant="outlined" density="compact" hide-details="auto" />
                </v-col>
            </v-row>
            <v-textarea
                :model-value="get('ecg_notas', 'hallazgos', '')"
                @update:model-value="update('ecg_notas', 'hallazgos', $event)"
                label="Hallazgos"
                variant="outlined"
                density="compact"
                hide-details="auto"
                rows="2"
                auto-grow
                class="mt-2"
            />
        </div>
    </div>
</template>
