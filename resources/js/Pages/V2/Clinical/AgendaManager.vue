<script setup>
import { ref, computed, onMounted, nextTick, watch } from 'vue'
import { Head, usePage } from '@inertiajs/vue3'
import LayoutV2 from '@/Layouts/LayoutV2.vue'
import { useSnackbar } from '@/composables/useSnackbar'

import FullCalendar from '@fullcalendar/vue3'
import dayGridPlugin from '@fullcalendar/daygrid'
import timeGridPlugin from '@fullcalendar/timegrid'
import interactionPlugin, { Draggable } from '@fullcalendar/interaction'
import listPlugin from '@fullcalendar/list'
import esLocale from '@fullcalendar/core/locales/es'

import AppointmentTypeManager from './Agenda/AppointmentTypeManager.vue'
import AppointmentDialog from './Agenda/AppointmentDialog.vue'
import QuickPatientForm from './Agenda/QuickPatientForm.vue'
import TaxProfileDialog from './Agenda/TaxProfileDialog.vue'
import RemindersDialog from './Agenda/RemindersDialog.vue'
import { fechaLocalIso } from '@/Utils/fechaLocal'
import { useLocale } from '@/composables/useLocale'

const { tr } = useLocale()

const props = defineProps({
  patients: { type: Array, default: () => [] },
  appointmentTypes: { type: Array, default: () => [] },
  doctors: { type: Array, default: () => [] },
  // Horario de consultorio configurado en /v2/profile. Define el rango de horas
  // visible en la agenda. El backend ya aplica el default 07:00–21:00.
  officeHours: { type: Object, default: () => ({ start: '07:00:00', end: '21:00:00' }) },
})

const snackbar = useSnackbar()
const page = usePage()

const fullCalendar = ref(null)
const selectedDate = ref(fechaLocalIso())
const types = ref([...props.appointmentTypes])

// Dialog states
const showAppointmentDialog = ref(false)
const showRegisterDialog = ref(false)
const showBillingDialog = ref(false)
const showRemindersDialog = ref(false)
const editingAppointmentId = ref(null)
const appointmentInitialForm = ref({})
const billingPatientId = ref(null)
const registerProspectName = ref('')
const registerPhone = ref('')

// Vista inicial: médicos en DÍA (consultan su jornada), recepción en SEMANA
// (necesita ver disponibilidad). Roles Spatie: Médico, Doctor, Asistente, Recepción.
const userRoles = (page.props.auth?.user?.roles ?? []).map(r =>
  r.toLowerCase().normalize('NFD').replace(/\p{Diacritic}/gu, '')
)
const isReceptionLike = userRoles.some(r => ['recepcion', 'asistente', 'enfermeria'].includes(r))
const initialCalendarView = isReceptionLike ? 'timeGridWeek' : 'timeGridDay'

// FullCalendar options
const calendarOptions = ref({
  plugins: [dayGridPlugin, timeGridPlugin, interactionPlugin, listPlugin],
  initialView: initialCalendarView,
  locale: esLocale,
  headerToolbar: {
    left: 'prev,next today',
    center: 'title',
    right: 'dayGridMonth,timeGridWeek,timeGridDay',
  },
  buttonText: { today: 'Hoy', month: 'MES', week: 'SEMANA', day: 'DÍA' },
  slotMinTime: props.officeHours?.start || '07:00:00',
  slotMaxTime: props.officeHours?.end || '21:00:00',
  // `scrollTime` arranca la vista en la hora de apertura en vez de a las 06:00
  // (default de FullCalendar), que quedaba fuera del rango del consultorio.
  scrollTime: props.officeHours?.start || '07:00:00',
  allDaySlot: false,
  editable: true,
  selectable: true,
  selectMirror: true,
  dayMaxEvents: true,
  weekends: true,
  droppable: true,
  events: fetchEvents,
  select: handleDateSelect,
  eventClick: handleEventClick,
  eventDrop: handleEventDrop,
  eventResize: handleEventResize,
  drop: handleExternalDrop,
  eventClassNames: (arg) => {
    const classes = []
    if (highlightedAppointmentId.value && String(arg.event.id) === highlightedAppointmentId.value) {
      classes.push('exclie-highlight-event')
    }
    // Canceladas y faltas se ven atenuadas/tachadas para no confundirlas con citas vigentes.
    if (['canceled', 'no_show'].includes(arg.event.extendedProps?.status)) {
      classes.push('exclie-event-inactive')
    }
    return classes
  },
  height: 'auto',
})

