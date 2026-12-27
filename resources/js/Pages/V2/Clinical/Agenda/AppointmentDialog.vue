<script setup>
import { ref, computed, watch } from 'vue'
import { router, usePage } from '@inertiajs/vue3'
import axios from 'axios'
import MeetControl from '@/Components/Telemedicine/MeetControl.vue'
import { useSnackbar } from '@/composables/useSnackbar'
import { useConfirmDialog } from '@/composables/useConfirmDialog'
import { useLocale } from '@/composables/useLocale'

const { tr } = useLocale()

const props = defineProps({
  modelValue: { type: Boolean, default: false },
  appointmentTypes: { type: Array, default: () => [] },
  patients: { type: Array, default: () => [] },
  editingId: { type: [Number, String], default: null },
  initialForm: { type: Object, default: () => ({}) },
})

const emit = defineEmits(['update:modelValue', 'saved', 'deleted', 'open-register', 'open-billing', 'patient-updated'])

const snackbar = useSnackbar()
const confirmDialog = useConfirmDialog()
const page = usePage()

const saving = ref(false)
const updatingInOffice = ref(false)
const errors = ref({})
const filteredPatients = ref([])

const form = ref(getDefaultForm())

function getDefaultForm() {
  return {
    user_id: page.props.auth?.user?.id || null,
    appointment_type_id: null,
    patient_id: null,
    patient_name: '',
    date: '',
    startTime: '',
    endTime: '',
    status: 'scheduled',
    notes: '',
    phone: '',
    phone2: '',
    referred_by: '',
    cargo: '',
    age: '',
    selectedPatient: null,
    is_in_office: false,
    is_telemedicine: false,
    google_meet_link: null,
    google_event_id: null,
    consultation_id: null,
    cancellation_reason: '',
    reminder_sent_at: null,
    whatsapp_reminded_at: null,
    auto_closed: false,
  }
}

watch(() => props.initialForm, (val) => {
  if (val && Object.keys(val).length) {
    form.value = { ...getDefaultForm(), ...val }
  }
}, { immediate: true, deep: true })

const isProspect = computed(() => !form.value.patient_id && form.value.patient_name)

// Cancelación con motivo (2026-10-02): conserva la cita y, si estaba en Google
// Calendar, el backend elimina el evento.
const showCancelDialog = ref(false)
const cancelReason = ref('')
const canceling = ref(false)
const cancelError = ref('')
const isCanceled = computed(() => form.value.status === 'canceled')
const isAttended = computed(() => !!form.value.consultation_id || ['finished', 'completed'].includes(form.value.status))
const canCancel = computed(() => props.editingId && !isCanceled.value && !isAttended.value)

function formatReminderDate(iso) {
  if (!iso) return ''
  return new Date(iso).toLocaleString('es-MX', { day: 'numeric', month: 'short', hour: 'numeric', minute: '2-digit' })
}

function openCancel() {
  cancelReason.value = ''
  cancelError.value = ''
  showCancelDialog.value = true
}

function confirmCancel() {
  cancelError.value = ''
  if (cancelReason.value.trim().length < 3) {
    cancelError.value = tr('Indica el motivo de la cancelación.')
    return
  }
  canceling.value = true
  axios.post(route('clinical.appointments.cancel', props.editingId), { reason: cancelReason.value.trim() })
    .then(response => {
      showCancelDialog.value = false
      if (response.data.calendar_synced === false) {
        snackbar.showWarning(tr('Cita cancelada, pero no se pudo quitar de Google Calendar. Elimínala allá manualmente.'))
      } else {
        snackbar.showSuccess(response.data.calendar_synced ? tr('Cita cancelada y quitada de Google Calendar') : tr('Cita cancelada'))
      }
      close()
      emit('saved')
    })
    .catch(error => {
      cancelError.value = error.response?.data?.errors?.reason?.[0] || error.response?.data?.message || tr('No se pudo cancelar la cita')
    })
    .finally(() => { canceling.value = false })
}

