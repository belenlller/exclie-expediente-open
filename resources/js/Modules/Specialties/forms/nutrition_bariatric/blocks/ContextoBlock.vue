<script setup>
import { useBlockModel } from './useBlockModel.js';
import { useLocale } from '@/composables/useLocale';

const { tr } = useLocale();

const props = defineProps({
    modelValue: { type: Object, default: () => ({}) },
});
const emit = defineEmits(['update:modelValue']);
const { get, set } = useBlockModel(props, emit);

const motivoOptions = [
    { title: tr('Control de peso'), value: 'control_peso' },
    { title: tr('Bariatría (preop)'), value: 'bariatria_preop' },
    { title: tr('Bariatría (postop)'), value: 'bariatria_postop' },
    { title: tr('DM2 / Metabólico'), value: 'dm2_metabolico' },
    { title: tr('Nutrición deportiva'), value: 'deportiva' },
    { title: tr('Otro'), value: 'otro' },
];

const objetivoOptions = [
    { title: tr('Perder peso'), value: 'perder_peso' },
    { title: tr('Mantener peso'), value: 'mantener_peso' },
    { title: tr('Ganar masa muscular'), value: 'ganar_masa_muscular' },
    { title: tr('Mejorar laboratorios'), value: 'mejorar_labs' },
    { title: tr('Postop: tolerancia / síntomas'), value: 'postop_mejorar_tolerancia' },
];

const prioridadOptions = [
    { title: tr('1 (Alta)'), value: 1 },
    { title: '2', value: 2 },
    { title: tr('3 (Baja)'), value: 3 },
];
</script>

<template>
    <v-row dense>
        <v-col cols="12" sm="4">
            <v-select
                :model-value="get('motivo_nutri', '')"
                @update:model-value="set('motivo_nutri', $event)"
                :items="motivoOptions"
                label="Motivo (nutri)"
                variant="outlined"
                density="compact"
                hide-details="auto"
                clearable
            />
            <v-text-field
                v-if="get('motivo_nutri') === 'otro'"
                :model-value="get('motivo_nutri_otro', '')"
                @update:model-value="set('motivo_nutri_otro', $event)"
                label="Especificar motivo"
                variant="outlined"
                density="compact"
                hide-details="auto"
                class="mt-2"
            />
        </v-col>
        <v-col cols="12" sm="4">
            <v-select
                :model-value="get('objetivo_principal', '')"
                @update:model-value="set('objetivo_principal', $event)"
                :items="objetivoOptions"
                label="Objetivo principal"
                variant="outlined"
                density="compact"
                hide-details="auto"
                clearable
            />
        </v-col>
        <v-col cols="12" sm="4">
            <v-select
                :model-value="get('prioridad', '')"
                @update:model-value="set('prioridad', $event)"
                :items="prioridadOptions"
                label="Prioridad (1-3)"
                variant="outlined"
                density="compact"
                hide-details="auto"
                clearable
            />
        </v-col>
    </v-row>
</template>