onMounted(() => {
  nextTick(() => initializeDraggable())
})

function initializeDraggable() {
  const containerEl = document.querySelector('.draggable-types-container')
  if (!containerEl) return

  new Draggable(containerEl, {
    itemSelector: '.draggable-type',
    eventData(eventEl) {
      const typeId = eventEl.getAttribute('data-type-id')
      const typeName = eventEl.getAttribute('data-type-name')
      const typeColor = eventEl.getAttribute('data-type-color')
      const typeDuration = parseInt(eventEl.getAttribute('data-type-duration'))
      return {
        title: typeName,
        duration: { minutes: typeDuration },
        backgroundColor: typeColor,
        borderColor: typeColor,
        extendedProps: { appointment_type_id: typeId, appointment_type_name: typeName },
      }
    },
  })
}

function fetchEvents(info, successCallback, failureCallback) {
  axios.get(route('clinical.appointments.events'), {
    params: { start: info.startStr, end: info.endStr },
  })
    .then(response => successCallback(response.data))
    .catch(error => failureCallback(error))
}

function refreshCalendar() {
  if (fullCalendar.value) fullCalendar.value.getApi().refetchEvents()
}

// ── Buscador de próxima cita por paciente ──
// Evita tener que ir día por día buscando cuándo le toca a alguien.
const upcomingSearch = ref('')
const upcomingResults = ref([])
const searchingUpcoming = ref(false)
const selectedUpcoming = ref(null)
const highlightedAppointmentId = ref(null)
let upcomingDebounce = null

const upcomingNoDataText = computed(() => {
  const q = (upcomingSearch.value || '').trim()
  if (q.length < 2) return tr('Escribe al menos 2 letras del nombre')
  if (searchingUpcoming.value) return tr('Buscando...')
  return tr('Sin citas proximas para ese nombre')
})

watch(upcomingSearch, (q) => {
  clearTimeout(upcomingDebounce)
  const term = (q || '').trim()
  if (term.length < 2) {
    upcomingResults.value = []
    return
  }
  upcomingDebounce = setTimeout(async () => {
    searchingUpcoming.value = true
    try {
      const { data } = await axios.get(route('clinical.appointments.search-upcoming'), {
        params: { q: term },
      })
      upcomingResults.value = data
    } catch {
      upcomingResults.value = []
    } finally {
      searchingUpcoming.value = false
    }
  }, 300)
})

function goToAppointment(appointment) {
  if (!appointment) {
    highlightedAppointmentId.value = null
    refreshCalendar()
    return
  }

  const api = fullCalendar.value?.getApi()
  if (!api) return

  highlightedAppointmentId.value = String(appointment.id)
  selectedDate.value = appointment.date
  api.changeView('timeGridDay', appointment.date)
  // refetch para que eventClassNames vuelva a evaluarse y pinte el resaltado
  api.refetchEvents()
  snackbar.showSuccess(`${appointment.patient_name} — ${appointment.date_label}`)
}

function handleDateSelect(selectInfo) {
  const start = selectInfo.start
  editingAppointmentId.value = null
  appointmentInitialForm.value = {
    user_id: page.props.auth.user.id,
    date: formatLocalDate(start),
    startTime: formatLocalTime(start),
    endTime: formatLocalTime(selectInfo.end),
    appointment_type_id: types.value.length ? (types.value.find(t => t.name.toLowerCase().includes('primera vez'))?.id || types.value[0].id) : null,
  }
  showAppointmentDialog.value = true
}

function handleExternalDrop(dropInfo) {
  const typeId = parseInt(dropInfo.draggedEl.getAttribute('data-type-id'))
  const typeDuration = parseInt(dropInfo.draggedEl.getAttribute('data-type-duration'))
  const start = dropInfo.date
  const end = new Date(start)
  end.setMinutes(end.getMinutes() + typeDuration)

  editingAppointmentId.value = null
  appointmentInitialForm.value = {
    user_id: page.props.auth.user.id,
    appointment_type_id: typeId,
    date: formatLocalDate(start),
    startTime: formatLocalTime(start),
    endTime: formatLocalTime(end),
  }
  showAppointmentDialog.value = true
}

