<script setup>
import { computed } from 'vue';
import { useBackgroundAnimation } from '@/composables/useBackgroundAnimation';

const { activeAnimation, setAnimation } = useBackgroundAnimation();

const options = [
  { value: 'sakura',     label: 'Sakura',          icon: 'mdi-flower',         color: 'pink' },
  { value: 'lluvia',     label: 'Lluvia',           icon: 'mdi-weather-rainy',  color: 'blue-grey' },
  { value: 'particulas', label: 'Particulas AI',    icon: 'mdi-creation',       color: 'deep-purple' },
  { value: 'off',        label: 'Desactivar',       icon: 'mdi-cancel',         color: 'grey' },
];

const currentOption = computed(() =>
  options.find(o => o.value === activeAnimation.value) || options[3]
);
</script>

<template>
  <v-menu location="bottom end" :close-on-content-click="true">
    <template #activator="{ props }">
      <v-btn icon variant="text" v-bind="props">
        <v-icon :color="currentOption.color">{{ currentOption.icon }}</v-icon>
        <v-tooltip activator="parent" location="bottom">
          Animacion: {{ currentOption.label }}
        </v-tooltip>
      </v-btn>
    </template>

    <v-card min-width="200" rounded="xl">
      <v-card-text class="text-overline text-center pb-1 pt-3">
        Fondo animado
      </v-card-text>

      <v-list density="compact" nav>
        <v-list-item
          v-for="opt in options"
          :key="opt.value"
          :prepend-icon="opt.icon"
          :title="opt.label"
          :active="activeAnimation === opt.value"
          @click="setAnimation(opt.value)"
        >
          <template #append>
            <v-icon v-if="activeAnimation === opt.value" color="primary" size="18">
              mdi-check-circle
            </v-icon>
          </template>
        </v-list-item>
      </v-list>
    </v-card>
  </v-menu>
</template>
