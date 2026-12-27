<script setup>
/**
 * Lista de zonas marcadas: `C5 · 6/10 · urente · «nota»`.
 *
 * Emite `hover` para el resaltado cruzado con el mapa: pasar el ratón por una
 * fila ilumina esa metámera en la figura y viceversa.
 */
import { computed } from 'vue'
import { useLocale } from '@/composables/useLocale'

const { tr } = useLocale()

const props = defineProps({
  marks: { type: Array, default: () => [] },
  readonly: { type: Boolean, default: false },
})

const emit = defineEmits(['edit', 'remove', 'hover'])

const LADOS = {
  left: tr('Izq'), right: tr('Der'), both: tr('Ambos'),
  anterior: tr('Ant'), posterior: tr('Post'),
  left_anterior: tr('Izq/Ant'), right_anterior: tr('Der/Ant'),
  left_posterior: tr('Izq/Post'), right_posterior: tr('Der/Post'),
}

const ordenadas = computed(() =>
  [...props.marks].sort((a, b) => (b.pain_level ?? 0) - (a.pain_level ?? 0))
)

const codigo = (m) => m.dermatome_code || m.dermatome?.code || '?'

const colorDolor = (n) => {
  if (n == null) return 'grey'
  if (n >= 8) return 'error'
  if (n >= 5) return 'warning'
  if (n >= 1) return 'info'
  return 'grey'
}
</script>

<template>
  <div>
    <div class="text-caption text-medium-emphasis mb-1">Zonas marcadas</div>

    <v-alert
      v-if="!marks.length"
      type="info"
      variant="tonal"
      density="compact"
      class="text-caption"
    >
      Haz clic en una zona del cuerpo para registrar un hallazgo.
    </v-alert>

    <v-list v-else density="compact" class="py-0">
      <v-list-item
        v-for="m in ordenadas"
        :key="m.id"
        class="px-2"
        @mouseenter="emit('hover', codigo(m))"
        @mouseleave="emit('hover', null)"
        @click="!readonly && emit('edit', m)"
      >
        <template #prepend>
          <span class="punto" :style="{ background: m.color || '#90a4ae' }" />
        </template>

        <v-list-item-title class="text-body-2 d-flex align-center ga-2 flex-wrap">
          <strong>{{ codigo(m) }}</strong>
          <v-chip v-if="m.pain_level != null" :color="colorDolor(m.pain_level)" size="x-small" variant="tonal">
            {{ m.pain_level }}/10
          </v-chip>
          <span v-if="m.pain_type" class="text-caption text-medium-emphasis">{{ tr(m.pain_type) }}</span>
          <v-chip v-if="LADOS[m.side]" size="x-small" variant="outlined">{{ LADOS[m.side] }}</v-chip>
        </v-list-item-title>

        <v-list-item-subtitle v-if="m.notes" class="text-caption">
          {{ m.notes }}
        </v-list-item-subtitle>

        <template v-if="!readonly" #append>
          <v-btn
            icon="mdi-delete-outline"
            size="x-small"
            variant="text"
            color="grey"
            @click.stop="emit('remove', m)"
          />
        </template>
      </v-list-item>
    </v-list>
  </div>
</template>

<style scoped>
.punto {
  width: 12px;
  height: 12px;
  border-radius: 50%;
  margin-right: 10px;
  border: 1px solid rgba(0, 0, 0, .25);
  flex: 0 0 auto;
}
</style>
