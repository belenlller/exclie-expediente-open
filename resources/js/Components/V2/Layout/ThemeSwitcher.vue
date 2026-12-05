<script setup>
import { useAppConfig } from '@/composables/useAppConfig';

const { toggleTheme, isDark } = useAppConfig();
</script>

<template>
  <v-btn
    icon
    variant="text"
    data-test="theme-toggle"
    :data-current-theme="isDark ? 'dark' : 'light'"
    @click="toggleTheme"
  >
    <v-icon>
      {{ isDark ? 'mdi-weather-sunny' : 'mdi-weather-night' }}
    </v-icon>
    <v-tooltip activator="parent" location="bottom">
      {{ isDark ? 'Modo Claro' : 'Modo Oscuro' }}
    </v-tooltip>
  </v-btn>
</template>
