<script setup>
import { useBlockModel } from './useBlockModel.js';
import { useLocale } from '@/composables/useLocale';

const { tr } = useLocale();

const props = defineProps({
    modelValue: { type: Object, default: () => ({}) },
});
const emit = defineEmits(['update:modelValue']);
const { get, set, toNumber } = useBlockModel(props, emit);

const suenoCalidadOptions = [
    { title: tr('Buena'), value: 'buena' },
    { title: tr('Regular'), value: 'regular' },
    { title: tr('Mala'), value: 'mala' },
];
</script>

<template>
    <v-row dense>
        <v-col cols="6" sm="3">
            <v-text-field
                :model-value="get('sueno_horas', '')"
                @update:model-value="set('sueno_horas', toNumber($event))"
                label="Sueño (horas)"
                type="number"
                step="0.5"
                variant="outlined"
                density="compact"
                hide-details="auto"
            />
        </v-col>
        <v-col cols="6" sm="3">
            <v-select
                :model-value="get('sueno_calidad', '')"
                @update:model-value="set('sueno_calidad', $event)"
                :items="suenoCalidadOptions"
                label="Calidad sueño"
                variant="outlined"
                density="compact"
                hide-details="auto"
                clearable
            />
        </v-col>
        <v-col cols="6" sm="3">
            <v-text-field
                :model-value="get('estres_0_10', '')"
                @update:model-value="set('estres_0_10', toNumber($event))"
                label="Estrés (0-10)"
                type="number"
                min="0"
                max="10"
                variant="outlined"
                density="compact"
                hide-details="auto"
            />
        </v-col>
        <v-col cols="6" sm="3">
            <v-text-field
                :model-value="get('pasos_dia', '')"
                @update:model-value="set('pasos_dia', toNumber($event))"
                label="Pasos/día"
                type="number"
                variant="outlined"
                density="compact"
                hide-details="auto"
            />
        </v-col>
        <v-col cols="12">
            <v-textarea
                :model-value="get('actividad_fisica', '')"
                @update:model-value="set('actividad_fisica', $event)"
                label="Actividad física (tipo/frec/duración)"
                variant="outlined"
                density="compact"
                hide-details="auto"
                rows="2"
                auto-grow
            />
        </v-col>
    </v-row>
</template>
