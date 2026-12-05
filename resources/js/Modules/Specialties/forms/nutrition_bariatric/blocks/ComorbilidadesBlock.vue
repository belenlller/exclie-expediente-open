<script setup>
import { useBlockModel } from './useBlockModel.js';

const props = defineProps({
    modelValue: { type: Object, default: () => ({}) },
});
const emit = defineEmits(['update:modelValue']);
const { get, set } = useBlockModel(props, emit);

const items = [
    { key: 'dm2_prediabetes', label: 'DM2 / Prediabetes' },
    { key: 'hta', label: 'HTA' },
    { key: 'dislipidemia', label: 'Dislipidemia' },
    { key: 'higado_graso', label: 'Hígado graso' },
    { key: 'apnea_sueno', label: 'Apnea del sueño' },
    { key: 'erge', label: 'ERGE' },
    { key: 'sop', label: 'SOP' },
    { key: 'hipotiroidismo', label: 'Hipotiroidismo' },
    { key: 'hiperuricemia_gota', label: 'Hiperuricemia / Gota' },
];
</script>

<template>
    <v-row dense>
        <v-col v-for="it in items" :key="it.key" cols="6" sm="4">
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
</template>
