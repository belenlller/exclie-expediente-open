<script setup>
// Estado vacío del portal del paciente (tema A): ícono en contenedor tonal, título, explicación y acción opcional
// por slot. Usa los tokens de portal-tema-a.css, así que respeta el modo oscuro.
defineProps({
  icon: { type: String, default: 'mdi-folder-open-outline' },
  title: { type: String, required: true },
  subtitle: { type: String, default: null },
  compact: { type: Boolean, default: false },
})
</script>

<template>
  <div class="pt-empty" :style="compact ? 'padding:12px 8px' : null" role="status">
    <span class="pt-empty-ico" :style="compact ? 'width:40px;height:40px;border-radius:12px;margin-bottom:4px' : null">
      <v-icon :icon="icon" :size="compact ? 20 : 26" />
    </span>
    <div class="pt-empty-title">{{ title }}</div>
    <div v-if="subtitle" class="pt-empty-sub">{{ subtitle }}</div>
    <slot />
  </div>
</template>