function handleEventClick(clickInfo) {
  const event = clickInfo.event
  const ep = event.extendedProps
  // Datos del paciente vienen del propio appointment (ep.*) — antes se complementaban
  // desde props.patients, pero ese listado fue eliminado para evitar OOM con 200K registros.
  editingAppointmentId.value = event.id

  const startDate = new Date(event.start)
  const endDate = new Date(event.end)

  appointmentInitialForm.value = {
    user_id: ep.user_id || page.props.auth.user.id,
    appointment_type_id: ep.appointment_type_id,
    patient_id: ep.patient_id,
    patient_name: ep.patient_name,
    date: formatLocalDate(startDate),
    startTime: formatLocalTime(startDate),
    endTime: formatLocalTime(endDate),
    status: ep.status,
    notes: ep.notes || '',
    phone: ep.phone || ep.patient_mobile_phone || '',
    phone2: ep.phone2 || ep.patient_home_phone || '',
    referred_by: ep.referred_by || ep.patient_referred_by || '',
    cargo: ep.cargo || '',
    age: calculateAge(ep.patient_birth_date),
    selectedPatient: ep.patient_id
      ? { id: ep.patient_id, label: ep.patient_name, name: ep.patient_name, curp: ep.patient_curp, birth_date: ep.patient_birth_date, mobile_phone: ep.patient_mobile_phone, home_phone: ep.patient_home_phone }
      : ep.patient_name || null,
    is_in_office: !!ep.is_in_office,
    is_telemedicine: ep.is_telemedicine || false,
    google_meet_link: ep.google_meet_link || null,
    google_event_id: ep.google_event_id || null,
    consultation_id: ep.consultation_id || null,
    cancellation_reason: ep.cancellation_reason || '',
    reminder_sent_at: ep.reminder_sent_at || null,
    whatsapp_reminded_at: ep.whatsapp_reminded_at || null,
    auto_closed: !!ep.auto_closed,
  }
  showAppointmentDialog.value = true
}

function handleEventDrop(dropInfo) {
  updateDates(dropInfo.event.id, dropInfo.event.start, dropInfo.event.end)
}

function handleEventResize(resizeInfo) {
  updateDates(resizeInfo.event.id, resizeInfo.event.start, resizeInfo.event.end)
}

function updateDates(appointmentId, start, end) {
  axios.patch(route('clinical.appointments.update-dates', appointmentId), {
    start: start.toISOString(),
    end: end.toISOString(),
  })
    .then(response => { snackbar.showSuccess(response.data.message); refreshCalendar() })
    .catch(error => {
      snackbar.showError(error.response?.data?.message || tr('Error al actualizar la cita'))
      refreshCalendar()
    })
}

function onMiniDateSelect(val) {
  if (fullCalendar.value && val) {
    fullCalendar.value.getApi().gotoDate(val)
  }
}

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

function formatLocalDate(d) {
  const dt = new Date(d)
  return `${dt.getFullYear()}-${String(dt.getMonth() + 1).padStart(2, '0')}-${String(dt.getDate()).padStart(2, '0')}`
}

function formatLocalTime(d) {
  const dt = new Date(d)
  return `${String(dt.getHours()).padStart(2, '0')}:${String(dt.getMinutes()).padStart(2, '0')}`
}

// Register patient handlers
function openRegister(prospectName, phone) {
  registerProspectName.value = prospectName || ''
  registerPhone.value = phone || ''
  showRegisterDialog.value = true
}

function onPatientCreated(newPatient) {
  const fullName = `${newPatient.first_name} ${newPatient.paternal_last_name} ${newPatient.maternal_last_name || ''}`.trim()
  // El paciente recién creado ya está en Meilisearch (Scout sync) y aparecerá en el
  // siguiente search del autocomplete. No necesitamos cachearlo localmente.
  // Update current appointment form
  appointmentInitialForm.value = {
    ...appointmentInitialForm.value,
    patient_id: newPatient.id,
    patient_name: fullName,
    selectedPatient: { id: newPatient.id, label: fullName, name: fullName, curp: newPatient.curp || '' },
  }
}

// Billing handlers
function openBilling(patientId) {
  billingPatientId.value = patientId
  showBillingDialog.value = true
}

watch(types, () => {
  nextTick(() => initializeDraggable())
})
</script>

