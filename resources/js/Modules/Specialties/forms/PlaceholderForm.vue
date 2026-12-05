<script setup>
import { computed } from 'vue';

const props = defineProps({
    modelValue: { type: Object, default: () => ({}) },
    patient: { type: Object, default: null },
});
const emit = defineEmits(['update:modelValue']);

const data = computed({
    get: () => props.modelValue ?? {},
    set: (v) => emit('update:modelValue', v),
});
</script>

<template>
    <div class="d-flex flex-column ga-3">
        <v-alert type="info" variant="tonal" density="compact">
            Este m&oacute;dulo a&uacute;n no est&aacute; modelado. Guarda notas estructuradas aqu&iacute; mientras se define el esquema.
        </v-alert>
        <v-textarea
            :model-value="data.notes ?? ''"
            @update:model-value="data = { ...data, notes: $event }"
            label="Notas / datos adicionales"
            variant="outlined"
            density="compact"
            hide-details="auto"
            rows="6"
            auto-grow
            placeholder="Notas / JSON conceptual..."
        />
    </div>
</template>
