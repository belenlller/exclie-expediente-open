<script setup>
import { useBlockModel } from './useBlockModel.js';

const props = defineProps({
    modelValue: { type: Object, default: () => ({}) },
});
const emit = defineEmits(['update:modelValue']);
const { get, set } = useBlockModel(props, emit);

const columna1 = [
    { key: 'dm2', label: 'DM2' },
    { key: 'prediabetes', label: 'Prediabetes' },
    { key: 'hta', label: 'Hipertensión arterial' },
    { key: 'dislipidemia', label: 'Dislipidemia' },
    { key: 'masld_higado_graso', label: 'MASLD / Hígado graso' },
    { key: 'erge', label: 'ERGE' },
    { key: 'gota', label: 'Gota' },
];

const columna2 = [
    { key: 'aos_diagnosticada', label: 'AOS diagnosticada' },
    { key: 'hipotiroidismo', label: 'Hipotiroidismo' },
    { key: 'nodulos_tiroideos', label: 'Nódulos tiroideos' },
    { key: 'depresion_ansiedad', label: 'Depresión/Ansiedad' },
    { key: 'trastorno_atracon', label: 'Trastorno por atracón' },
    { key: 'bipolaridad', label: 'Bipolaridad' },
    { key: 'convulsiones_epilepsia', label: 'Convulsiones/Epilepsia' },
];

const columna3 = [
    { key: 'osteoartritis_rodilla', label: 'Osteoartritis rodilla' },
    { key: 'lumbalgia', label: 'Lumbalgia' },
    { key: 'erc', label: 'ERC (Enfermedad renal crónica)' },
    { key: 'litiasis_renal', label: 'Litiasis renal' },
    { key: 'pancreatitis', label: 'Pancreatitis' },
    { key: 'colelitiasis', label: 'Colelitiasis' },
    { key: 'colecistectomia', label: 'Colecistectomía' },
];
</script>

<template>
    <div>
        <v-row dense>
            <v-col cols="12" sm="4">
                <div class="text-caption font-weight-bold mb-1">Metabólicos</div>
                <v-checkbox
                    v-for="it in columna1"
                    :key="it.key"
                    :model-value="!!get(it.key, false)"
                    @update:model-value="set(it.key, $event)"
                    :label="it.label"
                    density="compact"
                    hide-details
                    color="primary"
                />
            </v-col>
            <v-col cols="12" sm="4">
                <div class="text-caption font-weight-bold mb-1">Neuro/Psiquiátricos</div>
                <v-checkbox
                    v-for="it in columna2"
                    :key="it.key"
                    :model-value="!!get(it.key, false)"
                    @update:model-value="set(it.key, $event)"
                    :label="it.label"
                    density="compact"
                    hide-details
                    color="primary"
                />
            </v-col>
            <v-col cols="12" sm="4">
                <div class="text-caption font-weight-bold mb-1">Renales/Digestivos/Quirúrgicos</div>
                <v-checkbox
                    v-for="it in columna3"
                    :key="it.key"
                    :model-value="!!get(it.key, false)"
                    @update:model-value="set(it.key, $event)"
                    :label="it.label"
                    density="compact"
                    hide-details
                    color="primary"
                />
            </v-col>
        </v-row>

        <div class="d-flex flex-column ga-2 mt-3">
            <v-alert
                v-if="get('convulsiones_epilepsia', false)"
                type="warning"
                variant="tonal"
                density="compact"
            >
                Contraindicación para Naltrexona/Bupropión.
            </v-alert>
            <v-alert
                v-if="get('bipolaridad', false)"
                type="warning"
                variant="tonal"
                density="compact"
            >
                Precaución con Naltrexona/Bupropión.
            </v-alert>
            <v-alert
                v-if="get('pancreatitis', false)"
                type="warning"
                variant="tonal"
                density="compact"
            >
                Precaución con agonistas GLP-1.
            </v-alert>
            <v-alert
                v-if="get('colelitiasis', false)"
                type="info"
                variant="tonal"
                density="compact"
            >
                Evaluar riesgo con GLP-1 (colelitiasis sintomática).
            </v-alert>
        </div>
    </div>
</template>
