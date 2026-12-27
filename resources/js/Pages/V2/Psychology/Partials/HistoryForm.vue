<script setup>
import { useForm } from '@inertiajs/vue3'
import { useSnackbar } from '@/composables/useSnackbar'
import { useLocale } from '@/composables/useLocale'

const { tr } = useLocale()

const props = defineProps({
  patient: { type: Object, required: true },
  history: { type: Object, default: null },
})

const snackbar = useSnackbar()

const form = useForm({
  family_history: props.history?.family_history || '',
  medical_history: props.history?.medical_history || '',
  substance_use: props.history?.substance_use || '',
  social_history: props.history?.social_history || '',
})

const fields = [
  { key: 'family_history', label: tr('Antecedentes Heredofamiliares'), icon: 'mdi-family-tree' },
  { key: 'medical_history', label: tr('Antecedentes Personales Patologicos'), icon: 'mdi-hospital-box-outline' },
  { key: 'substance_use', label: tr('Uso de Sustancias (Alcohol, Tabaco, Drogas)'), icon: 'mdi-flask-outline' },
  { key: 'social_history', label: tr('Historia Social / Antecedentes No Patologicos'), icon: 'mdi-account-group-outline' },
]

function submit() {
  form.post(route('clinical.psychology.history.store', props.patient.id), {
    preserveScroll: true,
    onSuccess: () => snackbar.showSuccess(tr('Historia guardada')),
    onError: () => snackbar.showError(tr('No se pudo guardar')),
  })
}
</script>

<template>
  <v-card rounded="xl" elevation="0" border>
    <v-card-title class="text-subtitle-1 font-weight-bold">
      Historia Clinica Psicologica (NOM-004)
    </v-card-title>
    <v-card-subtitle>
      Antecedentes personales y familiares relevantes para el tratamiento psicologico.
    </v-card-subtitle>

    <v-card-text class="pa-4">
      <v-form @submit.prevent="submit">
        <div class="d-flex flex-column ga-4">
          <div v-for="field in fields" :key="field.key">
            <div class="d-flex align-center ga-2 mb-2">
              <v-icon :icon="field.icon" size="18" color="primary" />
              <span class="text-subtitle-2 font-weight-medium">{{ field.label }}</span>
            </div>
            <v-textarea
              v-model="form[field.key]"
              variant="outlined"
              rows="3"
              :error-messages="form.errors[field.key]"
            />
          </div>

          <div class="d-flex justify-end">
            <v-btn
              color="primary"
              variant="flat"
              type="submit"
              prepend-icon="mdi-content-save"
              :loading="form.processing"
            >
              Guardar Historia
            </v-btn>
          </div>
        </div>
      </v-form>
    </v-card-text>
  </v-card>
</template>
