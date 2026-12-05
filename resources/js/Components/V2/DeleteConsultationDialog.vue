<script setup>
import { ref, computed, watch } from 'vue';

// Borrar una consulta exige motivo (NOM-004; queda en deleted_reason junto con quién la borró).
const props = defineProps({
    modelValue: { type: Boolean, default: false },
    description: { type: String, default: '' },
    loading: { type: Boolean, default: false },
    error: { type: String, default: '' },
});
const emit = defineEmits(['update:modelValue', 'confirm']);

const reason = ref('');
const valid = computed(() => reason.value.trim().length >= 5);

watch(() => props.modelValue, (open) => {
    if (open) reason.value = '';
});

function close() {
    emit('update:modelValue', false);
}
</script>

<template>
    <v-dialog :model-value="modelValue" max-width="520" persistent @update:model-value="emit('update:modelValue', $event)">
        <v-card rounded="xl">
            <v-card-title class="text-h6 pa-4 d-flex align-center">
                <v-icon class="mr-2" color="error">mdi-delete-alert-outline</v-icon>
                Eliminar consulta
            </v-card-title>
            <v-card-text class="pa-4 pt-0">
                <p v-if="description" class="text-body-2 mb-2">{{ description }}</p>
                <p class="text-caption text-medium-emphasis mb-3">
                    La consulta no se borra físicamente: queda oculta con el motivo, tu nombre y la fecha (NOM-004).
                </p>
                <v-textarea
                    v-model="reason"
                    label="Motivo de la eliminación *"
                    placeholder="Ej: Consulta duplicada por error de captura"
                    variant="outlined"
                    rows="3"
                    auto-grow
                    counter="1000"
                    maxlength="1000"
                    :error-messages="error"
                    autofocus
                />
            </v-card-text>
            <v-card-actions class="pa-4 pt-0">
                <v-spacer />
                <v-btn variant="text" @click="close">Cancelar</v-btn>
                <v-btn
                    color="error"
                    variant="flat"
                    :disabled="!valid"
                    :loading="loading"
                    @click="emit('confirm', reason.trim())"
                >Eliminar</v-btn>
            </v-card-actions>
        </v-card>
    </v-dialog>
</template>
