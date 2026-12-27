<script setup>
import { computed, onBeforeUnmount, onMounted, ref } from 'vue'
import LayoutBareV2 from '@/Layouts/LayoutBareV2.vue'
import { Head, router } from '@inertiajs/vue3'
import { useLocale } from '@/composables/useLocale'

const { tr } = useLocale()

const props = defineProps({
  jobId: { type: Number, required: true },
  jobType: { type: String, required: true },
})

const job = ref(null)
const loading = ref(true)
const failed = ref(false)
let poller = null

const POLL_MS = 4000

const typeLabels = {
  nutrition_weekly_plan: tr('Plan Nutricional Semanal'),
}
const jobTypeLabel = computed(() => typeLabels[props.jobType] ?? tr('Tarea'))

const progressPct = computed(() => {
  if (!job.value?.progress) return 0
  const { current, total } = job.value.progress
  if (!total) return 0
  return Math.min(100, Math.round((current / total) * 100))
})
const isQueued = computed(() => job.value?.status === 'queued')
const isRunning = computed(() => job.value?.status === 'running')
const isDone = computed(() => job.value?.status === 'done')
const isFailed = computed(() => job.value?.status === 'failed')

async function fetchStatus() {
  try {
    const res = await window.axios.get('/nutrition/jobs/' + props.jobId + '/status')
    job.value = res.data
    failed.value = false
    if (isDone.value || isFailed.value) stopPolling()
  } catch (e) {
    failed.value = true
  } finally {
    loading.value = false
  }
}

function startPolling() {
  if (poller) return
  poller = setInterval(fetchStatus, POLL_MS)
}
function stopPolling() {
  if (poller) clearInterval(poller); poller = null
}

function goToPlan() {
  const planId = job.value?.result?.plan_id
  if (!planId) return
  router.visit('/v2/settings/diets/plans')
}
function viewPdf() {
  const planId = job.value?.result?.plan_id
  if (!planId) return
  window.open('/nutrition/plans/' + planId + '/pdf', '_blank')
}
function closeTab() {
  window.close()
}

/* WhatsApp share (only when job is done) */
const showWhatsapp = ref(false)
const whatsappLoading = ref(false)
const whatsappData = ref(null)
const whatsappPhone = ref('')
const whatsappName = ref('')

async function openWhatsapp() {
  const planId = job.value?.result?.plan_id
  if (!planId) return
  whatsappData.value = null
  whatsappPhone.value = ''
  whatsappName.value = ''
  whatsappLoading.value = true
  showWhatsapp.value = true
  try {
    const res = await window.axios.post('/nutrition/plans/' + planId + '/whatsapp-link')
    whatsappData.value = res.data
    whatsappPhone.value = (res.data.patient_phone || '').replace(/\D/g, '')
    whatsappName.value = res.data.patient_name || ''
  } catch (e) {
    showWhatsapp.value = false
    alert(e.response?.data?.message || tr('No se pudo generar el enlace.'))
  } finally {
    whatsappLoading.value = false
  }
}
function sendWhatsapp() {
  if (!whatsappPhone.value || !whatsappData.value) return
  const phone = whatsappPhone.value.replace(/\D/g, '')
  const lada = phone.startsWith('52') ? phone : ('52' + phone)
  const nombre = whatsappName.value.trim() || 'paciente'
  const doctor = whatsappData.value.doctor_name || 'tu médico'
  const startStr = whatsappData.value.plan_starts_on || ''
  const endStr = whatsappData.value.plan_ends_on || ''
  const url = whatsappData.value.pdf_url
  const expires = whatsappData.value.expires_at_human || ''
  const text = `Hola ${nombre}, te comparto tu plan nutricional` +
    (startStr && endStr ? ` (del ${startStr} al ${endStr})` : '') +
    ` elaborado por ${doctor}:\n\n${url}\n\nEste enlace estará disponible hasta el ${expires}. Si lo necesitas después, avísame para enviarte uno nuevo.`
  window.open(`https://wa.me/${lada}?text=${encodeURIComponent(text)}`, '_blank', 'noopener,noreferrer')
  showWhatsapp.value = false
}

onMounted(() => { fetchStatus(); startPolling() })
onBeforeUnmount(() => stopPolling())
</script>