const selectedPatientSummary = computed(() => {
  if (!form.value.patient_id) return null
  // El paciente seleccionado se guarda en form.value.selectedPatient cuando el usuario
  // lo elige del autocomplete async (ya no buscamos en props.patients).
  const patient = form.value.selectedPatient && typeof form.value.selectedPatient === 'object'
    ? form.value.selectedPatient
    : null
  return {
    name: form.value.patient_name || patient?.name || patient?.label || '',
    age: form.value.age || calculateAge(patient?.birth_date),
    curp: patient?.curp || '',
    phone: form.value.phone || patient?.mobile_phone || '',
    phone2: form.value.phone2 || patient?.home_phone || '',
    referred_by: form.value.referred_by || patient?.referred_by || '',
    cargo: form.value.cargo || '',
  }
})

let patientSearchTimer = null

function calculateAge(birthDateValue) {
  if (!birthDateValue) return ''
  // Evitar interpretación UTC de fechas solo-fecha (YYYY-MM-DD)
  const birthDate = (typeof birthDateValue === 'string' && !birthDateValue.includes('T') && !birthDateValue.includes(' '))
    ? new Date(birthDateValue + 'T00:00:00')
    : new Date(birthDateValue)
  if (Number.isNaN(birthDate.getTime())) return ''
  const today = new Date()
  let age = today.getFullYear() - birthDate.getFullYear()
  const monthDiff = today.getMonth() - birthDate.getMonth()
  if (monthDiff < 0 || (monthDiff === 0 && today.getDate() < birthDate.getDate())) age--
  return tr`${age} años`
}

function searchPatients(val) {
  const query = (val || '').trim()
  // Preservar el nombre como prospecto SOLO si hay texto y no hay paciente registrado.
  // Al perder foco, v-combobox/v-autocomplete pueden disparar este callback con val
  // vacío; en ese caso NO sobrescribimos patient_name (eso borraba el prospecto al
  // cambiar a otro campo del form).
  if (!form.value.patient_id && query) form.value.patient_name = val
  if (patientSearchTimer) clearTimeout(patientSearchTimer)
  if (query.length < 2) { filteredPatients.value = []; return }
  patientSearchTimer = setTimeout(async () => {
    try {
      const res = await axios.get('/api/patients/search', { params: { q: query, light: 1, limit: 20 } })
      filteredPatients.value = res.data.map(p => ({
        id: p.id,
        label: p.full_name,
        name: p.full_name,
        curp: p.curp,
        birth_date: p.birth_date,
        mobile_phone: p.mobile_phone,
        home_phone: p.home_phone || '',
        referred_by: '',
      }))
    } catch (e) {
      console.warn('Patient search error:', e)
      filteredPatients.value = []
    }
  }, 300)
}

function onPatientSelect(patient) {
  if (patient && typeof patient === 'object' && patient.id) {
    form.value.patient_id = patient.id
    form.value.patient_name = patient.name
    form.value.age = calculateAge(patient.birth_date)
    form.value.phone = patient.last_phone || patient.mobile_phone || form.value.phone || ''
    form.value.phone2 = patient.home_phone || form.value.phone2 || ''
    form.value.referred_by = patient.last_referred_by || patient.referred_by || form.value.referred_by || ''
    form.value.cargo = patient.last_cargo || form.value.cargo || ''
  }
}

// v-combobox emite un string cuando el usuario escribe texto libre (prospecto)
// o un objeto cuando selecciona uno del autocomplete. Discriminamos aquí.
function onPatientChange(value) {
  if (value === null || value === undefined || value === '') {
    handlePatientClear()
    return
  }
  if (typeof value === 'object' && value.id) {
    onPatientSelect(value)
    return
  }
  // Texto libre o item sin id → prospecto
  const text = typeof value === 'string' ? value : (value.label || value.name || '')
  form.value.patient_id = null
  form.value.patient_name = String(text).trim()
}

function handlePatientClear() {
  form.value.patient_id = null
  form.value.patient_name = ''
  form.value.age = ''
}

function selectType(type) {
  form.value.appointment_type_id = type.id
  applyDuration()
}

function applyDuration() {
  const selectedType = props.appointmentTypes.find(t => t.id === form.value.appointment_type_id)
  if (!selectedType || !form.value.startTime) return
  const [h, m] = form.value.startTime.split(':').map(Number)
  const end = new Date(2000, 0, 1, h, m + selectedType.duration)
  const eh = String(end.getHours()).padStart(2, '0')
  const em = String(end.getMinutes()).padStart(2, '0')
  if (!form.value.endTime) form.value.endTime = `${eh}:${em}`
}

watch(() => [form.value.appointment_type_id, form.value.startTime], () => {
  if (props.modelValue) applyDuration()
})

