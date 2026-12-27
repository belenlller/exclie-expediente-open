<script setup>
import { ref, reactive } from 'vue'
import { useSnackbar } from '@/composables/useSnackbar'
import { useLocale } from '@/composables/useLocale'

const { tr } = useLocale()

const props = defineProps({
  modelValue: { type: Boolean, default: false },
  prospectName: { type: String, default: '' },
  phone: { type: String, default: '' },
})

const emit = defineEmits(['update:modelValue', 'patient-created'])

const snackbar = useSnackbar()
const saving = ref(false)
const errors = ref({})

const form = reactive({
  first_name: '',
  paternal_last_name: '',
  maternal_last_name: '',
  sex: null,
  mobile_phone: '',
  email: '',
})

function initForm() {
  const nameParts = props.prospectName.trim().split(' ')
  form.first_name = nameParts[0] || ''
  form.paternal_last_name = nameParts[1] || ''
  form.maternal_last_name = nameParts[2] || ''
  form.sex = null
  form.mobile_phone = props.phone || ''
  form.email = ''
  errors.value = {}
}

function close() {
  emit('update:modelValue', false)
}

function save() {
  errors.value = {}
  saving.value = true

  axios.post(route('v2.patients.store'), { ...form })
    .then(response => {
      snackbar.showSuccess(tr('Paciente registrado exitosamente'))
      emit('patient-created', response.data.patient)
      close()
    })
    .catch(error => {
      if (error.response?.status === 422) errors.value = error.response.data.errors || {}
      snackbar.showError(tr('Error al registrar el paciente'))
    })
    .finally(() => { saving.value = false })
}

const sexOptions = [
  { title: tr('Masculino'), value: 'M' },
  { title: tr('Femenino'), value: 'F' },
]
</script>

<template>
  <v-dialog :model-value="modelValue" @update:model-value="$emit('update:modelValue', $event)" max-width="500" persistent @after-enter="initForm">
    <v-card rounded="xl">
      <v-card-title class="text-h6">Registro Rapido de Paciente</v-card-title>
      <v-card-text class="pa-4">
        <v-text-field
          v-model="form.first_name"
          label="Nombre(s) *"
          variant="outlined"
          density="compact"
          :error-messages="errors.first_name"
          class="mb-3"
        />
        <v-row dense class="mb-3">
          <v-col cols="6">
            <v-text-field
              v-model="form.paternal_last_name"
              label="Apellido Paterno *"
              variant="outlined"
              density="compact"
              :error-messages="errors.paternal_last_name"
            />
          </v-col>
          <v-col cols="6">
            <v-text-field
              v-model="form.maternal_last_name"
              label="Apellido Materno"
              variant="outlined"
              density="compact"
            />
          </v-col>
        </v-row>
        <v-row dense class="mb-3">
          <v-col cols="6">
            <v-select
              v-model="form.sex"
              :items="sexOptions"
              label="Sexo *"
              variant="outlined"
              density="compact"
              :error-messages="errors.sex"
            />
          </v-col>
          <v-col cols="6">
            <v-text-field
              v-model="form.mobile_phone"
              label="Telefono *"
              variant="outlined"
              density="compact"
              :error-messages="errors.mobile_phone"
            />
          </v-col>
        </v-row>
        <v-text-field
          v-model="form.email"
          label="Email"
          type="email"
          variant="outlined"
          density="compact"
        />
      </v-card-text>
      <v-card-actions class="pa-4 pt-0">
        <v-spacer />
        <v-btn variant="text" @click="close">Cancelar</v-btn>
        <v-btn color="success" variant="flat" :loading="saving" @click="save">Crear Paciente</v-btn>
      </v-card-actions>
    </v-card>
  </v-dialog>
</template>
