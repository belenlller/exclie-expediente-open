<script setup>
import { ref, computed, watch } from 'vue'
import { Head, router } from '@inertiajs/vue3'
import LayoutV2 from '@/Layouts/LayoutV2.vue'
import { useSnackbar } from '@/composables/useSnackbar'
import { useConfirmDialog } from '@/composables/useConfirmDialog'
import { useLocale } from '@/composables/useLocale'

const { tr } = useLocale()

defineOptions({ layout: LayoutV2 })

const props = defineProps({
  resource: Object,
  patients: { type: Array, default: () => [] },
  consultationsByPatient: { type: Object, default: () => ({}) },
})

const { showSuccess, showError } = useSnackbar()
const { confirmDelete } = useConfirmDialog()

// --- Categorías ---
const categoryLabels = {
  diet: tr('Dieta'),
  recommendation: tr('Recomendación'),
  format: tr('Formato'),
  template: tr('Plantilla'),
  indication: tr('Indicación'),
  letter: tr('Carta Médica'),
  other: tr('Otro'),
}

const categoryColors = {
  diet: 'success',
  recommendation: 'info',
  format: 'warning',
  template: 'secondary',
  indication: 'primary',
  letter: 'primary',
  other: 'default',
}

// --- Apply to Patient Dialog ---
const showApplyDialog = ref(false)
const applyForm = ref({
  patient_id: null,
  consultation_id: null,
  custom_notes: '',
})
const applyLoading = ref(false)

const consultationOptions = computed(() => {
  const pid = applyForm.value.patient_id
  if (!pid) return []
  return props.consultationsByPatient[String(pid)]
    || props.consultationsByPatient[pid]
    || []
})

watch(() => applyForm.value.patient_id, () => {
  applyForm.value.consultation_id = null
})

function applyToPatient() {
  applyLoading.value = true
  router.post(route('clinical.doctor-resources.apply', props.resource.id), applyForm.value, {
    onSuccess: () => {
      showApplyDialog.value = false
      applyForm.value = { patient_id: null, consultation_id: null, custom_notes: '' }
      showSuccess(tr('Recurso aplicado al paciente'))
    },
    onError: () => showError(tr('No se pudo aplicar el recurso')),
    onFinish: () => { applyLoading.value = false },
  })
}

// --- Delete ---
async function handleDelete() {
  const confirmed = await confirmDelete(props.resource.name)
  if (!confirmed) return

  router.delete(route('clinical.doctor-resources.destroy', props.resource.id), {
    onSuccess: () => showSuccess(tr('Recurso eliminado')),
    onError: () => showError(tr('No se pudo eliminar')),
  })
}

// --- Helpers ---
function getPatientDisplayName(app) {
  return app?.patient?.full_name?.trim()
    || [app?.patient?.first_name, app?.patient?.paternal_last_name, app?.patient?.maternal_last_name].filter(Boolean).join(' ')
    || tr('Paciente')
}

function formatDate(dateStr) {
  return new Date(dateStr).toLocaleDateString('es-MX', {
    year: 'numeric', month: 'short', day: 'numeric',
  })
}
</script>

