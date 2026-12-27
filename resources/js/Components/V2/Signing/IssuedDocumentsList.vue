<script setup>
/**
 * Documentos firmados de una fuente (consulta, informe radiológico o estudio de bioseñales): folio, estado, PDF y
 * verificación. Se recarga al cambiar `reloadKey`.
 */
import { ref, watch, onMounted } from 'vue'
import axios from 'axios'
import { useLocale } from '@/composables/useLocale'

const { tr } = useLocale()

const props = defineProps({
  kind: { type: String, required: true }, // consulta | radiologia | biosenales
  sourceId: { type: [Number, String], required: true },
  reloadKey: { type: Number, default: 0 },
  emptyText: { type: String, default: 'Aún no hay documentos firmados.' },
})

const loading = ref(true)
const error = ref('')
const documents = ref([])

async function load() {
  loading.value = true
  error.value = ''
  try {
    const { data } = await axios.get(route('issued-documents.by-source', [props.kind, props.sourceId]))
    documents.value = data.documents
  } catch {
    error.value = tr('No se pudieron cargar los documentos firmados.')
  } finally {
    loading.value = false
  }
}

function fmt(iso) {
  return iso ? new Date(iso).toLocaleString('es-MX', { dateStyle: 'medium', timeStyle: 'short' }) : ''
}

onMounted(load)
watch(() => [props.reloadKey, props.sourceId], load)
defineExpose({ load })
</script>

<template>
  <div>
    <v-skeleton-loader v-if="loading" type="list-item-two-line@2" />
    <v-alert v-else-if="error" type="error" variant="tonal" density="compact">
      {{ error }}
      <template #append><v-btn variant="text" size="small" @click="load">Reintentar</v-btn></template>
    </v-alert>
    <div v-else-if="!documents.length" class="d-flex align-center ga-2 text-body-2 text-medium-emphasis py-2">
      <v-icon size="small">mdi-file-certificate-outline</v-icon>{{ tr(emptyText) }}
    </div>
    <v-list v-else density="compact" class="bg-transparent pa-0">
      <v-list-item v-for="d in documents" :key="d.uuid" class="px-0" :class="{ 'text-medium-emphasis': d.status === 'cancelled' }">
        <template #prepend>
          <v-icon :color="d.status === 'cancelled' ? 'error' : 'primary'">{{ d.status === 'cancelled' ? 'mdi-file-cancel-outline' : 'mdi-file-certificate-outline' }}</v-icon>
        </template>
        <v-list-item-title class="text-body-2 font-weight-medium">
          {{ d.label }} · {{ d.folio }}
          <v-chip v-if="d.status === 'cancelled'" size="x-small" color="error" variant="tonal" class="ml-1">Cancelado</v-chip>
          <v-chip v-if="!d.patient_visible" size="x-small" variant="tonal" class="ml-1">Solo expediente</v-chip>
        </v-list-item-title>
        <v-list-item-subtitle>{{ fmt(d.issued_at) }}<span v-if="d.cancellation_reason"> · {{ d.cancellation_reason }}</span></v-list-item-subtitle>
        <template #append>
          <v-btn :href="d.pdf_url" target="_blank" variant="text" size="small">PDF</v-btn>
          <v-btn :href="d.verify_url" target="_blank" variant="text" size="small">Verificar</v-btn>
        </template>
      </v-list-item>
    </v-list>
  </div>
</template>
