<script setup>
import { ref, reactive } from 'vue'
import { useSnackbar } from '@/composables/useSnackbar'
import { useLocale } from '@/composables/useLocale'

const { tr } = useLocale()

const props = defineProps({
  modelValue: { type: Boolean, default: false },
  patientId: { type: [Number, String], default: null },
})

const emit = defineEmits(['update:modelValue'])

const snackbar = useSnackbar()
const saving = ref(false)
const errors = ref({})

const form = reactive({
  tax_id: '',
  legal_name: '',
  tax_regimen: null,
  zip_code: '',
  email: '',
  address: '',
})

const taxRegimens = [
  { title: '601 - General de Ley Personas Morales', value: '601' },
  { title: '603 - Personas Morales con Fines no Lucrativos', value: '603' },
  { title: '605 - Sueldos y Salarios e Ingresos Asimilados a Salarios', value: '605' },
  { title: '606 - Arrendamiento', value: '606' },
  { title: '607 - Regimen de Enajenacion o Adquisicion de Bienes', value: '607' },
  { title: '608 - Demas ingresos', value: '608' },
  { title: '610 - Residentes en el Extranjero sin Establecimiento Permanente en Mexico', value: '610' },
  { title: '611 - Ingresos por Dividendos (socios y accionistas)', value: '611' },
  { title: '612 - Personas Fisicas con Actividades Empresariales y Profesionales', value: '612' },
  { title: '614 - Ingresos por intereses', value: '614' },
  { title: '615 - Regimen de los ingresos por obtencion de premios', value: '615' },
  { title: '616 - Sin obligaciones fiscales', value: '616' },
  { title: '620 - Sociedades Cooperativas de Produccion que optan por diferir sus ingresos', value: '620' },
  { title: '621 - Incorporacion Fiscal', value: '621' },
  { title: '622 - Actividades Agricolas, Ganaderas, Silvicolas y Pesqueras', value: '622' },
  { title: '623 - Opcional para Grupos de Sociedades', value: '623' },
  { title: '624 - Coordinados', value: '624' },
  { title: '625 - Regimen de las Actividades Empresariales con ingresos a traves de Plataformas Tecnologicas', value: '625' },
  { title: '626 - Regimen Simplificado de Confianza', value: '626' },
]

function loadProfile() {
  if (!props.patientId) return
  axios.get(route('clinical.patients.tax-profiles.index', props.patientId))
    .then(response => {
      if (response.data.taxProfile) {
        Object.assign(form, response.data.taxProfile)
      } else {
        resetForm()
      }
    })
    .catch(() => {})
  errors.value = {}
}

function resetForm() {
  form.tax_id = ''
  form.legal_name = ''
  form.tax_regimen = null
  form.zip_code = ''
  form.email = ''
  form.address = ''
}

function close() {
  emit('update:modelValue', false)
  resetForm()
  errors.value = {}
}

function save() {
  if (!props.patientId) return
  errors.value = {}
  saving.value = true

  axios.post(route('clinical.patients.tax-profiles.store', props.patientId), { ...form })
    .then(() => {
      snackbar.showSuccess(tr('Datos fiscales guardados exitosamente'))
      close()
    })
    .catch(error => {
      if (error.response?.status === 422) errors.value = error.response.data.errors || {}
      snackbar.showError(tr('Error al guardar los datos fiscales'))
    })
    .finally(() => { saving.value = false })
}
</script>

<template>
  <v-dialog :model-value="modelValue" @update:model-value="$emit('update:modelValue', $event)" max-width="600" persistent @after-enter="loadProfile">
    <v-card rounded="xl">
      <v-card-title class="text-h6">Datos de Facturacion</v-card-title>
      <v-card-text class="pa-4">
        <v-text-field
          v-model="form.tax_id"
          label="RFC *"
          variant="outlined"
          density="compact"
          placeholder="XAXX010101000"
          maxlength="13"
          :error-messages="errors.tax_id"
          class="mb-3"
        />
        <v-text-field
          v-model="form.legal_name"
          label="Razon Social *"
          variant="outlined"
          density="compact"
          :error-messages="errors.legal_name"
          class="mb-3"
        />
        <v-select
          v-model="form.tax_regimen"
          :items="taxRegimens"
          label="Regimen Fiscal *"
          variant="outlined"
          density="compact"
          :error-messages="errors.tax_regimen"
          class="mb-3"
        />
        <v-row dense class="mb-3">
          <v-col cols="6">
            <v-text-field
              v-model="form.zip_code"
              label="Codigo Postal *"
              variant="outlined"
              density="compact"
              maxlength="5"
              :error-messages="errors.zip_code"
            />
          </v-col>
          <v-col cols="6">
            <v-text-field
              v-model="form.email"
              label="Email para Facturacion"
              type="email"
              variant="outlined"
              density="compact"
            />
          </v-col>
        </v-row>
        <v-textarea
          v-model="form.address"
          label="Direccion Fiscal"
          variant="outlined"
          density="compact"
          rows="3"
        />
      </v-card-text>
      <v-card-actions class="pa-4 pt-0">
        <v-spacer />
        <v-btn variant="text" @click="close">Cancelar</v-btn>
        <v-btn color="success" variant="flat" :loading="saving" @click="save">Guardar Datos Fiscales</v-btn>
      </v-card-actions>
    </v-card>
  </v-dialog>
</template>
