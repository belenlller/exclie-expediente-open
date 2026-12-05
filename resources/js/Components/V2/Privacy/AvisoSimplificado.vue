<script setup>
// Aviso de privacidad simplificado en los puntos de captura (LFPDPPP 2025). El HTML lo arma el servidor desde
// resources/views/legal/partials/privacy-simplified.blade.php (texto versionado, sin datos del usuario).
defineProps({
  html: { type: String, required: true },
  expanded: { type: Boolean, default: false },
})
</script>

<template>
  <v-expansion-panels :model-value="expanded ? [0] : []" variant="accordion" class="aviso-simplificado">
    <v-expansion-panel rounded="lg" elevation="0" class="border">
      <v-expansion-panel-title>
        <v-icon icon="mdi-shield-lock-outline" color="primary" class="mr-2" />
        <span class="text-body-2 font-weight-medium">Aviso de privacidad simplificado</span>
      </v-expansion-panel-title>
      <v-expansion-panel-text>
        <div class="text-body-2 aviso-html" v-html="html" />
      </v-expansion-panel-text>
    </v-expansion-panel>
  </v-expansion-panels>
</template>

<style scoped>
.aviso-html :deep(p) { margin-bottom: 8px; line-height: 1.6; }
.aviso-html :deep(a) { color: rgb(var(--v-theme-primary)); }
</style>
