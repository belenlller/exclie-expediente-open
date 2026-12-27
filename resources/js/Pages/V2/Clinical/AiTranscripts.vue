<script setup>
// Transcripciones de los asistentes IA del paciente — visor para especialistas.
// MIP: médico tratante/admin. Acompañante: solo Psicólogo/Super Admin
// (el consentimiento promete al paciente que su médico no lee el contenido).
import { ref } from 'vue'
import { Head, Link } from '@inertiajs/vue3'
import axios from 'axios'
import LayoutV2 from '@/Layouts/LayoutV2.vue'
import { useLocale } from '@/composables/useLocale'

const { tr } = useLocale()

defineOptions({ layout: LayoutV2 })

const props = defineProps({
  patient: Object,
  conversations: { type: Array, default: null },
  transcript: { type: Object, default: null },
  canSeePsych: { type: Boolean, default: false },
})

const kindMeta = {
  psicologico: { label: tr('Acompañante (psicológico)'), color: 'deep-purple', icon: 'mdi-hand-heart' },
  mip: { label: tr('MIP (asistente médico)'), color: 'primary', icon: 'mdi-heart-pulse' },
}

// Resumen de síntomas para el médico (solo pláticas MIP)
const summary = ref(null)
const summaryLabel = ref('')
const summarizing = ref(false)
const summaryError = ref('')

async function generateSummary() {
  if (summarizing.value) return
  summarizing.value = true
  summaryError.value = ''
  try {
    const { data } = await axios.post(route('v2.ai-transcripts.summarize', [props.patient.id, props.transcript.id]))
    summary.value = data.summary
    summaryLabel.value = data.label
  } catch (e) {
    summaryError.value = e.response?.data?.message || tr('No se pudo generar el resumen.')
  } finally {
    summarizing.value = false
  }
}

function fmt(dt) {
  if (!dt) return ''
  return new Date(dt.replace(' ', 'T') + (dt.includes('Z') || dt.includes('+') ? '' : 'Z'))
    .toLocaleString('es-MX', { dateStyle: 'medium', timeStyle: 'short' })
}
</script>

<template>
  <Head title="Transcripciones IA" />
  <v-container max-width="900">
    <div class="d-flex align-center ga-2 mb-4">
      <v-icon icon="mdi-text-box-search-outline" color="primary" />
      <div>
        <h1 class="text-h6">Transcripciones IA</h1>
        <div class="text-caption text-medium-emphasis">Paciente: {{ patient?.name }} (#{{ patient?.id }})</div>
      </div>
    </div>

    <v-alert type="info" variant="tonal" density="compact" class="mb-4 text-body-2">
      Conversaciones del paciente con los asistentes IA, registradas para revisión profesional.
      Toda lectura queda en bitácora. Lo aquí dicho es <strong>reporte del paciente vía IA — no es
      diagnóstico ni nota clínica</strong>.
    </v-alert>

    <!-- Detalle de una transcripción -->
    <template v-if="transcript">
      <div class="d-flex align-center ga-2 mb-3">
        <Link :href="route('v2.ai-transcripts.index', patient.id)" class="text-decoration-none">
          <v-btn size="small" variant="text" prepend-icon="mdi-arrow-left">Todas las conversaciones</v-btn>
        </Link>
        <v-spacer />
        <v-chip size="small" variant="tonal" :color="kindMeta[transcript.kind]?.color">
          <v-icon start size="16">{{ kindMeta[transcript.kind]?.icon }}</v-icon>
          {{ kindMeta[transcript.kind]?.label }}
        </v-chip>
      </div>

      <!-- Resumen para el médico (solo MIP) -->
      <v-card v-if="transcript.kind === 'mip'" rounded="xl" elevation="0" border class="mb-4">
        <v-card-text>
          <div class="d-flex align-center ga-2">
            <v-icon color="primary" size="20">mdi-text-box-check-outline</v-icon>
            <span class="text-subtitle-2">Resumen de síntomas para el médico</span>
            <v-spacer />
            <v-btn size="small" color="primary" variant="tonal" :loading="summarizing" prepend-icon="mdi-creation" @click="generateSummary">
              {{ summary ? 'Regenerar' : 'Generar resumen' }}
            </v-btn>
          </div>
          <v-alert v-if="summary" type="info" variant="tonal" density="compact" class="mt-3">
            <div class="text-caption font-weight-bold mb-1">⚠️ {{ summaryLabel }}</div>
            <div class="text-body-2 summary-text">{{ summary }}</div>
          </v-alert>
          <v-alert v-if="summaryError" type="warning" variant="tonal" density="compact" class="mt-3 text-body-2">
            {{ summaryError }}
          </v-alert>
        </v-card-text>
      </v-card>

      <v-card rounded="xl" elevation="0" border>
        <v-card-title class="text-subtitle-1">{{ transcript.title }} · {{ fmt(transcript.created_at) }}</v-card-title>
        <v-card-text>
          <div
            v-for="m in transcript.messages"
            :key="m.id"
            class="mb-4"
          >
            <div class="text-caption text-medium-emphasis mb-1">
              <strong>{{ m.role === 'user' ? 'PACIENTE' : 'ASISTENTE IA' }}</strong> · {{ fmt(m.created_at) }}
            </div>
            <v-sheet
              :color="m.role === 'user' ? 'surface-variant' : undefined"
              class="pa-3 rounded-lg transcript-text"
              :border="m.role !== 'user'"
            >
              {{ m.content }}
            </v-sheet>
          </div>
          <div v-if="!transcript.messages?.length" class="text-medium-emphasis text-body-2">
            Conversación sin mensajes.
          </div>
        </v-card-text>
      </v-card>
    </template>

    <!-- Listado de conversaciones -->
    <template v-else>
      <v-card rounded="xl" elevation="0" border>
        <v-list v-if="conversations?.length" lines="two">
          <v-list-item
            v-for="c in conversations"
            :key="c.id"
            :to="undefined"
            :href="route('v2.ai-transcripts.show', [patient.id, c.id])"
          >
            <template #prepend>
              <v-icon :color="kindMeta[c.kind]?.color">{{ kindMeta[c.kind]?.icon }}</v-icon>
            </template>
            <v-list-item-title>{{ c.title }}</v-list-item-title>
            <v-list-item-subtitle>{{ fmt(c.created_at) }} · {{ c.messages }} mensajes</v-list-item-subtitle>
            <template #append>
              <v-chip size="x-small" variant="tonal" :color="kindMeta[c.kind]?.color">{{ kindMeta[c.kind]?.label }}</v-chip>
            </template>
          </v-list-item>
        </v-list>
        <v-card-text v-else class="text-medium-emphasis text-body-2">
          Este paciente no tiene conversaciones con asistentes IA<template v-if="!canSeePsych"> visibles para tu rol</template>.
        </v-card-text>
      </v-card>
    </template>
  </v-container>
</template>

<style scoped>
.transcript-text,
.summary-text {
  white-space: pre-wrap;
  word-break: break-word;
  font-size: 14px;
}
</style>
