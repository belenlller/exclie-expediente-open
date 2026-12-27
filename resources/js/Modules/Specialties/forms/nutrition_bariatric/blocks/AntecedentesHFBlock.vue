<script setup>
import { useBlockModel } from './useBlockModel.js';
import { useLocale } from '@/composables/useLocale';

const { tr } = useLocale();

const props = defineProps({
    modelValue: { type: Object, default: () => ({}) },
});
const emit = defineEmits(['update:modelValue']);
const { get, set } = useBlockModel(props, emit);

const items = [
    { key: 'dm2', label: tr('DM2') },
    { key: 'hta', label: tr('Hipertensión arterial') },
    { key: 'dislipidemia', label: tr('Dislipidemia') },
    { key: 'cardiopatia_temprana', label: tr('Cardiopatía/EVC temprana') },
    { key: 'obesidad', label: tr('Obesidad') },
    { key: 'masld_cirrosis', label: tr('MASLD/cirrosis') },
    { key: 'carcinoma_medular_men2', label: tr('Carcinoma medular de tiroides / MEN2') },
];
</script>

<template>
    <div>
        <v-row dense>
            <v-col v-for="it in items" :key="it.key" cols="12" sm="6" md="4">
                <v-checkbox
                    :model-value="!!get(it.key, false)"
                    @update:model-value="set(it.key, $event)"
                    :label="it.label"
                    density="compact"
                    hide-details
                    color="primary"
                />
            </v-col>
        </v-row>

        <v-alert
            v-if="get('carcinoma_medular_men2', false)"
            type="warning"
            variant="tonal"
            density="compact"
            class="mt-2"
        >
            Contraindicación para agonistas GLP-1 / GIP-GLP-1. Verificar en tamiz farmacológico.
        </v-alert>

        <v-textarea
            :model-value="get('otros_ahf', '')"
            @update:model-value="set('otros_ahf', $event)"
            label="Otros antecedentes heredofamiliares"
            variant="outlined"
            density="compact"
            hide-details="auto"
            rows="2"
            auto-grow
            class="mt-3"
        />
    </div>
</template>