<template>
  <Head title="Generando..." />
  <LayoutBareV2>
    <v-card max-width="640" rounded="xl" elevation="2" class="pa-6" style="width: 100%">
      <!-- Loading initial -->
      <div v-if="loading" class="text-center pa-6">
        <v-progress-circular indeterminate color="primary" size="48" />
        <p class="mt-4 text-body-2 text-medium-emphasis">Conectando...</p>
      </div>

      <!-- Queued or Running -->
      <div v-else-if="isQueued || isRunning">
        <div class="d-flex align-center ga-3 mb-4">
          <v-avatar color="warning" size="44">
            <v-icon icon="mdi-creation" size="28" />
          </v-avatar>
          <div>
            <div class="text-h6 font-weight-bold">Generando {{ jobTypeLabel }}</div>
            <div class="text-caption text-medium-emphasis">
              Puedes cerrar esta pestaña — el trabajo continúa en segundo plano.
            </div>
          </div>
        </div>

        <v-alert
          v-if="isQueued"
          type="info"
          variant="tonal"
          density="compact"
          rounded="lg"
          class="mb-3"
          icon="mdi-clock-outline"
        >
          En cola, esperando al worker...
        </v-alert>

        <div class="mb-2 d-flex justify-space-between align-center">
          <span class="text-body-2 font-weight-medium">{{ job?.current_step ?? 'Preparando...' }}</span>
          <span class="text-caption text-medium-emphasis">
            {{ job?.progress?.current ?? 0 }} / {{ job?.progress?.total ?? 0 }}
          </span>
        </div>
        <v-progress-linear :model-value="progressPct" color="warning" height="14" rounded striped />

        <v-alert
          type="info"
          variant="tonal"
          density="compact"
          rounded="lg"
          class="mt-4"
          icon="mdi-information"
        >
          Estamos generando el plan, las recetas, las imágenes con IA y el PDF.
          Esto puede tardar entre <strong>5 y 20 minutos</strong> (la mayor parte del tiempo
          se va en generar una imagen por cada receta con IA).
        </v-alert>

        <div v-if="failed" class="mt-3 text-caption text-error">
          No se pudo obtener el estado. Reintentando...
        </div>
      </div>

      <!-- Done -->
      <div v-else-if="isDone">
        <div class="d-flex align-center ga-3 mb-4">
          <v-avatar color="success" size="44">
            <v-icon icon="mdi-check-bold" size="28" />
          </v-avatar>
          <div>
            <div class="text-h6 font-weight-bold">¡Plan generado!</div>
            <div class="text-caption text-medium-emphasis">
              El plan se guardó en Planes Guardados y en Archivos del Médico.
              <span v-if="job?.result?.patient_id"> También está vinculado al expediente del paciente.</span>
            </div>
          </div>
        </div>

        <div class="d-flex flex-column ga-2">
          <v-btn color="primary" variant="flat" prepend-icon="mdi-file-pdf-box" size="large" @click="viewPdf">
            Ver / Imprimir PDF
          </v-btn>
          <v-btn color="success" variant="flat" prepend-icon="mdi-whatsapp" @click="openWhatsapp">
            Enviar por WhatsApp
          </v-btn>
          <v-btn color="primary" variant="outlined" prepend-icon="mdi-format-list-bulleted" @click="goToPlan">
            Ir a Planes Guardados
          </v-btn>
          <v-btn variant="text" @click="closeTab">Cerrar pestaña</v-btn>
        </div>
      </div>

      <!-- Failed -->
      <div v-else-if="isFailed">
        <div class="d-flex align-center ga-3 mb-4">
          <v-avatar color="error" size="44">
            <v-icon icon="mdi-alert" size="28" />
          </v-avatar>
          <div>
            <div class="text-h6 font-weight-bold">Algo falló</div>
            <div class="text-caption text-medium-emphasis">
              El plan no se completó. Detalles abajo.
            </div>
          </div>
        </div>
        <v-alert type="error" variant="tonal" rounded="lg" class="mb-3" icon="mdi-bug">
          <div class="text-body-2 font-weight-medium">{{ job?.error_message ?? 'Error desconocido' }}</div>
        </v-alert>
        <v-btn color="primary" variant="flat" prepend-icon="mdi-arrow-left" @click="router.visit('/v2/settings/diets/recipes')">
          Volver e intentar de nuevo
        </v-btn>
      </div>
    </v-card>

    <!-- WhatsApp Dialog (sibling of v-card, outside the v-if chain) -->
    <v-dialog v-model="showWhatsapp" max-width="520" persistent>
      <v-card rounded="xl">
        <v-card-title class="d-flex align-center ga-3 pa-4">
          <v-avatar color="success" size="40"><v-icon icon="mdi-whatsapp" /></v-avatar>
          <div>
            <div class="text-h6 font-weight-bold">Enviar por WhatsApp</div>
            <div class="text-caption text-medium-emphasis">El enlace expira en 4 días.</div>
          </div>
        </v-card-title>
        <v-card-text>
          <div v-if="whatsappLoading" class="text-center pa-6">
            <v-progress-circular indeterminate color="success" />
            <p class="mt-3 text-caption text-medium-emphasis">Generando enlace seguro...</p>
          </div>
          <div v-else-if="whatsappData">
            <v-text-field v-model="whatsappName" label="Nombre del destinatario" variant="outlined" density="compact" hide-details class="mb-3" />
            <v-text-field v-model="whatsappPhone" label="Teléfono (10 dígitos sin lada, o con 52)" variant="outlined" density="compact" hide-details prepend-inner-icon="mdi-phone" placeholder="Ej: 6141234567" class="mb-3" />
            <v-alert type="info" variant="tonal" density="compact" rounded="lg" icon="mdi-clock-outline">
              <div class="text-caption">
                <strong>Vigencia del enlace:</strong> hasta el {{ whatsappData.expires_at_human }}.
                Después de esa fecha tendrás que enviar uno nuevo.
              </div>
            </v-alert>
          </div>
        </v-card-text>
        <v-card-actions class="pa-4">
          <v-spacer />
          <v-btn variant="text" @click="showWhatsapp = false">Cancelar</v-btn>
          <v-btn color="success" variant="flat" prepend-icon="mdi-whatsapp" :disabled="!whatsappPhone || whatsappLoading" @click="sendWhatsapp">Abrir WhatsApp</v-btn>
        </v-card-actions>
      </v-card>
    </v-dialog>
  </LayoutBareV2>
</template>
