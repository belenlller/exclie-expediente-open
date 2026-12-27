<template>
  <v-card variant="elevated">
    <v-card-title class="d-flex align-center justify-space-between flex-wrap ga-2">
      <div class="d-flex align-center">
        <v-icon icon="mdi-history" class="mr-2" />
        Historial de uso
      </div>
      <div class="d-flex ga-2">
        <v-select
          v-model="filterFeature"
          :items="featureOptions"
          label="Feature"
          variant="outlined"
          density="compact"
          clearable
          hide-details
          style="min-width: 200px"
        />
        <v-select
          v-model="filterStatus"
          :items="statusOptions"
          label="Estado"
          variant="outlined"
          density="compact"
          clearable
          hide-details
          style="min-width: 140px"
        />
      </div>
    </v-card-title>
    <v-data-table
      :headers="headers"
      :items="filteredUsage"
      :items-per-page="15"
      density="compact"
      hover
    >
      <template #item.feature_label="{ item }">
        <v-chip size="x-small" variant="tonal" :color="featureColor(item.feature)">
          {{ item.feature_label }}
        </v-chip>
      </template>

      <template #item.total_tokens="{ item }">
        {{ item.total_tokens.toLocaleString('es-MX') }}
        <span class="text-caption text-medium-emphasis">
          ({{ item.input_tokens.toLocaleString() }}&uarr; {{ item.output_tokens.toLocaleString() }}&darr;)
        </span>
      </template>

      <template #item.credits_total="{ item }">
        <span class="font-weight-medium">
          {{ item.credits_total.toLocaleString('es-MX') }}
        </span>
      </template>

      <template #item.response_ms="{ item }">
        <span :class="latencyColor(item.response_ms)">
          {{ item.response_ms ? `${(item.response_ms / 1000).toFixed(1)}s` : '\u2014' }}
        </span>
      </template>

      <template #item.is_error="{ item }">
        <v-icon
          :icon="item.is_error ? 'mdi-alert-circle' : 'mdi-check-circle'"
          :color="item.is_error ? 'error' : 'success'"
          size="small"
        />
      </template>

      <template #item.created_at_human="{ item }">
        <span :title="item.created_at">{{ item.created_at_human }}</span>
      </template>

      <template #no-data>
        <div class="text-center text-medium-emphasis py-8">
          <v-icon icon="mdi-lightning-bolt-outline" size="48" class="mb-2" />
          <div>Sin registros de uso a&uacute;n</div>
        </div>
      </template>
    </v-data-table>
  </v-card>
</template>

<script setup>
import { ref, computed } from 'vue'
import { useLocale } from '@/composables/useLocale'

const { tr } = useLocale()

const props = defineProps({
  recentUsage: { type: Array, default: () => [] },
})

const filterFeature = ref(null)
const filterStatus = ref(null)

const headers = [
  { title: tr('Feature'), key: 'feature_label', sortable: true },
  { title: tr('Modelo'), key: 'modelo', sortable: true },
  { title: tr('Tokens'), key: 'total_tokens', sortable: true, align: 'end' },
  { title: tr('Cr\u00e9ditos'), key: 'credits_total', sortable: true, align: 'end' },
  { title: tr('Tiempo'), key: 'response_ms', sortable: true, align: 'end' },
  { title: '', key: 'is_error', sortable: false, width: 40 },
  { title: tr('Cu\u00e1ndo'), key: 'created_at_human', sortable: false },
]

const featureOptions = computed(() => {
  const features = [...new Set(props.recentUsage.map(u => u.feature))]
  return features.map(f => ({
    title: props.recentUsage.find(u => u.feature === f)?.feature_label ?? f,
    value: f,
  }))
})

const statusOptions = [
  { title: tr('Exitoso'), value: false },
  { title: tr('Error'), value: true },
]

const filteredUsage = computed(() => {
  let result = props.recentUsage
  if (filterFeature.value) {
    result = result.filter(u => u.feature === filterFeature.value)
  }
  if (filterStatus.value !== null && filterStatus.value !== undefined) {
    result = result.filter(u => u.is_error === filterStatus.value)
  }
  return result
})

function featureColor(feature) {
  const colors = {
    chat_medico: 'blue',
    diagnostico_ia: 'purple',
    diagnostico: 'purple',
    drug_interaction: 'orange',
    resumen_clinico: 'teal',
    lab_summary: 'indigo',
    transcripcion: 'green',
    nutricion_ia: 'lime',
    interpretacion_imagen: 'deep-purple',
    imagen_generacion: 'pink',
  }
  return colors[feature] ?? 'grey'
}

function latencyColor(ms) {
  if (!ms) return 'text-medium-emphasis'
  if (ms < 2000) return 'text-success'
  if (ms < 5000) return 'text-warning'
  return 'text-error'
}
</script>
