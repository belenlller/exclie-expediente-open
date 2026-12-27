<template>
  <v-card elevation="0" class="bg-grey-lighten-4 pa-4">
    <div class="d-flex align-center justify-space-between mb-3">
      <h6 class="text-h6">Antecedentes Clínicos</h6>
      <v-btn
        v-if="editable"
        variant="text"
        color="primary"
        size="small"
        @click="$emit('manage')"
      >
        Gestionar
      </v-btn>
    </div>

    <div v-if="antecedents && antecedents.length">
      <div v-for="category in antecedents" :key="category.type" class="mb-3">
        <p
          class="text-overline font-weight-bold mb-1"
          :class="`text-${typeColor(category.type)}`"
        >
          {{ formatType(category.type) }}
        </p>

        <div v-if="category.items && category.items.length" class="d-flex flex-wrap ga-2">
          <div
            v-for="(item, idx) in category.items"
            :key="idx"
            class="pa-2 rounded"
            :style="{
              borderLeft: `3px solid rgb(var(--v-theme-${typeColor(category.type)}))`,
              backgroundColor: 'rgb(var(--v-theme-surface))',
            }"
          >
            <span class="text-body-2">{{ item.description }}</span>
          </div>
        </div>

        <p v-else class="text-body-2 text-grey ml-2">Sin antecedentes registrados</p>
      </div>
    </div>

    <div v-else class="text-center py-4">
      <v-icon size="40" color="grey-lighten-1">mdi-clipboard-text-outline</v-icon>
      <p class="text-body-2 text-grey mt-2">No hay antecedentes registrados</p>
    </div>
  </v-card>
</template>

<script setup>
import { useLocale } from '@/composables/useLocale'

const { tr } = useLocale()
defineProps({
  antecedents: {
    type: Array,
    default: () => [],
  },
  editable: {
    type: Boolean,
    default: false,
  },
})

defineEmits(['manage'])

const typeColor = (type) => {
  const map = {
    // Plural (legacy)
    PATOLOGICOS: 'error',
    NO_PATOLOGICOS: 'success',
    QUIRURGICOS: 'warning',
    ALERGICOS: 'info',
    FAMILIARES: 'secondary',
    // Singular (actual DB values)
    PATOLOGICO: 'error',
    NO_PATOLOGICO: 'success',
    QUIRURGICO: 'warning',
    ALERGICO: 'info',
    FAMILIAR: 'secondary',
    GINECOLOGICO: 'pink',
    HEREDOFAMILIAR: 'deep-purple',
  }
  return map[type] || 'grey'
}

const formatType = (type) => {
  const map = {
    // Plural (legacy)
    PATOLOGICOS: tr('PATOLÓGICOS'),
    NO_PATOLOGICOS: tr('NO PATOLÓGICOS'),
    QUIRURGICOS: tr('QUIRÚRGICOS'),
    ALERGICOS: tr('ALÉRGICOS'),
    FAMILIARES: tr('FAMILIARES'),
    // Singular (actual DB values)
    PATOLOGICO: tr('PATOLÓGICO'),
    NO_PATOLOGICO: tr('NO PATOLÓGICO'),
    QUIRURGICO: tr('QUIRÚRGICO'),
    ALERGICO: tr('ALÉRGICO'),
    FAMILIAR: tr('FAMILIAR'),
    GINECOLOGICO: tr('GINECOLÓGICO'),
    HEREDOFAMILIAR: tr('HEREDOFAMILIAR'),
  }
  return map[type] || type
}
</script>
