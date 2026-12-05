<script setup>
// Motivos de un guardado de consulta rechazado (D-12): uno por renglón, siempre como texto.
defineProps({
    messages: { type: Array, default: () => [] },
});

const emit = defineEmits(['close']);
</script>

<template>
    <v-alert
        v-if="messages.length"
        type="error"
        variant="tonal"
        density="compact"
        closable
        role="alert"
        class="consultation-save-errors"
        @click:close="emit('close')"
    >
        <div class="text-subtitle-2 font-weight-medium mb-1">No se guardó la consulta</div>
        <ul class="consultation-save-errors__list">
            <li v-for="(message, i) in messages" :key="i" class="text-body-2">{{ message }}</li>
        </ul>
    </v-alert>
</template>

<style scoped>
/* Renglón propio dentro de la barra de acciones (flex con wrap): v-alert trae flex: 1 1, que anula el ancho. */
.consultation-save-errors {
    flex: 1 1 100%;
    width: 100%;
}

.consultation-save-errors__list {
    margin: 0;
    padding-left: 18px;
    max-height: 30vh;
    overflow-y: auto;
}
</style>