<template>
  <Head title="Agenda" />
  <LayoutV2>
    <template #title>Agenda de Citas</template>

    <div class="d-flex ga-4" style="min-height: calc(100vh - 200px)">
      <!-- Sidebar -->
      <div style="width: 280px; flex-shrink: 0">
        <AppointmentTypeManager
          v-model="types"
          @draggable-init="initializeDraggable"
        >
          <template #mini-calendar>
            <div class="pa-3">
              <v-text-field
                v-model="selectedDate"
                type="date"
                variant="outlined"
                density="compact"
                hide-details
                label="Ir a fecha"
                @update:model-value="onMiniDateSelect"
              />
            </div>
            <v-divider />
          </template>
        </AppointmentTypeManager>
      </div>

      <!-- Calendar -->
      <div class="flex-grow-1">
        <!-- Buscador de próxima cita: escribes el nombre y la agenda salta al día -->
        <v-card rounded="xl" elevation="0" border class="pa-3 mb-3 d-flex align-center ga-3">
          <v-btn
            color="primary"
            variant="tonal"
            prepend-icon="mdi-bell-ring-outline"
            class="flex-shrink-0"
            @click="showRemindersDialog = true"
          >
            Recordatorios de mañana
          </v-btn>
          <v-autocomplete
            v-model="selectedUpcoming"
            v-model:search="upcomingSearch"
            :items="upcomingResults"
            :loading="searchingUpcoming"
            item-title="patient_name"
            item-value="id"
            return-object
            no-filter
            clearable
            hide-details
            variant="outlined"
            density="compact"
            prepend-inner-icon="mdi-calendar-search"
            label="Buscar próxima cita de un paciente"
            placeholder="Escribe el nombre del paciente..."
            :no-data-text="upcomingNoDataText"
            class="flex-grow-1"
            @update:model-value="goToAppointment"
          >
            <template #item="{ props: itemProps, item }">
              <v-list-item v-bind="itemProps" :title="item.raw.patient_name">
                <template #subtitle>
                  <span class="text-capitalize">{{ item.raw.date_label }}</span>
                  <span v-if="item.raw.type_name"> · {{ item.raw.type_name }}</span>
                </template>
              </v-list-item>
            </template>
          </v-autocomplete>
        </v-card>

        <v-card rounded="xl" elevation="0" border class="pa-4">
          <FullCalendar ref="fullCalendar" :options="calendarOptions" />
        </v-card>
      </div>
    </div>

    <!-- Dialogs -->
    <AppointmentDialog
      v-model="showAppointmentDialog"
      :appointment-types="types"
      :patients="patients"
      :editing-id="editingAppointmentId"
      :initial-form="appointmentInitialForm"
      @saved="refreshCalendar"
      @deleted="refreshCalendar"
      @open-register="openRegister"
      @open-billing="openBilling"
    />

    <QuickPatientForm
      v-model="showRegisterDialog"
      :prospect-name="registerProspectName"
      :phone="registerPhone"
      @patient-created="onPatientCreated"
    />

    <TaxProfileDialog
      v-model="showBillingDialog"
      :patient-id="billingPatientId"
    />

    <RemindersDialog v-model="showRemindersDialog" />
  </LayoutV2>
</template>

<style scoped>
:deep(.fc) {
  font-family: inherit;
}
:deep(.fc-event) {
  cursor: pointer;
}
/* Citas canceladas / no asistidas */
:deep(.exclie-event-inactive) {
  opacity: 0.55;
}
:deep(.exclie-event-inactive .fc-event-title) {
  text-decoration: line-through;
}
/* Resaltado de la cita encontrada por el buscador de próxima cita */
:deep(.exclie-highlight-event) {
  outline: 3px solid rgb(var(--v-theme-primary));
  outline-offset: 2px;
  box-shadow: 0 0 0 6px rgba(var(--v-theme-primary), 0.22);
  animation: exclie-pulse 1.4s ease-out 3;
  z-index: 5;
}
@keyframes exclie-pulse {
  0%   { box-shadow: 0 0 0 0 rgba(var(--v-theme-primary), 0.55); }
  100% { box-shadow: 0 0 0 14px rgba(var(--v-theme-primary), 0); }
}
:deep(.fc-event:hover) {
  opacity: 0.8;
}
</style>

<!-- FullCalendar theme overrides (unscoped — .v-theme--dark/.v-theme--light live on ancestor) -->
<style>
/* === FULLCALENDAR THEME OVERRIDES === */
/* Uses Vuetify CSS variables: rgb(var(--v-theme-on-surface)), rgb(var(--v-theme-surface)), rgb(var(--v-theme-primary)) */

/* ─── LIGHT MODE ─── */

