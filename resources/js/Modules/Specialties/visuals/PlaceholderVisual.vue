<script setup>
import { computed } from 'vue';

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
</script>

<template>
    <div class="d-flex flex-column ga-3">
        <v-alert type="info" variant="tonal" density="compact">
            M&oacute;dulo visual pendiente. Aqu&iacute; normalmente ir&iacute;a body map / odontograma / gr&aacute;ficas, etc.
        </v-alert>
        <v-text-field
            :model-value="vdata.note ?? ''"
            @update:model-value="vdata = { ...vdata, note: $event }"
            label="Referencia visual / nota r&aacute;pida"
            variant="outlined"
            density="compact"
            hide-details="auto"
        />
    </div>
</template>
