<script setup>
import { useBlockModel } from './useBlockModel.js';
import { useLocale } from '@/composables/useLocale';

const { tr, trEn } = useLocale();

const props = defineProps({
    modelValue: { type: Object, default: () => ({}) },
});
const emit = defineEmits(['update:modelValue']);
const { getDeep, setDeep, toNumber } = useBlockModel(props, emit);

const frecuenciaOptions = [
    { title: tr('Nunca'), value: 'nunca' },
    { title: tr('Ocasional'), value: 'ocasional' },
    { title: tr('Semanal'), value: 'semanal' },
    { title: tr('Diario'), value: 'diario' },
];

const antojosOptions = [
    { title: tr('Dulce'), value: 'dulce' },
    { title: tr('Salado'), value: 'salado' },
    { title: trEn('antojo')('Mixto'), value: 'mixto' },
];
</script>

<template>
    <v-row dense>
        <v-col cols="6" sm="3">
            <v-text-field
                :model-value="getDeep('rapido', 'comidas_dia', '')"
                @update:model-value="setDeep('rapido', 'comidas_dia', toNumber($event))"
                label="Comidas/día"
                type="number"
                min="0"
                max="12"
                variant="outlined"
                density="compact"
                hide-details="auto"
            />
        </v-col>
        <v-col cols="6" sm="3">
            <v-text-field
                :model-value="getDeep('rapido', 'agua_l_dia', '')"
                @update:model-value="setDeep('rapido', 'agua_l_dia', toNumber($event))"
                label="Agua (L/día)"
                type="number"
                step="0.1"
                variant="outlined"
                density="compact"
                hide-details="auto"
            />
        </v-col>
        <v-col cols="6" sm="3">
            <v-select
                :model-value="getDeep('rapido', 'alcohol_frecuencia', '')"
                @update:model-value="setDeep('rapido', 'alcohol_frecuencia', $event)"
                :items="frecuenciaOptions"
                label="Alcohol"
                variant="outlined"
                density="compact"
                hide-details="auto"
                clearable
            />
        </v-col>
        <v-col cols="6" sm="3">
            <v-select
                :model-value="getDeep('rapido', 'bebidas_azucaradas_frecuencia', '')"
                @update:model-value="setDeep('rapido', 'bebidas_azucaradas_frecuencia', $event)"
                :items="frecuenciaOptions"
                label="Bebidas azucaradas"
                variant="outlined"
                density="compact"
                hide-details="auto"
                clearable
            />
        </v-col>
        <v-col cols="6" sm="3">
            <v-select
                :model-value="getDeep('rapido', 'antojos', '')"
                @update:model-value="setDeep('rapido', 'antojos', $event)"
                :items="antojosOptions"
                label="Antojos"
                variant="outlined"
                density="compact"
                hide-details="auto"
                clearable
            />
        </v-col>
        <v-col cols="6" sm="3" class="d-flex align-center">
            <v-checkbox
                :model-value="!!getDeep('rapido', 'hambre_emocional', false)"
                @update:model-value="setDeep('rapido', 'hambre_emocional', $event)"
                label="Hambre emocional"
                density="compact"
                hide-details
                color="primary"
            />
        </v-col>
    </v-row>
</template>
