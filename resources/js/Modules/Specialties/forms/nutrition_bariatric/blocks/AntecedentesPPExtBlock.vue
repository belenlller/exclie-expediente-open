<script setup>
import { useBlockModel } from './useBlockModel.js';
import { useLocale } from '@/composables/useLocale';

const { tr } = useLocale();

const props = defineProps({
    modelValue: { type: Object, default: () => ({}) },
});
const emit = defineEmits(['update:modelValue']);
const { get, set } = useBlockModel(props, emit);

const columna1 = [
    { key: 'dm2', label: tr('DM2') },
    { key: 'prediabetes', label: tr('Prediabetes') },
    { key: 'hta', label: tr('Hipertensión arterial') },
    { key: 'dislipidemia', label: tr('Dislipidemia') },
    { key: 'masld_higado_graso', label: tr('MASLD / Hígado graso') },
    { key: 'erge', label: tr('ERGE') },
    { key: 'gota', label: tr('Gota') },
];

const columna2 = [
    { key: 'aos_diagnosticada', label: tr('AOS diagnosticada') },
    { key: 'hipotiroidismo', label: tr('Hipotiroidismo') },
    { key: 'nodulos_tiroideos', label: tr('Nódulos tiroideos') },
    { key: 'depresion_ansiedad', label: tr('Depresión/Ansiedad') },
    { key: 'trastorno_atracon', label: tr('Trastorno por atracón') },
    { key: 'bipolaridad', label: tr('Bipolaridad') },
    { key: 'convulsiones_epilepsia', label: tr('Convulsiones/Epilepsia') },
];

const columna3 = [
    { key: 'osteoartritis_rodilla', label: tr('Osteoartritis rodilla') },
    { key: 'lumbalgia', label: tr('Lumbalgia') },
    { key: 'erc', label: tr('ERC (Enfermedad renal crónica)') },
    { key: 'litiasis_renal', label: tr('Litiasis renal') },
    { key: 'pancreatitis', label: tr('Pancreatitis') },
    { key: 'colelitiasis', label: tr('Colelitiasis') },
    { key: 'colecistectomia', label: tr('Colecistectomía') },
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
