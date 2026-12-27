<script setup>
import { computed } from 'vue';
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

// Rangos de movilidad
const rangos = computed(() => data.value?.rango_movilidad ?? []);

function addRango() {
    const current = [...rangos.value, { articulacion: '', flexion: null, extension: null, normal_flexion: null, normal_extension: null }];
    data.value = { ...data.value, rango_movilidad: current };
}

function removeRango(index) {
    const current = [...rangos.value];
    current.splice(index, 1);
    data.value = { ...data.value, rango_movilidad: current };
}

function updateRango(index, field, value) {
    const current = [...rangos.value];
    current[index] = { ...current[index], [field]: value };
    data.value = { ...data.value, rango_movilidad: current };
}

const tipoLesionOptions = [
    { title: tr('Fractura'), value: 'fractura' },
    { title: tr('Luxaci\u00f3n'), value: 'luxacion' },
    { title: tr('Esguince'), value: 'esguince' },
    { title: tr('Contusi\u00f3n'), value: 'contusion' },
    { title: tr('Tendinitis'), value: 'tendinitis' },
    { title: tr('Desgarro muscular'), value: 'desgarro_muscular' },
    { title: tr('Lesi\u00f3n ligamentaria'), value: 'lesion_ligamentaria' },
    { title: tr('Hernia discal'), value: 'hernia_discal' },
    { title: tr('Otro'), value: 'otro' },
];

const regiones = [
    'Cr\u00e1neo', 'Columna cervical', 'Columna tor\u00e1cica', 'Columna lumbar', 'Columna sacra',
    'Hombro derecho', 'Hombro izquierdo', 'Brazo derecho', 'Brazo izquierdo',
    'Codo derecho', 'Codo izquierdo', 'Antebrazo derecho', 'Antebrazo izquierdo',
    'Mu\u00f1eca derecha', 'Mu\u00f1eca izquierda', 'Mano derecha', 'Mano izquierda',
    'Cadera derecha', 'Cadera izquierda', 'F\u00e9mur derecho', 'F\u00e9mur izquierdo',
    'Rodilla derecha', 'Rodilla izquierda', 'Pierna derecha', 'Pierna izquierda',
    'Tobillo derecho', 'Tobillo izquierdo', 'Pie derecho', 'Pie izquierdo',
    'Pelvis', 'T\u00f3rax', 'Costillas',
];

const lateralidadOptions = [
    { title: tr('Derecho'), value: 'derecho' },
    { title: tr('Izquierdo'), value: 'izquierdo' },
    { title: tr('Bilateral'), value: 'bilateral' },
    { title: tr('N/A'), value: 'na' },
];

const mecanismoOptions = [
    { title: tr('Ca\u00edda de altura'), value: 'caida_altura' },
    { title: tr('Ca\u00edda de propia altura'), value: 'caida_propia_altura' },
    { title: tr('Accidente vehicular'), value: 'accidente_vehicular' },
    { title: tr('Trauma directo'), value: 'trauma_directo' },
    { title: tr('Torsi\u00f3n'), value: 'torsion' },
    { title: tr('Sobreuso'), value: 'sobreuso' },
    { title: tr('Deportivo'), value: 'deportivo' },
    { title: tr('Otro'), value: 'otro' },
];

const planTratamientoOptions = [
    { title: tr('Conservador'), value: 'conservador' },
    { title: tr('Quir\u00fargico'), value: 'quirurgico' },
    { title: tr('Rehabilitaci\u00f3n'), value: 'rehabilitacion' },
    { title: tr('Mixto'), value: 'mixto' },
];

const clasificacionSistemaOptions = [
    { title: 'AO', value: 'AO' },
    { title: 'Neer', value: 'Neer' },
    { title: 'Garden', value: 'Garden' },
    { title: 'Salter-Harris', value: 'Salter-Harris' },
    { title: tr('Otro'), value: 'Otro' },
];

// EVA color helper
function evaColor(val) {
    if (val <= 3) return 'success';
    if (val <= 6) return 'warning';
    return 'error';
}
</script>