function combineDateAndTime(dateStr, timeStr) {
  if (!dateStr || !timeStr) return null
  return `${dateStr}T${timeStr}:00`
}

function close() {
  emit('update:modelValue', false)
  form.value = getDefaultForm()
  errors.value = {}
}

function save() {
  errors.value = {}
  saving.value = true

  let patientName = form.value.patient_name
  if (form.value.selectedPatient && typeof form.value.selectedPatient === 'object' && form.value.selectedPatient.id) {
    patientName = form.value.selectedPatient.name || form.value.selectedPatient.label
  } else if (typeof form.value.selectedPatient === 'string') {
    patientName = form.value.selectedPatient
  }

  const start = combineDateAndTime(form.value.date, form.value.startTime)
  const end = combineDateAndTime(form.value.date, form.value.endTime)

  const data = {
    user_id: form.value.user_id,
    appointment_type_id: form.value.appointment_type_id,
    patient_id: form.value.patient_id,
    patient_name: (patientName || '').trim(),
    start: start ? new Date(start).toISOString() : null,
    end: end ? new Date(end).toISOString() : null,
    status: form.value.status,
    notes: form.value.notes,
    phone: form.value.phone,
    phone2: form.value.phone2,
    referred_by: form.value.referred_by,
    cargo: form.value.cargo,
  }

  const request = props.editingId
    ? axios.put(route('clinical.appointments.update', props.editingId), data)
    : axios.post(route('clinical.appointments.store'), data)

  request
    .then(response => {
      snackbar.showSuccess(response.data.message)
      close()
      emit('saved')
    })
    .catch(error => {
      if (error.response?.status === 422) {
        errors.value = error.response.data.errors || {}
        snackbar.showError(error.response.data.message || tr('Error de validacion'))
      } else {
        snackbar.showError(tr('Error al guardar la cita'))
      }
    })
    .finally(() => { saving.value = false })
}

async function deleteAppointment() {
  if (!props.editingId) return
  const ok = await confirmDialog.confirm({ message: tr('¿Esta seguro de eliminar esta cita?') })
  if (!ok) return

  axios.delete(route('clinical.appointments.destroy', props.editingId))
    .then(() => {
      snackbar.showSuccess('Cita eliminada')
      close()
      emit('deleted')
    })
    .catch(() => { snackbar.showError(tr('Error al eliminar la cita')) })
}

function toggleInOffice() {
  if (!props.editingId) return
  updatingInOffice.value = true
  const previousValue = !form.value.is_in_office

  axios.patch(route('clinical.appointments.update-status', props.editingId), {
    is_in_office: form.value.is_in_office,
  })
    .then(response => { snackbar.showSuccess(response.data.message) })
    .catch(error => {
      form.value.is_in_office = previousValue
      snackbar.showError(error.response?.data?.message || tr('No se pudo actualizar el estado'))
    })
    .finally(() => { updatingInOffice.value = false })
}

function startConsultation() {
  if (!form.value.patient_id) {
    snackbar.showWarning(tr('Esta cita no tiene un paciente asignado.'))
    return
  }
  router.visit(route('v2.patients.consultations.create', {
    patient: form.value.patient_id,
    appointment_id: props.editingId,
  }))
}

function onMeetCreated(data) {
  form.value.google_meet_link = data.meet_link
  form.value.google_event_id = data.event_id
  form.value.is_telemedicine = true
  snackbar.showSuccess('Videollamada creada exitosamente')
}

function onMeetDeleted() {
  form.value.google_meet_link = null
  form.value.google_event_id = null
  form.value.is_telemedicine = false
  snackbar.showInfo('Videollamada eliminada')
}

function onMeetError(message) {
  snackbar.showError(message)
}
</script>