/* CSS Custom Properties — light palette (includes fc-button-* vars to override FullCalendar defaults) */
.v-theme--light .fc {
  --fc-border-color: #CAC4D0 !important;
  --fc-page-bg-color: rgb(var(--v-theme-surface)) !important;
  --fc-neutral-bg-color: #F7F2FA !important;
  --fc-today-bg-color: rgba(0, 137, 123, 0.08) !important;
  --fc-list-event-hover-bg-color: #F5F5F5 !important;
  --fc-highlight-color: rgba(0, 137, 123, 0.08) !important;
  --fc-non-business-color: rgba(245, 245, 245, 0.6) !important;
  /* Button custom properties — these are read by .fc-button-primary internally */
  --fc-button-bg-color: rgb(var(--v-theme-surface)) !important;
  --fc-button-border-color: #79747E !important;
  --fc-button-text-color: rgb(var(--v-theme-on-surface)) !important;
  --fc-button-hover-bg-color: #E7E0EC !important;
  --fc-button-hover-border-color: #79747E !important;
  --fc-button-active-bg-color: rgb(var(--v-theme-primary)) !important;
  --fc-button-active-border-color: rgb(var(--v-theme-primary)) !important;
  background-color: rgb(var(--v-theme-surface)) !important;
  color: rgb(var(--v-theme-on-surface)) !important;
}

/* Today highlight */
.v-theme--light .fc .fc-day-today {
  background: rgba(0, 137, 123, 0.08) !important;
}

/* Column headers (Lun, Mar, Mie...) */
.v-theme--light .fc .fc-col-header-cell {
  background: #F5F5F5 !important;
  color: rgb(var(--v-theme-on-surface)) !important;
}

.v-theme--light .fc .fc-col-header-cell-cushion {
  color: rgb(var(--v-theme-on-surface)) !important;
  font-weight: 500 !important;
}

/* Scrollgrid borders */
.v-theme--light .fc .fc-scrollgrid,
.v-theme--light .fc .fc-scrollgrid-section > td,
.v-theme--light .fc .fc-scrollgrid td,
.v-theme--light .fc .fc-scrollgrid th {
  border-color: #CAC4D0 !important;
}

/* Day cells */
.v-theme--light .fc .fc-daygrid-day {
  border-color: #E0E0E0 !important;
}

.v-theme--light .fc .fc-daygrid-day-number {
  color: #49454F !important;
}

/* Time grid slots */
.v-theme--light .fc .fc-timegrid-slot {
  border-color: #E0E0E0 !important;
}

.v-theme--light .fc .fc-timegrid-slot-label-cushion {
  color: #49454F !important;
}

.v-theme--light .fc .fc-timegrid-slot-label {
  color: #49454F !important;
}

.v-theme--light .fc .fc-timegrid-axis-cushion {
  color: #49454F !important;
}

/* Divider */
.v-theme--light .fc .fc-timegrid-divider {
  background-color: #CAC4D0 !important;
  border-color: #CAC4D0 !important;
}

/* Toolbar title */
.v-theme--light .fc .fc-toolbar-title {
  color: rgb(var(--v-theme-on-surface)) !important;
  font-weight: 500 !important;
}

/* Toolbar buttons — target both .fc-button AND .fc-button-primary for full specificity override */
.v-theme--light .fc .fc-button,
.v-theme--light .fc .fc-button-primary {
  background-color: rgb(var(--v-theme-surface)) !important;
  border: 1px solid #79747E !important;
  color: rgb(var(--v-theme-on-surface)) !important;
  border-radius: 8px !important;
  font-weight: 500 !important;
  text-transform: uppercase !important;
  font-size: 0.8125rem !important;
  letter-spacing: 0.025em !important;
  transition: background-color 0.2s ease, box-shadow 0.2s ease !important;
}

.v-theme--light .fc .fc-button:hover,
.v-theme--light .fc .fc-button-primary:hover {
  background-color: #E7E0EC !important;
  border-color: #79747E !important;
  color: rgb(var(--v-theme-on-surface)) !important;
}

.v-theme--light .fc .fc-button:focus,
.v-theme--light .fc .fc-button-primary:focus {
  box-shadow: 0 0 0 2px rgba(0, 137, 123, 0.25) !important;
}

/* Active state — the selected view button (MES/SEMANA/DIA) */
.v-theme--light .fc .fc-button-active,
.v-theme--light .fc .fc-button-primary.fc-button-active,
.v-theme--light .fc .fc-button-primary:not(:disabled).fc-button-active,
.v-theme--light .fc .fc-button-primary:not(:disabled):active {
  background-color: rgb(var(--v-theme-primary)) !important;
  border-color: rgb(var(--v-theme-primary)) !important;
  color: #FFFFFF !important;
}

.v-theme--light .fc .fc-button-active:hover,
.v-theme--light .fc .fc-button-primary.fc-button-active:hover {
  background-color: #00796B !important;
  border-color: #00796B !important;
  color: #FFFFFF !important;
}

