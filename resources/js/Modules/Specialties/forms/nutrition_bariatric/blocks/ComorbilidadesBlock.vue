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
    { key: 'dm2_prediabetes', label: tr('DM2 / Prediabetes') },
    { key: 'hta', label: tr('HTA') },
    { key: 'dislipidemia', label: tr('Dislipidemia') },
    { key: 'higado_graso', label: tr('Hígado graso') },
    { key: 'apnea_sueno', label: tr('Apnea del sueño') },
    { key: 'erge', label: tr('ERGE') },
    { key: 'sop', label: tr('SOP') },
    { key: 'hipotiroidismo', label: tr('Hipotiroidismo') },
    { key: 'hiperuricemia_gota', label: tr('Hiperuricemia / Gota') },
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
