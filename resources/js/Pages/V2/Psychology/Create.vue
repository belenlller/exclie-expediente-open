<script setup>
import { Head, useForm } from '@inertiajs/vue3'
import LayoutV2 from '@/Layouts/LayoutV2.vue'
import { useSnackbar } from '@/composables/useSnackbar'
import { useLocale } from '@/composables/useLocale'

const { tr, trEn } = useLocale()

const props = defineProps({
  patient: { type: Object, required: true },
})

const snackbar = useSnackbar()

const form = useForm({
  consultation_date: new Date().toISOString().slice(0, 16),
  subjective: '',
  objective: '',
  assessment: '',
  plan: '',
  confidential_alert: false,
  finalize: false,
})

function submit(finalize = false) {
  form.finalize = finalize
  form.post(route('v2.psychology.notes.store', props.patient.id), {
    onSuccess: () => snackbar.showSuccess(finalize ? tr('Nota finalizada') : tr('Borrador guardado')),
    onError: () => snackbar.showError(tr('No se pudo guardar la nota')),
  })
}

function patientName() {
  return `${props.patient.first_name} ${props.patient.last_name_paternal || props.patient.paternal_last_name || ''}`
}

const soapSections = [
  { key: 'subjective', label: tr('Subjetivo'), hint: tr('Motivo de consulta, Padecimiento actual'), icon: 'mdi-account-voice' },
  { key: 'objective', label: trEn('soap')('Objetivo'), hint: tr('Observacion, Examen mental'), icon: 'mdi-eye-outline' },
  { key: 'assessment', label: tr('Analisis / Diagnostico'), hint: tr('Impresion clinica'), icon: 'mdi-brain' },
  { key: 'plan', label: tr('Plan de Tratamiento'), hint: tr('Intervenciones, seguimiento'), icon: 'mdi-clipboard-list-outline' },
]
</script>

<template>
  <Head title="Nueva Sesión Psicológica" />
  <LayoutV2>
    <template #title>Nueva Nota</template>

    <h1 class="text-h5 font-weight-bold mb-1">Nueva Nota Psicologica</h1>
    <p class="text-body-2 text-medium-emphasis mb-6">{{ patientName() }}</p>

    <v-card rounded="xl" elevation="0" border>
      <v-card-text class="pa-6">
        <v-form @submit.prevent="submit(false)">
          <div class="d-flex flex-column ga-5">
            <!-- Date -->
            <v-text-field
              v-model="form.consultation_date"
              label="Fecha y Hora"
              type="datetime-local"
              variant="outlined"
              :error-messages="form.errors.consultation_date"
            />

            <!-- SOAP sections -->
            <div v-for="section in soapSections" :key="section.key">
              <div class="d-flex align-center ga-2 mb-2">
                <v-icon :icon="section.icon" size="20" color="primary" />
                <span class="text-subtitle-2 font-weight-bold">{{ section.label }}</span>
              </div>
              <v-textarea
                v-model="form[section.key]"
                :placeholder="section.hint"
                variant="outlined"
                rows="4"
                :error-messages="form.errors[section.key]"
              />
            </div>

            <!-- Confidential -->
            <v-checkbox
              v-model="form.confidential_alert"
              label="Contiene datos altamente sensibles (Restringir acceso)"
              color="warning"
              hide-details
            />

            <!-- Actions -->
            <div class="d-flex justify-end ga-2 mt-2">
              <v-btn
                variant="outlined"
                prepend-icon="mdi-content-save-outline"
                :loading="form.processing && !form.finalize"
                :disabled="form.processing"
                @click="submit(false)"
              >
                Guardar Borrador
              </v-btn>
              <v-btn
                color="success"
                variant="flat"
                prepend-icon="mdi-check-circle"
                :loading="form.processing && form.finalize"
                :disabled="form.processing"
                @click="submit(true)"
              >
                Finalizar Nota
              </v-btn>
            </div>
          </div>
        </v-form>
      </v-card-text>
    </v-card>
  </LayoutV2>
</template>