/* "Hoy" button — always teal primary */
.v-theme--light .fc .fc-today-button,
.v-theme--light .fc .fc-today-button.fc-button-primary {
  background-color: rgb(var(--v-theme-primary)) !important;
  border-color: rgb(var(--v-theme-primary)) !important;
  color: #FFFFFF !important;
  font-weight: 600 !important;
}

.v-theme--light .fc .fc-today-button:hover,
.v-theme--light .fc .fc-today-button.fc-button-primary:hover {
  background-color: #00796B !important;
  border-color: #00796B !important;
}

.v-theme--light .fc .fc-today-button:disabled,
.v-theme--light .fc .fc-today-button.fc-button-primary:disabled {
  background-color: #F5F5F5 !important;
  border-color: #CAC4D0 !important;
  color: #9E9E9E !important;
  opacity: 0.6 !important;
}

.v-theme--light .fc .fc-button:disabled,
.v-theme--light .fc .fc-button-primary:disabled {
  background-color: rgb(var(--v-theme-surface)) !important;
  border-color: #CAC4D0 !important;
  color: #9E9E9E !important;
  opacity: 0.5 !important;
}

/* Prev/Next arrow buttons — ensure icon color is visible */
.v-theme--light .fc .fc-prev-button,
.v-theme--light .fc .fc-next-button,
.v-theme--light .fc .fc-prev-button.fc-button-primary,
.v-theme--light .fc .fc-next-button.fc-button-primary {
  background-color: rgb(var(--v-theme-surface)) !important;
  border: 1px solid #79747E !important;
  color: rgb(var(--v-theme-on-surface)) !important;
}

.v-theme--light .fc .fc-prev-button:hover,
.v-theme--light .fc .fc-next-button:hover,
.v-theme--light .fc .fc-prev-button.fc-button-primary:hover,
.v-theme--light .fc .fc-next-button.fc-button-primary:hover {
  background-color: #E7E0EC !important;
  color: rgb(var(--v-theme-on-surface)) !important;
}

/* Arrow icon color in light mode */
.v-theme--light .fc .fc-prev-button .fc-icon,
.v-theme--light .fc .fc-next-button .fc-icon {
  color: rgb(var(--v-theme-on-surface)) !important;
}

/* Button group — remove double border between adjacent buttons */
.v-theme--light .fc .fc-button-group > .fc-button {
  border-radius: 0 !important;
}

.v-theme--light .fc .fc-button-group > .fc-button:first-child {
  border-radius: 8px 0 0 8px !important;
}

.v-theme--light .fc .fc-button-group > .fc-button:last-child {
  border-radius: 0 8px 8px 0 !important;
}

.v-theme--light .fc .fc-button-group > .fc-button + .fc-button {
  margin-left: -1px !important;
}

/* View buttons (MES/SEMANA/DIA) — explicit selectors for each */
.v-theme--light .fc .fc-dayGridMonth-button,
.v-theme--light .fc .fc-timeGridWeek-button,
.v-theme--light .fc .fc-timeGridDay-button {
  background-color: rgb(var(--v-theme-surface)) !important;
  border-color: #79747E !important;
  color: rgb(var(--v-theme-on-surface)) !important;
}

.v-theme--light .fc .fc-dayGridMonth-button:hover,
.v-theme--light .fc .fc-timeGridWeek-button:hover,
.v-theme--light .fc .fc-timeGridDay-button:hover {
  background-color: #E7E0EC !important;
}

.v-theme--light .fc .fc-dayGridMonth-button.fc-button-active,
.v-theme--light .fc .fc-timeGridWeek-button.fc-button-active,
.v-theme--light .fc .fc-timeGridDay-button.fc-button-active {
  background-color: rgb(var(--v-theme-primary)) !important;
  border-color: rgb(var(--v-theme-primary)) !important;
  color: #FFFFFF !important;
}

/* List view */
.v-theme--light .fc .fc-list {
  border-color: #CAC4D0 !important;
}

.v-theme--light .fc .fc-list-day-cushion {
  background-color: #F5F5F5 !important;
  color: rgb(var(--v-theme-on-surface)) !important;
}

.v-theme--light .fc .fc-list-event:hover td {
  background-color: #F5F5F5 !important;
}

/* Events */
.v-theme--light .fc .fc-event {
  border-width: 0 !important;
  box-shadow: 0 1px 3px rgba(0, 0, 0, 0.12), 0 1px 2px rgba(0, 0, 0, 0.08) !important;
  border-radius: 4px !important;
}