<template>
    <div class="d-flex flex-column ga-4">
        <!-- Lesi&oacute;n -->
        <div>
            <div class="text-subtitle-2 font-weight-medium mb-3">
                <v-icon size="small" class="mr-1" color="red">mdi-bone</v-icon>
                Datos de la Lesi&oacute;n
            </div>
            <v-row dense>
                <v-col cols="12" sm="4">
                    <v-select
                        :model-value="get('lesion', 'tipo', '')"
                        @update:model-value="update('lesion', 'tipo', $event)"
                        :items="tipoLesionOptions"
                        label="Tipo de lesi&oacute;n"
                        variant="outlined"
                        density="compact"
                        hide-details="auto"
                        clearable
                    />
                </v-col>
                <v-col cols="12" sm="4">
                    <v-autocomplete
                        :model-value="get('lesion', 'region_anatomica', '')"
                        @update:model-value="update('lesion', 'region_anatomica', $event)"
                        :items="regiones"
                        label="Regi&oacute;n anat&oacute;mica"
                        variant="outlined"
                        density="compact"
                        hide-details="auto"
                        clearable
                    />
                </v-col>
                <v-col cols="12" sm="4">
                    <v-select
                        :model-value="get('lesion', 'lateralidad', '')"
                        @update:model-value="update('lesion', 'lateralidad', $event)"
                        :items="lateralidadOptions"
                        label="Lateralidad"
                        variant="outlined"
                        density="compact"
                        hide-details="auto"
                        clearable
                    />
                </v-col>
                <v-col cols="12" sm="4">
                    <v-select
                        :model-value="get('lesion', 'mecanismo', '')"
                        @update:model-value="update('lesion', 'mecanismo', $event)"
                        :items="mecanismoOptions"
                        label="Mecanismo de lesi&oacute;n"
                        variant="outlined"
                        density="compact"
                        hide-details="auto"
                        clearable
                    />
                </v-col>
                <v-col cols="12" sm="4">
                    <v-text-field
                        :model-value="get('lesion', 'tiempo_evolucion', '')"
                        @update:model-value="update('lesion', 'tiempo_evolucion', $event)"
                        label="Tiempo de evoluci&oacute;n"
                        variant="outlined"
                        density="compact"
                        hide-details="auto"
                        placeholder="Ej: 2 horas, 3 d&iacute;as"
                    />
                </v-col>
                <v-col cols="12" sm="4">
                    <v-select
                        :model-value="data.plan_tratamiento ?? ''"
                        @update:model-value="data = { ...data, plan_tratamiento: $event }"
                        :items="planTratamientoOptions"
                        label="Plan de tratamiento"
                        variant="outlined"
                        density="compact"
                        hide-details="auto"
                        clearable
                    />
                </v-col>
            </v-row>
        </div>

        <v-divider />

        <!-- Escala EVA -->
        <div>
            <div class="text-subtitle-2 font-weight-medium mb-3">
                <v-icon size="small" class="mr-1" color="orange">mdi-chart-bar</v-icon>
                Escala EVA (Dolor)
            </div>
            <v-row dense>
                <v-col cols="12" sm="6">
                    <div class="text-caption text-medium-emphasis mb-1">EVA en reposo (0-10)</div>
                    <v-slider
                        :model-value="get('eva', 'reposo', 0)"
                        @update:model-value="update('eva', 'reposo', $event)"
                        :min="0"
                        :max="10"
                        :step="1"
                        :color="evaColor(get('eva', 'reposo', 0))"
                        thumb-label="always"
                        hide-details
                    />
                </v-col>
                <v-col cols="12" sm="6">
                    <div class="text-caption text-medium-emphasis mb-1">EVA en movimiento (0-10)</div>
                    <v-slider
                        :model-value="get('eva', 'movimiento', 0)"
                        @update:model-value="update('eva', 'movimiento', $event)"
                        :min="0"
                        :max="10"
                        :step="1"
                        :color="evaColor(get('eva', 'movimiento', 0))"
                        thumb-label="always"
                        hide-details
                    />
                </v-col>
            </v-row>
        </div>

        <v-divider />

        <!-- Clasificaci&oacute;n -->
        <div>
            <div class="text-subtitle-2 font-weight-medium mb-3">
                <v-icon size="small" class="mr-1" color="blue">mdi-tag-outline</v-icon>
                Clasificaci&oacute;n
            </div>
            <v-row dense>
                <v-col cols="12" sm="4">
                    <v-select
                        :model-value="get('clasificacion', 'sistema', '')"
                        @update:model-value="update('clasificacion', 'sistema', $event)"
                        :items="clasificacionSistemaOptions"
                        label="Sistema"
                        variant="outlined"
                        density="compact"
                        hide-details="auto"
                        clearable
                    />
                </v-col>
                <v-col cols="12" sm="4">
                    <v-text-field
                        :model-value="get('clasificacion', 'codigo', '')"
                        @update:model-value="update('clasificacion', 'codigo', $event)"
                        label="C&oacute;digo"
                        variant="outlined"
                        density="compact"
                        hide-details="auto"
                        placeholder="Ej: 32-A3"
                    />
                </v-col>
                <v-col cols="12" sm="4">
                    <v-text-field
                        :model-value="get('clasificacion', 'descripcion', '')"
                        @update:model-value="update('clasificacion', 'descripcion', $event)"
                        label="Descripci&oacute;n"
                        variant="outlined"
                        density="compact"
                        hide-details="auto"
                    />
                </v-col>
            </v-row>
        </div>

        <v-divider />

        <!-- Rangos de Movilidad -->
        <div>
            <div class="text-subtitle-2 font-weight-medium mb-3">
                <v-icon size="small" class="mr-1" color="teal">mdi-rotate-3d-variant</v-icon>
                Rangos de Movilidad
            </div>
            <div v-for="(rango, i) in rangos" :key="i" class="mb-2">
                <v-row dense align="center">
                    <v-col cols="12" sm="3">
                        <v-text-field
                            :model-value="rango.articulacion"
                            @update:model-value="updateRango(i, 'articulacion', $event)"
                            :label="i === 0 ? 'Articulaci\u00f3n' : ''"
                            :placeholder="i === 0 ? 'Ej: Rodilla D' : 'Articulaci\u00f3n'"
                            variant="outlined"
                            density="compact"
                            hide-details
                        />
                    </v-col>
                    <v-col cols="6" sm="2">
                        <v-text-field
                            :model-value="rango.flexion"
                            @update:model-value="updateRango(i, 'flexion', +$event)"
                            :label="i === 0 ? 'Flexi\u00f3n (\u00b0)' : ''"
                            :placeholder="i === 0 ? '' : 'Flex.'"
                            type="number"
                            variant="outlined"
                            density="compact"
                            hide-details
                        />
                    </v-col>
                    <v-col cols="6" sm="2">
                        <v-text-field
                            :model-value="rango.extension"
                            @update:model-value="updateRango(i, 'extension', +$event)"
                            :label="i === 0 ? 'Extensi\u00f3n (\u00b0)' : ''"
                            :placeholder="i === 0 ? '' : 'Ext.'"
                            type="number"
                            variant="outlined"
                            density="compact"
                            hide-details
                        />
                    </v-col>
                    <v-col cols="6" sm="2">
                        <v-text-field
                            :model-value="rango.normal_flexion"
                            @update:model-value="updateRango(i, 'normal_flexion', +$event)"
                            :label="i === 0 ? 'Normal Flex.' : ''"
                            :placeholder="i === 0 ? '' : 'N. Flex.'"
                            type="number"
                            variant="outlined"
                            density="compact"
                            hide-details
                        />
                    </v-col>
                    <v-col cols="6" sm="2">
                        <v-text-field
                            :model-value="rango.normal_extension"
                            @update:model-value="updateRango(i, 'normal_extension', +$event)"
                            :label="i === 0 ? 'Normal Ext.' : ''"
                            :placeholder="i === 0 ? '' : 'N. Ext.'"
                            type="number"
                            variant="outlined"
                            density="compact"
                            hide-details
                        />
                    </v-col>
                    <v-col cols="12" sm="1" class="d-flex justify-end">
                        <v-btn
                            icon="mdi-close"
                            variant="text"
                            color="error"
                            size="small"
                            @click="removeRango(i)"
                        />
                    </v-col>
                </v-row>
            </div>
            <v-btn
                variant="text"
                color="primary"
                prepend-icon="mdi-plus"
                size="small"
                @click="addRango"
            >
                Agregar articulaci&oacute;n
            </v-btn>
        </div>

        <v-divider />

        <!-- Notas -->
        <v-textarea
            :model-value="data.notas_trauma ?? ''"
            @update:model-value="data = { ...data, notas_trauma: $event }"
            label="Notas traumatol&oacute;gicas"
            variant="outlined"
            density="compact"
            hide-details="auto"
            rows="2"
            auto-grow
        />
    </div>
</template>