<template>
  <v-dialog :model-value="modelValue" @update:model-value="$emit('update:modelValue', $event)" max-width="760" persistent>
    <v-card rounded="xl">
      <v-card-title class="text-h6">Cita medica</v-card-title>
      <v-card-text class="pa-4">
        <!-- Estado de la cita: cancelada / atendida / falta / recordatorios -->
        <v-alert v-if="isCanceled" type="error" variant="tonal" density="compact" class="mb-3" icon="mdi-calendar-remove-outline">
          Cita cancelada{{ form.cancellation_reason ? ': ' + form.cancellation_reason : '' }}
        </v-alert>
        <v-alert v-else-if="form.status === 'no_show'" type="warning" variant="tonal" density="compact" class="mb-3" icon="mdi-account-off-outline">
          El paciente no se presentó{{ form.auto_closed ? ' (marcada automáticamente al día siguiente)' : '' }}.
        </v-alert>
        <v-alert v-else-if="form.consultation_id" type="success" variant="tonal" density="compact" class="mb-3" icon="mdi-stethoscope">
          Cita atendida: ya tiene consulta registrada.
        </v-alert>
        <div v-if="editingId && (form.reminder_sent_at || form.whatsapp_reminded_at)" class="d-flex flex-wrap ga-2 mb-3">
          <v-chip v-if="form.reminder_sent_at" size="small" variant="tonal" color="info" prepend-icon="mdi-email-check-outline">
            Recordatorio por correo: {{ formatReminderDate(form.reminder_sent_at) }}
          </v-chip>
          <v-chip v-if="form.whatsapp_reminded_at" size="small" variant="tonal" color="success" prepend-icon="mdi-whatsapp">
            Recordado por WhatsApp: {{ formatReminderDate(form.whatsapp_reminded_at) }}
          </v-chip>
        </div>

        <!-- Doctor -->
        <v-text-field
          :model-value="page.props.auth?.user?.name || 'Doctor en sesion'"
          label="Con"
          variant="outlined"
          density="compact"
          disabled
          class="mb-3"
        />

        <!-- Date and Time -->
        <v-row dense class="mb-3">
          <v-col cols="4">
            <v-text-field v-model="form.date" label="Fecha" type="date" variant="outlined" density="compact" :error-messages="errors.start" />
          </v-col>
          <v-col cols="4">
            <v-text-field v-model="form.startTime" label="Inicio" v-contexto:horario type="time" variant="outlined" density="compact" />
          </v-col>
          <v-col cols="4">
            <v-text-field v-model="form.endTime" label="Fin" type="time" variant="outlined" density="compact" />
          </v-col>
        </v-row>

        <!-- Patient -->
        <div class="d-flex align-center justify-space-between mb-1">
          <span class="text-body-2 font-weight-medium">PACIENTE</span>
          <div class="d-flex align-center ga-2">
            <v-checkbox
              v-if="editingId && form.patient_id"
              v-model="form.is_in_office"
              label="Paciente en espera"
              density="compact"
              hide-details
              :disabled="updatingInOffice"
              @update:model-value="toggleInOffice"
            />
            <v-btn
              v-if="isProspect"
              size="small"
              color="warning"
              variant="tonal"
              @click="$emit('open-register', form.patient_name, form.phone)"
            >
              Registrar
            </v-btn>
          </div>
        </div>

        <v-combobox
          v-model="form.selectedPatient"
          :items="filteredPatients"
          item-title="label"
          item-value="id"
          return-object
          placeholder="Buscar paciente o escribir nombre de prospecto..."
          variant="outlined"
          density="compact"
          clearable
          :no-data-text="'Sin resultados'"
          hide-no-data
          class="mb-1"
          @update:search="searchPatients"
          @update:model-value="onPatientChange"
          @click:clear="handlePatientClear"
        >
          <template #item="{ props: itemProps, item }">
            <v-list-item v-bind="itemProps">
              <v-list-item-subtitle>{{ item.raw.curp || 'Sin CURP' }}</v-list-item-subtitle>
            </v-list-item>
          </template>
        </v-combobox>

        <v-alert v-if="isProspect" type="info" variant="tonal" density="compact" class="mb-3">
          Prospecto: "{{ form.patient_name }}". Puedes guardar la cita así o crear expediente con REGISTRAR (opcional).
        </v-alert>

        <v-card v-if="selectedPatientSummary" variant="tonal" density="compact" class="pa-3 mb-3">
          <div class="text-body-2 font-weight-medium">{{ selectedPatientSummary.name }}</div>
          <div class="text-caption text-medium-emphasis">
            Edad: {{ selectedPatientSummary.age || 'No disponible' }} | CURP: {{ selectedPatientSummary.curp || 'No disponible' }}
          </div>
          <div class="text-caption text-medium-emphasis">
            Tel. 1: {{ selectedPatientSummary.phone || 'N/D' }} | Tel. 2: {{ selectedPatientSummary.phone2 || 'N/D' }}
          </div>
          <div class="text-caption text-medium-emphasis">
            Referido por: {{ selectedPatientSummary.referred_by || 'N/D' }} | Cargo: {{ selectedPatientSummary.cargo || 'N/D' }}
          </div>
        </v-card>

        <!-- Contact -->
        <v-row dense class="mb-3">
          <v-col cols="6">
            <v-text-field v-model="form.referred_by" label="Referido por" variant="outlined" density="compact" />
          </v-col>
          <v-col cols="6">
            <v-text-field v-model="form.cargo" label="Cargo" variant="outlined" density="compact" />
          </v-col>
        </v-row>
        <v-row dense class="mb-3">
          <v-col cols="6">
            <v-text-field v-model="form.phone" label="Telefono 1" variant="outlined" density="compact" />
          </v-col>
          <v-col cols="6">
            <v-text-field v-model="form.phone2" label="Telefono 2" variant="outlined" density="compact" />
          </v-col>
        </v-row>

        <!-- Type color circles -->
        <div class="d-flex align-center ga-2 mb-3">
          <div
            v-for="type in appointmentTypes"
            :key="type.id"
            @click="selectType(type)"
            class="rounded-circle cursor-pointer"
            :style="{
              backgroundColor: type.color,
              width: '40px', height: '40px',
              border: form.appointment_type_id === type.id ? '4px solid #000' : '4px solid transparent',
              transition: 'border-color 0.2s',
            }"
            v-tooltip="type.name"
          />
        </div>

        <!-- Telemedicine -->
        <template v-if="editingId">
          <v-card variant="tonal" color="info" class="pa-3 mb-3">
            <v-checkbox
              v-model="form.is_telemedicine"
              label="Agendar como Telemedicina (Google Meet)"
              density="compact"
              hide-details
              prepend-icon="mdi-video"
            />
          </v-card>
          <MeetControl
            :appointment-id="editingId"
            :existing-link="form.google_meet_link"
            :existing-event-id="form.google_event_id"
            :is-telemedicine="form.is_telemedicine"
            @meet-created="onMeetCreated"
            @meet-deleted="onMeetDeleted"
            @error="onMeetError"
          />
        </template>
      </v-card-text>

      <v-card-actions class="pa-4 pt-0">
        <v-btn v-if="canCancel" variant="tonal" color="error" prepend-icon="mdi-calendar-remove-outline" @click="openCancel">Cancelar cita</v-btn>
        <v-btn v-if="editingId" variant="text" color="error" @click="deleteAppointment">Eliminar evento</v-btn>
        <v-spacer />
        <v-btn
          v-if="editingId && form.patient_id"
          color="primary"
          variant="tonal"
          prepend-icon="mdi-stethoscope"
          @click="startConsultation"
        >
          Iniciar Consulta
        </v-btn>
        <v-btn
          v-if="editingId && form.patient_id"
          variant="text"
          color="info"
          @click="$emit('open-billing', form.patient_id)"
        >
          Facturar
        </v-btn>
        <v-btn variant="text" @click="close">Cerrar</v-btn>
        <v-btn color="success" variant="flat" :loading="saving" @click="save">Guardar</v-btn>
      </v-card-actions>
    </v-card>

    <!-- Motivo de cancelación -->
    <v-dialog v-model="showCancelDialog" max-width="480">
      <v-card rounded="xl">
        <v-card-title class="text-h6">Cancelar cita</v-card-title>
        <v-card-text>
          <p class="text-body-2 text-medium-emphasis mb-3">
            La cita queda en la agenda como cancelada (no se borra). Si estaba en Google Calendar, se quitará de allí.
          </p>
          <v-textarea
            v-model="cancelReason"
            label="Motivo de la cancelación"
            placeholder="Ej. El paciente avisó que no puede asistir"
            variant="outlined"
            rows="2"
            auto-grow
            counter="255"
            maxlength="255"
            :error-messages="cancelError"
            autofocus
          />
        </v-card-text>
        <v-card-actions class="pa-4 pt-0">
          <v-spacer />
          <v-btn variant="text" :disabled="canceling" @click="showCancelDialog = false">Volver</v-btn>
          <v-btn color="error" variant="flat" :loading="canceling" @click="confirmCancel">Cancelar cita</v-btn>
        </v-card-actions>
      </v-card>
    </v-dialog>
  </v-dialog>
</template>