.v-theme--light .fc .fc-event .fc-event-title,
.v-theme--light .fc .fc-event .fc-event-time {
  color: #FFFFFF !important;
  font-weight: 500 !important;
}

/* Now indicator — current time line */
.v-theme--light .fc .fc-timegrid-now-indicator-line {
  border-color: rgb(var(--v-theme-primary)) !important;
  border-width: 2px !important;
}

.v-theme--light .fc .fc-timegrid-now-indicator-arrow {
  border-top-color: rgb(var(--v-theme-primary)) !important;
}

/* More link (+2 more) */
.v-theme--light .fc .fc-more-link {
  color: rgb(var(--v-theme-primary)) !important;
  font-weight: 500 !important;
}

.v-theme--light .fc .fc-more-link:hover {
  color: #00796B !important;
  text-decoration: underline !important;
}

/* Popover */
.v-theme--light .fc .fc-popover {
  background-color: rgb(var(--v-theme-surface)) !important;
  border: 1px solid #CAC4D0 !important;
  border-radius: 12px !important;
  box-shadow: 0 4px 12px rgba(0, 0, 0, 0.12) !important;
}

.v-theme--light .fc .fc-popover-header {
  background-color: #F5F5F5 !important;
  color: rgb(var(--v-theme-on-surface)) !important;
  border-radius: 12px 12px 0 0 !important;
}

/* Selection highlight */
.v-theme--light .fc .fc-highlight {
  background: rgba(0, 137, 123, 0.12) !important;
}

/* Sticky header background in light mode */
.v-theme--light .fc .fc-scrollgrid-section-sticky > * {
  background: rgb(var(--v-theme-surface)) !important;
}

/* ─── DARK MODE — CSS Custom Properties (the key) ─── */
.v-theme--dark .fc {
  --fc-border-color: #424242 !important;
  --fc-page-bg-color: #1E1E1E !important;
  --fc-neutral-bg-color: #2C2C2C !important;
  --fc-today-bg-color: rgba(0, 137, 123, 0.07) !important;
  --fc-list-event-hover-bg-color: #333333 !important;
  --fc-highlight-color: rgba(0, 137, 123, 0.07) !important;
  --fc-non-business-color: rgba(30, 30, 30, 0.6) !important;
  /* Button custom properties — override FullCalendar dark blue defaults */
  --fc-button-bg-color: #2C2C2C !important;
  --fc-button-border-color: #555555 !important;
  --fc-button-text-color: #E0E0E0 !important;
  --fc-button-hover-bg-color: #3a3a3a !important;
  --fc-button-hover-border-color: #666666 !important;
  --fc-button-active-bg-color: #00897B !important;
  --fc-button-active-border-color: #00897B !important;
  background-color: #1E1E1E !important;
  color: #E0E0E0 !important;
}

/* Today highlight — subtle */
.v-theme--dark .fc .fc-day-today {
  background: rgba(0, 137, 123, 0.07) !important;
}

/* Column headers (Lun, Mar, Mie...) */
.v-theme--dark .fc .fc-col-header-cell {
  background: #2C2C2C !important;
  color: #E0E0E0 !important;
}

.v-theme--dark .fc .fc-col-header-cell-cushion {
  color: #E0E0E0 !important;
}

/* Scrollgrid borders — high specificity */
.v-theme--dark .fc .fc-scrollgrid,
.v-theme--dark .fc .fc-scrollgrid-section > td,
.v-theme--dark .fc .fc-scrollgrid td,
.v-theme--dark .fc .fc-scrollgrid th {
  border-color: #424242 !important;
}

/* Day cells */
.v-theme--dark .fc .fc-daygrid-day {
  border-color: #333333 !important;
}

.v-theme--dark .fc .fc-daygrid-day-number {
  color: #BDBDBD !important;
}

/* Time grid slots */
.v-theme--dark .fc .fc-timegrid-slot {
  border-color: #333 !important;
}

.v-theme--dark .fc .fc-timegrid-slot-label-cushion {
  color: #BDBDBD !important;
}

.v-theme--dark .fc .fc-timegrid-slot-label {
  color: #BDBDBD !important;
}

.v-theme--dark .fc .fc-timegrid-axis-cushion {
  color: #BDBDBD !important;
}

/* Divider */
.v-theme--dark .fc .fc-timegrid-divider {
  background-color: #424242 !important;
  border-color: #424242 !important;
}

/* Toolbar title */
.v-theme--dark .fc .fc-toolbar-title {
  color: #E0E0E0 !important;
}

