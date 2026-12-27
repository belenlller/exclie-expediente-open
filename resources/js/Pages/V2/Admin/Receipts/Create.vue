<script setup>
import { ref, computed, onMounted } from 'vue'
import { Head, useForm, router } from '@inertiajs/vue3'
import LayoutV2 from '@/Layouts/LayoutV2.vue'
import ItemsTable from './Partials/ItemsTable.vue'
import { useSnackbar } from '@/composables/useSnackbar'
import { useLocale } from '@/composables/useLocale'

const { tr } = useLocale()

const props = defineProps({
  prefilledData: { type: Object, default: () => ({}) },
  paymentMethods: { type: Array, default: () => [] },
  services: { type: Array, default: () => [] },
})

const snackbar = useSnackbar()

const form = useForm({
  patient_id: props.prefilledData?.patient_id || null,
  consultation_id: props.prefilledData?.consultation_id || null,
  // Fecha local (no toISOString: en UTC-6/7 después de las 6pm marcaría mañana)
  issued_at: new Intl.DateTimeFormat('en-CA').format(new Date()),
  payment_method: props.paymentMethods?.[0] || 'Efectivo',
  notes: props.prefilledData?.notes || '',
  items: props.prefilledData?.items || [],
})

const patientRef = ref(null)
const hasPrefilledPatient = computed(() => !!props.prefilledData?.patient)
const patientSuggestions = ref([])
const searchingPatients = ref(false)

onMounted(() => {
  if (props.prefilledData?.patient) {
    const p = props.prefilledData.patient
    patientRef.value = {
      ...p,
      full_name: (p.full_name || [p.first_name, p.paternal_last_name, p.maternal_last_name].filter(Boolean).join(' ')).trim(),
    }
    form.patient_id = p.id
  } else if (form.patient_id) {
    fetch(route('api.patients.get', { patient: form.patient_id }))
      .then((r) => r.ok ? r.json() : null)
      .then((p) => {
        if (!p) return
        patientRef.value = {
          ...p,
          full_name: (p.full_name || [p.first_name, p.paternal_last_name, p.maternal_last_name].filter(Boolean).join(' ')).trim(),
        }
      })
      .catch(() => {})
  }
})

async function searchPatients(query) {
  if (!query || query.length < 2) {
    patientSuggestions.value = []
    return
  }
  searchingPatients.value = true
  try {
    const response = await fetch(route('api.patients.search', { query }))
    const data = await response.json()
    patientSuggestions.value = data.map((p) => ({
      ...p,
      full_name: (p.full_name || p.name || [p.first_name, p.paternal_last_name, p.maternal_last_name].filter(Boolean).join(' ')).trim(),
    }))
  } catch {
    patientSuggestions.value = []
  } finally {
    searchingPatients.value = false
  }
}

function onPatientSelect(val) {
  if (val && typeof val === 'object') {
    patientRef.value = val
    form.patient_id = val.id
  }
}

const totalAmount = computed(() =>
  form.items.reduce((sum, item) => sum + (Number(item?.quantity || 0) * Number(item?.unit_price || 0)), 0),
)

function formatPrice(value) {
  return new Intl.NumberFormat('es-MX', { style: 'currency', currency: 'MXN' }).format(value)
}

function validate() {
  if (!form.patient_id) {
    snackbar.showError(tr('Selecciona un paciente'))
    return false
  }
  if (!form.items.length) {
    snackbar.showError(tr('Agrega al menos un concepto'))
    return false
  }
  if (!form.payment_method) {
    snackbar.showError(tr('Selecciona la forma de pago'))
    return false
  }
  for (const item of form.items) {
    if (!item.description?.trim()) {
      snackbar.showError(tr('Todos los conceptos deben tener descripcion'))
      return false
    }
    if (item.quantity <= 0) {
      snackbar.showError(tr('La cantidad debe ser mayor a 0'))
      return false
    }
  }
  return true
}

function submit() {
  if (!validate()) return
  form.post(route('v2.admin.receipts.store'), {
    onSuccess: () => snackbar.showSuccess(tr('Recibo generado exitosamente')),
    onError: () => snackbar.showError(tr('Verifica los datos ingresados')),
  })
}

function cancel() {
  router.visit(route('v2.admin.receipts.index'))
}
</script>

<template>
  <LayoutV2>
    <Head title="Nuevo Recibo" />
    <template #title>Nuevo Recibo</template>

    <h1 class="text-h5 font-weight-bold mb-6">Nuevo Recibo de Honorarios</h1>

    <!-- Header Card -->
    <v-card rounded="xl" elevation="0" border class="mb-4">
      <v-card-title class="text-subtitle-1 font-weight-bold">Cabecera del Recibo</v-card-title>
      <v-card-text>
        <v-row>
          <v-col cols="12" md="8">
            <v-text-field
              v-if="hasPrefilledPatient"
              :model-value="patientRef?.full_name"
              label="Paciente"
              variant="outlined"
              disabled
            />
            <v-autocomplete
              v-else
              v-model="patientRef"
              :items="patientSuggestions"
              item-title="full_name"
              return-object
              label="Paciente *"
              variant="outlined"
              placeholder="Buscar paciente..."
              :loading="searchingPatients"
              :error-messages="form.errors.patient_id"
              @update:search="searchPatients"
              @update:model-value="onPatientSelect"
            />
          </v-col>
          <v-col cols="12" md="4">
            <v-text-field
              model-value="Automatico al guardar"
              label="Folio"
              variant="outlined"
              disabled
            />
          </v-col>
        </v-row>

        <v-row>
          <v-col cols="12" md="6">
            <v-text-field
              v-model="form.issued_at"
              label="Fecha de Emision *"
              type="date"
              variant="outlined"
              :error-messages="form.errors.issued_at"
            />
          </v-col>
          <v-col cols="12" md="6">
            <v-select
              v-model="form.payment_method"
              :items="paymentMethods"
              label="Forma de Pago *"
              variant="outlined"
              :error-messages="form.errors.payment_method"
            />
          </v-col>
        </v-row>
      </v-card-text>
    </v-card>

    <!-- Items Card -->
    <v-card rounded="xl" elevation="0" border class="mb-4">
      <v-card-title class="text-subtitle-1 font-weight-bold">Detalle de Conceptos</v-card-title>
      <v-card-text>
        <ItemsTable v-model="form.items" :services="services" />

        <v-divider class="my-4" color="success" thickness="2" />

        <div class="d-flex justify-end align-center">
          <span class="text-h6 mr-4">Total:</span>
          <span class="text-h4 font-weight-bold text-success">{{ formatPrice(totalAmount) }}</span>
        </div>
      </v-card-text>
    </v-card>

    <!-- Notes Card -->
    <v-card rounded="xl" elevation="0" border class="mb-4">
      <v-card-title class="text-subtitle-1 font-weight-bold">Notas Adicionales</v-card-title>
      <v-card-text>
        <v-textarea
          v-model="form.notes"
          variant="outlined"
          rows="4"
          placeholder="Notas que apareceran en el PDF (opcional)"
        />
      </v-card-text>
    </v-card>

    <!-- Actions -->
    <div class="d-flex justify-end ga-2">
      <v-btn variant="outlined" @click="cancel">Cancelar</v-btn>
      <v-btn
        color="primary"
        variant="flat"
        prepend-icon="mdi-check"
        :loading="form.processing"
        :disabled="totalAmount === 0"
        @click="submit"
      >
        Generar Recibo
      </v-btn>
    </div>
  </LayoutV2>
</template>