<template>
  <Head :title="resource.name" />

  <!-- Header -->
  <div class="d-flex align-center justify-space-between flex-wrap ga-3 mb-6">
    <div class="d-flex align-center ga-3">
      <v-btn
        icon="mdi-arrow-left"
        variant="text"
        @click="router.visit(route('v2.clinical.doctor-resources.index'))"
      />
      <div>
        <h1 class="text-h5 font-weight-bold">{{ resource.name }}</h1>
        <p class="text-body-2 text-medium-emphasis ma-0">Detalle del recurso médico</p>
      </div>
    </div>

    <div class="d-flex ga-2">
      <v-btn
        color="success"
        variant="flat"
        prepend-icon="mdi-account-plus"
        @click="showApplyDialog = true"
      >
        Aplicar a Paciente
      </v-btn>
      <v-btn
        color="warning"
        variant="tonal"
        prepend-icon="mdi-pencil"
        @click="router.visit(route('v2.clinical.doctor-resources.edit', resource.id))"
      >
        Editar
      </v-btn>
      <v-btn
        color="error"
        variant="tonal"
        prepend-icon="mdi-delete"
        @click="handleDelete"
      >
        Eliminar
      </v-btn>
    </div>
  </div>

  <v-row>
    <!-- Contenido principal -->
    <v-col cols="12" lg="8">
      <v-card rounded="xl" elevation="0" border>
        <v-card-text class="pa-6">
          <!-- Categoría + estado -->
          <div class="d-flex align-center ga-3 mb-4">
            <v-chip
              :color="categoryColors[resource.category] || 'default'"
              variant="tonal"
            >
              {{ categoryLabels[resource.category] || resource.category }}
            </v-chip>
            <v-chip v-if="!resource.is_active" color="error" variant="tonal" size="small">
              Inactivo
            </v-chip>
          </div>

          <!-- Descripción -->
          <p v-if="resource.description" class="text-body-1 text-medium-emphasis mb-6">
            {{ resource.description }}
          </p>

          <!-- Contenido de texto -->
          <v-card v-if="resource.content" variant="tonal" rounded="lg" class="mb-4">
            <v-card-title class="text-subtitle-1">Contenido</v-card-title>
            <v-card-text class="whitespace-pre-wrap">{{ resource.content }}</v-card-text>
          </v-card>

          <!-- Archivo adjunto -->
          <v-card v-if="resource.file" variant="outlined" rounded="lg">
            <v-card-title class="text-subtitle-1">Archivo Adjunto</v-card-title>
            <v-card-text>
              <div class="d-flex align-center ga-3">
                <v-icon icon="mdi-file-pdf-box" color="error" size="40" />
                <div>
                  <div class="font-weight-medium">{{ resource.file.original_name }}</div>
                  <a
                    :href="route('files.download', resource.file.id)"
                    target="_blank"
                    class="text-primary text-decoration-none"
                  >
                    Descargar archivo
                  </a>
                </div>
              </div>
            </v-card-text>
          </v-card>
        </v-card-text>
      </v-card>
    </v-col>

    <!-- Sidebar -->
    <v-col cols="12" lg="4">
      <!-- Info -->
      <v-card rounded="xl" elevation="0" border class="mb-4">
        <v-card-title class="text-subtitle-1">Información</v-card-title>
        <v-card-text>
          <v-list density="compact" class="pa-0">
            <v-list-item>
              <template #prepend><v-icon icon="mdi-account" size="20" class="mr-2" /></template>
              <v-list-item-subtitle>Creado por</v-list-item-subtitle>
              <v-list-item-title>{{ resource.user?.name || 'N/A' }}</v-list-item-title>
            </v-list-item>
            <v-list-item>
              <template #prepend><v-icon icon="mdi-calendar" size="20" class="mr-2" /></template>
              <v-list-item-subtitle>Creación</v-list-item-subtitle>
              <v-list-item-title>{{ formatDate(resource.created_at) }}</v-list-item-title>
            </v-list-item>
            <v-list-item>
              <template #prepend><v-icon icon="mdi-update" size="20" class="mr-2" /></template>
              <v-list-item-subtitle>Última actualización</v-list-item-subtitle>
              <v-list-item-title>{{ formatDate(resource.updated_at) }}</v-list-item-title>
            </v-list-item>
            <v-list-item>
              <template #prepend><v-icon icon="mdi-counter" size="20" class="mr-2" /></template>
              <v-list-item-subtitle>Veces utilizado</v-list-item-subtitle>
              <v-list-item-title class="text-h5 text-primary font-weight-bold">
                {{ resource.usage_count }}
              </v-list-item-title>
            </v-list-item>
          </v-list>
        </v-card-text>
      </v-card>

      <!-- Etiquetas -->
      <v-card v-if="resource.tags?.length" rounded="xl" elevation="0" border class="mb-4">
        <v-card-title class="text-subtitle-1">Etiquetas</v-card-title>
        <v-card-text>
          <div class="d-flex flex-wrap ga-2">
            <v-chip
              v-for="tag in resource.tags"
              :key="tag"
              color="info"
              variant="tonal"
              size="small"
            >
              {{ tag }}
            </v-chip>
          </div>
        </v-card-text>
      </v-card>

      <!-- Últimas aplicaciones -->
      <v-card v-if="resource.applications?.length" rounded="xl" elevation="0" border>
        <v-card-title class="text-subtitle-1">Últimas Aplicaciones</v-card-title>
        <v-card-text>
          <v-list density="compact" class="pa-0">
            <v-list-item
              v-for="app in resource.applications.slice(0, 5)"
              :key="app.id"
              class="px-0"
            >
              <v-list-item-title class="font-weight-medium">
                {{ getPatientDisplayName(app) }}
              </v-list-item-title>
              <v-list-item-subtitle>
                {{ formatDate(app.applied_at) }} por {{ app.applied_by_user?.name }}
              </v-list-item-subtitle>
            </v-list-item>
          </v-list>
        </v-card-text>
      </v-card>
    </v-col>
  </v-row>

  <!-- Dialog: Aplicar a Paciente -->
  <v-dialog v-model="showApplyDialog" max-width="520" persistent>
    <v-card rounded="xl">
      <v-card-title class="text-h6 pa-4">
        Aplicar Recurso a Paciente
      </v-card-title>

      <v-divider />

      <v-card-text class="pa-4">
        <!-- Info del recurso -->
        <v-card variant="tonal" color="info" rounded="lg" class="mb-4">
          <v-card-text class="py-3">
            <div class="font-weight-medium">{{ resource.name }}</div>
            <div class="text-caption">{{ categoryLabels[resource.category] || resource.category }}</div>
          </v-card-text>
        </v-card>

        <!-- Paciente -->
        <v-autocomplete
          v-model="applyForm.patient_id"
          label="Paciente *"
          variant="outlined"
          :items="patients"
          item-title="full_name"
          item-value="id"
          placeholder="Buscar paciente..."
          clearable
          no-data-text="No hay pacientes disponibles"
          class="mb-4"
        />

        <!-- Consulta -->
        <v-select
          v-model="applyForm.consultation_id"
          label="Consulta (opcional)"
          variant="outlined"
          :items="consultationOptions"
          item-title="label"
          item-value="id"
          placeholder="Seleccionar consulta"
          :disabled="!applyForm.patient_id"
          clearable
          no-data-text="No hay consultas para este paciente"
          class="mb-4"
        />

        <!-- Notas -->
        <v-textarea
          v-model="applyForm.custom_notes"
          label="Notas personalizadas"
          variant="outlined"
          rows="3"
          placeholder="Agregue notas específicas para este paciente..."
        />
      </v-card-text>

      <v-divider />

      <v-card-actions class="pa-4">
        <v-spacer />
        <v-btn variant="text" @click="showApplyDialog = false">Cancelar</v-btn>
        <v-btn
          color="success"
          variant="flat"
          prepend-icon="mdi-check"
          :loading="applyLoading"
          :disabled="!applyForm.patient_id"
          @click="applyToPatient"
        >
          Aplicar
        </v-btn>
      </v-card-actions>
    </v-card>
  </v-dialog>
</template>

<style scoped>
.whitespace-pre-wrap {
  white-space: pre-wrap;
}
</style>