/* Toolbar buttons — target both .fc-button AND .fc-button-primary */
.v-theme--dark .fc .fc-button,
.v-theme--dark .fc .fc-button-primary {
  background-color: #2C2C2C !important;
  border-color: #555 !important;
  color: #E0E0E0 !important;
}

.v-theme--dark .fc .fc-button:hover,
.v-theme--dark .fc .fc-button-primary:hover {
  background-color: #3a3a3a !important;
  border-color: #666 !important;
  color: #E0E0E0 !important;
}

/* Active state */
.v-theme--dark .fc .fc-button-active,
.v-theme--dark .fc .fc-button-primary.fc-button-active,
.v-theme--dark .fc .fc-button-primary:not(:disabled).fc-button-active,
.v-theme--dark .fc .fc-button-primary:not(:disabled):active {
  background-color: #00897B !important;
  border-color: #00897B !important;
  color: #FFFFFF !important;
}

/* "Hoy" button — always teal */
.v-theme--dark .fc .fc-today-button,
.v-theme--dark .fc .fc-today-button.fc-button-primary {
  background-color: #00897B !important;
  border-color: #00897B !important;
  color: #FFFFFF !important;
}

.v-theme--dark .fc .fc-today-button:disabled,
.v-theme--dark .fc .fc-today-button.fc-button-primary:disabled {
  background-color: #2C2C2C !important;
  border-color: #555 !important;
  color: #666 !important;
  opacity: 0.5 !important;
}

.v-theme--dark .fc .fc-button:disabled,
.v-theme--dark .fc .fc-button-primary:disabled {
  background-color: #2C2C2C !important;
  border-color: #555 !important;
  color: #666 !important;
  opacity: 0.4 !important;
}

/* Prev/Next arrow buttons in dark mode */
.v-theme--dark .fc .fc-prev-button,
.v-theme--dark .fc .fc-next-button,
.v-theme--dark .fc .fc-prev-button.fc-button-primary,
.v-theme--dark .fc .fc-next-button.fc-button-primary {
  background-color: #2C2C2C !important;
  border-color: #555 !important;
  color: #E0E0E0 !important;
}

.v-theme--dark .fc .fc-prev-button .fc-icon,
.v-theme--dark .fc .fc-next-button .fc-icon {
  color: #E0E0E0 !important;
}

/* View buttons (MES/SEMANA/DIA) in dark mode */
.v-theme--dark .fc .fc-dayGridMonth-button,
.v-theme--dark .fc .fc-timeGridWeek-button,
.v-theme--dark .fc .fc-timeGridDay-button {
  background-color: #2C2C2C !important;
  border-color: #555 !important;
  color: #E0E0E0 !important;
}

.v-theme--dark .fc .fc-dayGridMonth-button.fc-button-active,
.v-theme--dark .fc .fc-timeGridWeek-button.fc-button-active,
.v-theme--dark .fc .fc-timeGridDay-button.fc-button-active {
  background-color: #00897B !important;
  border-color: #00897B !important;
  color: #FFFFFF !important;
}

/* List view */
.v-theme--dark .fc .fc-list {
  border-color: #424242 !important;
}

.v-theme--dark .fc .fc-list-day-cushion {
  background-color: #2C2C2C !important;
  color: #E0E0E0 !important;
}

.v-theme--dark .fc .fc-list-event:hover td {
  background-color: #333333 !important;
}

/* Events */
.v-theme--dark .fc .fc-event {
  border-width: 0 !important;
  box-shadow: 0 1px 3px rgba(0, 0, 0, 0.4) !important;
}

.v-theme--dark .fc .fc-event .fc-event-title,
.v-theme--dark .fc .fc-event .fc-event-time {
  color: #FFFFFF !important;
}

/* Now indicator */
.v-theme--dark .fc .fc-timegrid-now-indicator-line {
  border-color: #00897B !important;
}

.v-theme--dark .fc .fc-timegrid-now-indicator-arrow {
  border-top-color: #00897B !important;
}

/* More link (+2 more) */
.v-theme--dark .fc .fc-more-link {
  color: #80CBC4 !important;
}

/* Popover */
.v-theme--dark .fc .fc-popover {
  background-color: #2C2C2C !important;
  border-color: #424242 !important;
}

.v-theme--dark .fc .fc-popover-header {
  background-color: #333333 !important;
  color: #E0E0E0 !important;
}

/* Sticky header background in dark mode */
.v-theme--dark .fc .fc-scrollgrid-section-sticky > * {
  background: #1E1E1E !important;
}
</style>
