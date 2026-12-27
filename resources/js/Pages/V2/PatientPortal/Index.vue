<script setup>
import { ref, computed, onMounted, watch } from 'vue'
import { Head, Link, usePage, router } from '@inertiajs/vue3'
import LayoutV2 from '@/Layouts/LayoutV2.vue'
import { useSnackbar } from '@/composables/useSnackbar'
import { useChartConfig } from '@/composables/useChartConfig'
import { usePortalFormat } from '@/composables/usePortalFormat'
import EmptyState from '@/Components/V2/EmptyState.vue'
import PortalEmpty from '@/Components/V2/PortalEmpty.vue'
import axios from 'axios'
import { Line } from 'vue-chartjs'
import {
  Chart as ChartJS,
  CategoryScale,
  LinearScale,
  PointElement,
  LineElement,
  Filler,
  Tooltip,
  Legend,
} from 'chart.js'
import { useLocale } from '@/composables/useLocale'

const { tr } = useLocale()

ChartJS.register(CategoryScale, LinearScale, PointElement, LineElement, Filler, Tooltip, Legend)

defineOptions({ layout: LayoutV2 })

// Portal del paciente — rediseño visual 2026-11-09 (rama feat/portal-paciente-visual-2026-11-09).
// SOLO presentación: los datos llegan ya filtrados por PatientPortalController / ConsultationResource (sin SOAP,
// sin notas privadas). No agregar aquí campos de praxis del médico.
const props = defineProps({
  isDoctor: Boolean,
  selectedPatient: Object,
  recentPatients: Array,
  stats: Object,
  kpis: { type: Object, default: () => ({}) },
  recent_consultations: [Object, Array],
  vital_signs_chart: Object,
  reference_ranges: Object,
  shared_resources: Array,
  diet_plans: Array,
  vaccine_country: { type: String, default: 'MX' },
  vaccine_schedule: { type: Array, default: () => [] },
  patient_vaccines: { type: Array, default: () => [] },
  expediente: { type: Object, default: () => ({}) },
  // Avance del cuestionario de entrada ("Mi historia clínica"); null para médicos.
  intake: { type: Object, default: null },
})

const { showSuccess, showError, showInfo } = useSnackbar()
const { t, ti, fmtDate, fmtDayMonth, dateBlock, humanVisitKind, humanAntecedent, humanSeverity, severityTone, fmtDuration } = usePortalFormat()
const { lineConfig, colors: chartColors, hexToRgba } = useChartConfig()
const page = usePage()

// --- Computed ---
const displayName = computed(() => {
  if (props.selectedPatient) {
    return `${props.selectedPatient.first_name} ${props.selectedPatient.paternal_last_name}`
  }
  return page.props.auth?.user?.name || tr('Paciente')
})
const firstName = computed(() => props.selectedPatient?.first_name || (page.props.auth?.user?.name || '').split(' ')[0] || '')

const recentConsultations = computed(() => {
  const data = props.recent_consultations
  if (!data) return []
  return Array.isArray(data) ? data : (data.data || [])
})
const allConsultations = computed(() => {
  const c = props.expediente?.consultations
  return (c?.data || c || [])
})

const sharedResources = computed(() => props.shared_resources || [])
const dietPlans = computed(() => props.diet_plans || [])
const exp = computed(() => props.expediente || {})
const activeRx = computed(() => exp.value.active_prescriptions || [])
const expiredRx = computed(() => exp.value.expired_prescriptions || [])
const labResults = computed(() => exp.value.lab_results || [])
const radiologyUploads = computed(() => exp.value.radiology_uploads || [])
const radiologyReports = computed(() => exp.value.radiology_reports || [])
const biosignals = computed(() => exp.value.biosignals || [])
const antecedents = computed(() => exp.value.antecedents || [])
const allergies = computed(() => exp.value.allergies || [])
const diagnoses = computed(() => exp.value.diagnoses || [])
const insurances = computed(() => exp.value.insurances || [])
const sharedFiles = computed(() => exp.value.shared_files || [])

function categoryLabel(category) {
  const map = {
    diet: 'portal.cat_diet',
    recommendation: 'portal.cat_recommendation',
    format: 'portal.cat_format',
    template: 'portal.cat_template',
    indication: 'portal.cat_indication',
    letter: 'portal.cat_letter',
    other: 'portal.cat_other',
  }
  return t(map[category] || 'portal.cat_resource')
}

// --- Patient Search (Doctors) ---
const searchQuery = ref('')
const searchResults = ref([])
const isSearching = ref(false)
let searchTimeout = null

watch(searchQuery, (value) => {
  if (searchTimeout) clearTimeout(searchTimeout)
  if (!value || value.length < 2) {
    searchResults.value = []
    return
  }
  isSearching.value = true
  searchTimeout = setTimeout(async () => {
    try {
      const res = await axios.get(route('portal.api.search-patients'), { params: { query: value } })
      searchResults.value = res.data?.data || res.data || []
    } catch {
      searchResults.value = []
    } finally {
      isSearching.value = false
    }
  }, 300)
})

function selectPatient(patient) {
  router.visit(route('v2.portal.patient.summary', patient.id))
}

function formatDate(dateStr) {
  return fmtDate(dateStr)
}

// --- Pestañas (paciente, y médico en vista previa: ve las mismas secciones que su paciente) ---
const TAB_KEYS = ['resumen', 'consultas', 'recetas', 'estudios', 'mi-info']
const activeTab = ref('resumen')
const tabs = computed(() => [
  { key: 'resumen', icon: 'mdi-view-dashboard-outline', label: t('portal.tab_resumen') },
  { key: 'consultas', icon: 'mdi-stethoscope', label: t('portal.tab_consultas') },
  { key: 'recetas', icon: 'mdi-pill', label: t('portal.tab_recetas'), badge: activePrescriptionsCount.value || null },
  { key: 'estudios', icon: 'mdi-flask-outline', label: t('portal.tab_estudios') },
  { key: 'mi-info', icon: 'mdi-account-heart-outline', label: t('portal.tab_mi_info') },
])
const showPanel = (key) => activeTab.value === key

function onTabKey(e) {
  const i = TAB_KEYS.indexOf(activeTab.value)
  let next = null
  if (e.key === 'ArrowRight') next = TAB_KEYS[(i + 1) % TAB_KEYS.length]
  if (e.key === 'ArrowLeft') next = TAB_KEYS[(i - 1 + TAB_KEYS.length) % TAB_KEYS.length]
  if (e.key === 'Home') next = TAB_KEYS[0]
  if (e.key === 'End') next = TAB_KEYS[TAB_KEYS.length - 1]
  if (!next) return
  e.preventDefault()
  activeTab.value = next
  document.getElementById(`tab-${next}`)?.focus()
}

// La pestaña vive en el #hash: recargar o compartir la URL deja al paciente donde estaba.
onMounted(() => {
  const h = window.location.hash.replace('#', '')
  if (TAB_KEYS.includes(h)) activeTab.value = h
})
watch(activeTab, (v) => {
  try {
    const url = new URL(window.location.href)
    url.hash = v === 'resumen' ? '' : v
    window.history.replaceState(window.history.state, '', url)
  } catch { /* sin history API: solo no se recuerda la pestaña */ }
})

// Paginación local de recetas vencidas (pueden ser cientos en pacientes geriátricos)
const expiredVisible = ref(20)

function nameOfDx(d) {
  return d?.name || d?.description || d?.diagnosis_name || ''
}

function humanDxList(list) {
  if (!list?.length) return t('portal.dx_follow_default')
  return list.slice(0, 2).map(nameOfDx).join(' · ') + (list.length > 2 ? ` (+${list.length - 2})` : '')
}

function daysAgoLabel(days) {
  if (days === null || days === undefined) return t('portal.no_visits')
  if (days <= 0) return t('portal.today')
  if (days === 1) return t('portal.one_day_ago')
  if (days < 30) return ti('portal.days_ago', { n: days })
  if (days < 60) return t('portal.one_month_ago')
  const months = Math.round(days / 30)
  if (months < 12) return ti('portal.months_ago', { n: months })
  const years = Math.round(days / 365)
  return years === 1 ? t('portal.one_year_ago') : ti('portal.years_ago', { n: years })
}

function nextAppointmentLabel(appt) {
  if (!appt) return t('portal.no_appt')
  const d = appt.days_until
  if (d === null || d === undefined) return t('portal.appt_scheduled')
  if (d <= 0) return t('portal.today')
  if (d === 1) return t('portal.tomorrow')
  if (d < 7) return ti('portal.in_days', { n: d })
  if (d < 30) return ti('portal.in_weeks', { n: Math.round(d / 7) })
  return ti('portal.in_months', { n: Math.round(d / 30) })
}

// Semáforo de salud — mismos rangos de siempre (adulto); solo cambia la presentación.
function healthStatus(metric, value) {
  if (value === null || value === undefined) return 'gray'
  const v = Number(value)
  const ranges = {
    bp_systolic: { ok: [90, 130], warn: [130, 140], err: [140, 999] },
    bp_diastolic: { ok: [60, 85], warn: [85, 90], err: [90, 999] },
    glucose: { ok: [70, 110], warn: [110, 125], err: [125, 999] },
    oxygen: { ok: [95, 100], warn: [92, 95], err: [0, 92] },
    pulse: { ok: [60, 90], warn: [50, 60], err: [0, 50] },
    bmi: { ok: [18.5, 25], warn: [25, 30], err: [30, 999] },
    temperature: { ok: [36, 37.5], warn: [37.5, 38], err: [38, 999] },
  }
  const r = ranges[metric]
  if (!r) return 'gray'
  if (v >= r.ok[0] && v <= r.ok[1]) return 'success'
  if (v >= r.warn[0] && v <= r.warn[1]) return 'warning'
  return 'error'
}

function chipClass(metric, value) {
  return {
    success: 'ok', warning: 'warn', error: 'err', gray: 'gray',
  }[healthStatus(metric, value)] || 'gray'
}

const healthSnapshot = computed(() => props.kpis?.health_snapshot || {})
const hasSnapshot = computed(() => Boolean(healthSnapshot.value.bp_systolic || healthSnapshot.value.glucose || healthSnapshot.value.oxygen || healthSnapshot.value.pulse || healthSnapshot.value.bmi))
const nextAppointment = computed(() => props.kpis?.next_appointment || null)
const lastVisit = computed(() => props.kpis?.last_visit || null)
const activePrescriptionsCount = computed(() => props.kpis?.active_prescriptions_count || 0)
const expiringSoonCount = computed(() => props.kpis?.expiring_soon_count || 0)

const intakePct = computed(() => {
  const i = props.intake
  if (!i?.steps_total) return 0
  return Math.round((Number(i.steps_done || 0) / Number(i.steps_total)) * 100)
})

const allergyChips = computed(() => props.selectedPatient?.allergies || [])

// --- Gráficas de signos (reactivas al tema: se recalculan al cambiar claro/oscuro) ---
const vc = computed(() => props.vital_signs_chart || {})

function makeLine(points, { label, colorKey = 'primary', unit = '', valueKey = 'value' }) {
  const pts = (points || []).filter(p => p && p[valueKey] !== null && p[valueKey] !== undefined)
  if (!pts.length) return null
  const cfg = lineConfig({
    labels: pts.map(p => fmtDayMonth(p.date)),
    data: pts.map(p => Number(p[valueKey])),
    label,
    colorKey,
    fill: 'start',
    optionOverrides: {
      yAxis: { beginAtZero: false, grace: '20%' },
      tooltip: { callbacks: { label: (ctx) => ` ${ctx.formattedValue} ${unit}`.trimEnd() } },
    },
  })
  cfg.options.scales.x.grid = { display: false }
  // Con muchas fechas (consultas + antropometría) las etiquetas se encimaban y giraban: pocas y horizontales.
  cfg.options.scales.x.ticks = { ...cfg.options.scales.x.ticks, maxRotation: 0, autoSkip: true, autoSkipPadding: 12, maxTicksLimit: 5 }
  cfg.options.scales.y.ticks = { ...cfg.options.scales.y.ticks, maxTicksLimit: 4 }
  cfg.data.datasets[0].pointRadius = pts.length > 12 ? 0 : 3
  cfg.data.datasets[0].backgroundColor = hexToRgba(chartColors.value[colorKey] || chartColors.value.primary, 0.1)
  return cfg
}

const bpChart = computed(() => {
  const pts = (vc.value.blood_pressure || []).filter(p => p.systolic && p.diastolic)
  if (!pts.length) return null
  const cfg = makeLine(pts.map(p => ({ date: p.date, value: p.systolic })), { label: t('portal.bp_sys'), unit: 'mmHg' })
  const c = chartColors.value
  cfg.data.datasets.push({
    ...cfg.data.datasets[0],
    label: t('portal.bp_dia'),
    data: pts.map(p => Number(p.diastolic)),
    borderDash: [6, 4],
    backgroundColor: 'transparent',
    fill: false,
    pointStyle: 'rectRot',
    pointBackgroundColor: c.primary,
  })
  cfg.options.plugins.legend = { ...cfg.options.plugins.legend, display: true, position: 'bottom', labels: { ...cfg.options.plugins.legend.labels, boxWidth: 8, boxHeight: 8, padding: 12, font: { size: 12 } } }
  return cfg
})
const glucoseChart = computed(() => makeLine(vc.value.glucose, { label: t('portal.glucose'), unit: 'mg/dL' }))
const weightChart = computed(() => makeLine(vc.value.weight, { label: t('portal.weight'), unit: 'kg' }))
const pulseChart = computed(() => makeLine(vc.value.pulse, { label: t('portal.pulse'), unit: t('portal.unit_bpm') }))
const oxygenChart = computed(() => makeLine(vc.value.oxygen, { label: t('portal.sat_title'), unit: '%' }))
const bmiChart = computed(() => makeLine(vc.value.bmi, { label: t('portal.bmi_title') }))
const temperatureChart = computed(() => makeLine(vc.value.temperature, { label: t('portal.temp_title'), unit: '°C' }))
const respiratoryChart = computed(() => makeLine(vc.value.respiratory_rate, { label: t('portal.rr_title'), unit: t('portal.unit_rpm') }))
const heightLast = computed(() => vc.value.height_last ?? null)

// Último punto de la serie. Las series ya combinan consultas y antropometría (VitalSeriesMerger en el backend);
// si el IMC se calculó con la talla registrada, se avisa junto a la fecha.
function lastOf(points, valueKey = 'value', decimals = 0) {
  const pts = (points || []).filter(p => p && p[valueKey] !== null && p[valueKey] !== undefined)
  if (!pts.length) return null
  const p = pts[pts.length - 1]
  const date = fmtDate(p.date)
  return { value: Number(p[valueKey]).toFixed(decimals), date: p.derived ? `${date} · ${t('portal.bmi_derived')}` : date }
}

const vitalCards = computed(() => {
  const bp = (vc.value.blood_pressure || []).filter(p => p.systolic && p.diastolic)
  const bpLast = bp.length ? bp[bp.length - 1] : null
  return [
    { key: 'bp', icon: 'mdi-heart-pulse', title: t('portal.bp'), unit: 'mmHg', chart: bpChart.value, last: bpLast ? { value: `${Math.round(bpLast.systolic)}/${Math.round(bpLast.diastolic)}`, date: fmtDate(bpLast.date) } : null, empty: t('portal.no_bp') },
    { key: 'glucose', icon: 'mdi-water-outline', title: t('portal.glucose'), unit: 'mg/dL', chart: glucoseChart.value, last: lastOf(vc.value.glucose), empty: t('portal.no_glucose') },
    { key: 'weight', icon: 'mdi-scale-bathroom', title: t('portal.weight'), unit: 'kg', chart: weightChart.value, last: lastOf(vc.value.weight, 'value', 1), empty: t('portal.no_weight') },
    { key: 'pulse', icon: 'mdi-pulse', title: t('portal.pulse'), unit: t('portal.unit_bpm'), chart: pulseChart.value, last: lastOf(vc.value.pulse), empty: t('portal.no_pulse') },
  ]
})
const hasAnyVital = computed(() => vitalCards.value.some(v => v.chart))

const waistChart = computed(() => makeLine(vc.value.waist, { label: t('portal.waist_title'), unit: 'cm' }))
const bodyFatChart = computed(() => makeLine(vc.value.body_fat, { label: t('portal.body_fat_title'), unit: '%' }))

const moreMetrics = computed(() => [
  { key: 'oxygen', icon: 'mdi-lungs', title: t('portal.sat_title'), unit: '%', chart: oxygenChart.value, last: lastOf(vc.value.oxygen), empty: t('portal.no_sat') },
  { key: 'bmi', icon: 'mdi-human', title: t('portal.bmi_title'), unit: '', chart: bmiChart.value, last: lastOf(vc.value.bmi, 'value', 1), empty: t('portal.no_bmi') },
  // Cintura y grasa corporal solo existen en la antropometría (Dietas/Nutrición): se muestran si hay datos.
  ...(waistChart.value ? [{ key: 'waist', icon: 'mdi-tape-measure', title: t('portal.waist_title'), unit: 'cm', chart: waistChart.value, last: lastOf(vc.value.waist, 'value', 1) }] : []),
  ...(bodyFatChart.value ? [{ key: 'body_fat', icon: 'mdi-percent-outline', title: t('portal.body_fat_title'), unit: '%', chart: bodyFatChart.value, last: lastOf(vc.value.body_fat, 'value', 1) }] : []),
  { key: 'temp', icon: 'mdi-thermometer', title: t('portal.temp_title'), unit: '°C', chart: temperatureChart.value, last: lastOf(vc.value.temperature, 'value', 1), empty: t('portal.no_temp') },
  { key: 'rr', icon: 'mdi-weather-windy', title: t('portal.rr_title'), unit: t('portal.unit_rpm'), chart: respiratoryChart.value, last: lastOf(vc.value.respiratory_rate), empty: t('portal.no_rr') },
])

// --- Share Link ---
const showShareDialog = ref(false)
const sharedLink = ref(null)
const sharedLinkId = ref(null)
const loadingLink = ref(false)

async function generateShareLink() {
  loadingLink.value = true
  try {
    const res = await axios.post(route('portal.share.generate'))
    sharedLink.value = res.data.url
    sharedLinkId.value = res.data.link_id ?? null
  } catch {
    showError(t('portal.err_generate_link'))
  } finally {
    loadingLink.value = false
  }
}

async function revokeShareLinks(onlyCurrent) {
  try {
    await axios.post(route('portal.share.revoke'), onlyCurrent && sharedLinkId.value ? { link_id: sharedLinkId.value } : {})
    sharedLink.value = null
    sharedLinkId.value = null
    showInfo(t('portal.link_revoked'))
  } catch {
    showError(t('portal.err_generate_link'))
  }
}

function copyLink() {
  if (sharedLink.value) {
    navigator.clipboard.writeText(sharedLink.value)
    showInfo(t('portal.link_copied'))
  }
}

// --- Telemedicine Schedule ---
const showScheduleDialog = ref(false)
const scheduleDate = ref(null)
const scheduleTime = ref(null)
const scheduleNotes = ref('')
const schedulingLoading = ref(false)

const timeOptions = computed(() => {
  const opts = []
  for (let h = 8; h <= 20; h++) {
    opts.push({ title: `${h}:00`, value: `${String(h).padStart(2, '0')}:00` })
    if (h < 20) opts.push({ title: `${h}:30`, value: `${String(h).padStart(2, '0')}:30` })
  }
  return opts
})

async function scheduleTelemedicine() {
  if (!scheduleDate.value || !scheduleTime.value) {
    showError(t('portal.select_date_time'))
    return
  }
  schedulingLoading.value = true
  try {
    await axios.post(route('portal.schedule-telemedicine'), {
      patient_id: props.selectedPatient?.id,
      date: scheduleDate.value,
      time: scheduleTime.value,
      notes: scheduleNotes.value,
    })
    showSuccess(t('portal.telemed_scheduled'))
    showScheduleDialog.value = false
    scheduleDate.value = null
    scheduleTime.value = null
    scheduleNotes.value = ''
  } catch {
    showError(t('portal.err_schedule_telemed'))
  } finally {
    schedulingLoading.value = false
  }
}

// --- Shared Resource Viewer ---
const showResourceDialog = ref(false)
const viewingResource = ref(null)

function openResource(item) {
  viewingResource.value = item
  showResourceDialog.value = true
}

// --- Cartilla de vacunación (FASE 0 multi-país) ---
const showVaccineDialog = ref(false)
const vaccineSaving = ref(false)
const vaccineForm = ref({
  schedule_item_id: null,
  vaccine_name: '',
  dose_label: '',
  applied_on: null,
  manufacturer: '',
  lot_number: '',
  is_covid: false,
  notes: '',
})

const vaccineScheduleItems = computed(() => props.vaccine_schedule || [])
const appliedVaccines = computed(() => props.patient_vaccines || [])

function openVaccineDialog(scheduleItem = null) {
  vaccineForm.value = {
    schedule_item_id: scheduleItem?.id ?? null,
    vaccine_name: scheduleItem?.name ?? '',
    dose_label: '',
    applied_on: null,
    manufacturer: '',
    lot_number: '',
    is_covid: scheduleItem?.is_covid ?? false,
    notes: '',
  }
  showVaccineDialog.value = true
}

async function saveVaccine() {
  if (!vaccineForm.value.vaccine_name?.trim()) return
  vaccineSaving.value = true
  try {
    await axios.post(route('portal.vaccines.store'), vaccineForm.value)
    showVaccineDialog.value = false
    showSuccess(t('vax.saved'))
    router.reload({ only: ['patient_vaccines'] })
  } catch {
    showError(t('vax.err_save'))
  } finally {
    vaccineSaving.value = false
  }
}

function deleteVaccine(vaccine) {
  if (!window.confirm(t('vax.delete_confirm'))) return
  router.delete(route('portal.vaccines.destroy', vaccine.id), {
    preserveScroll: true,
    onSuccess: () => showSuccess(t('vax.deleted')),
  })
}

// --- Foto de perfil (el paciente sube/toma su foto) ---
const photoInput = ref(null)
const photoUploading = ref(false)
function pickPhoto() { photoInput.value?.click() }
function onPhotoPick(e) {
  const file = e.target.files?.[0]
  if (!file) return
  const fd = new FormData()
  fd.append('photo', file)
  photoUploading.value = true
  router.post(route('portal.photo.upload'), fd, {
    forceFormData: true,
    preserveScroll: true,
    onSuccess: () => showSuccess(t('portal.photo_updated')),
    onError: () => showError(t('portal.photo_error')),
    onFinish: () => { photoUploading.value = false; if (photoInput.value) photoInput.value.value = '' },
  })
}

// --- Chequeos de bienestar (PHQ-9/GAD-7/K6) — mismo backend que la app ---
const SCALES = {
  freq4: {
    es: ['Para nada', 'Varios días', 'Más de la mitad de los días', 'Casi todos los días'],
    ko: ['전혀 없음', '며칠 동안', '절반 이상', '거의 매일'],
    ja: ['全くない', '数日', '半分以上', 'ほとんど毎日'],
  },
  k6: {
    es: ['Nunca', 'Un poco', 'A veces', 'La mayor parte', 'Todo el tiempo'],
    ko: ['전혀 없음', '조금', '때때로', '대부분', '항상'],
    ja: ['全くない', '少しだけ', 'ときどき', 'たいてい', 'いつも'],
  },
}
const checkups = ref([])
const fillingCheckup = ref(null)
const checkAnswers = ref({})
const checkSaving = ref(false)
const checkDone = ref(false)

function loadCheckups() {
  axios.get(route('portal.cuestionarios.index'))
    .then(({ data }) => { checkups.value = data.available || [] })
    .catch(() => { checkups.value = [] })
}

async function openCheckup(code) {
  checkDone.value = false
  checkAnswers.value = {}
  try {
    const { data } = await axios.get(route('portal.cuestionarios.show', code))
    fillingCheckup.value = data.instrument
  } catch {
    showError(t('q.load_error'))
  }
}

function checkScaleOptions() {
  const inst = fillingCheckup.value
  if (!inst) return []
  const scale = inst.subdomains[0]?.items[0]?.scale
  const lang = SCALES[scale]?.[inst.language] ? inst.language : 'es'
  return SCALES[scale]?.[lang] || SCALES.freq4.es
}

function pickCheck(subCode, num, val) {
  checkAnswers.value = { ...checkAnswers.value, [subCode]: { ...(checkAnswers.value[subCode] || {}), [num]: val } }
}

const checkAnswered = computed(() => {
  const inst = fillingCheckup.value
  if (!inst) return 0
  return Object.values(checkAnswers.value[inst.subdomains[0].code] || {}).length
})

async function submitCheckup() {
  const inst = fillingCheckup.value
  if (!inst) return
  checkSaving.value = true
  try {
    await axios.post(route('portal.cuestionarios.submit', inst.code), { responses: checkAnswers.value })
    checkDone.value = true
    loadCheckups()
    setTimeout(() => { fillingCheckup.value = null }, 1600)
  } catch {
    showError(t('q.submit_error'))
  } finally {
    checkSaving.value = false
  }
}

onMounted(() => { if (!props.isDoctor) loadCheckups() })

// Enlace a "Mi privacidad": la Bóveda existe para todo paciente desde 2026-11-09.
const canSeePrivacyPage = computed(() => {
  if (props.isDoctor || !page.props.abilities?.portalVault) return false
  try { return route().has('c26.portal.privacy') } catch { return false }
})
const canSeeAppointments = computed(() => {
  try { return route().has('v2.portal.appointments') } catch { return false }
})
// En la vista previa del médico los enlaces van a las rutas «de un paciente»; las del paciente le darían 403.
const appointmentsHref = computed(() => (props.isDoctor && props.selectedPatient
  ? route('v2.portal.patient.appointments', props.selectedPatient.id)
  : route('v2.portal.appointments')))
const historyHref = computed(() => (props.isDoctor && props.selectedPatient
  ? route('v2.portal.patient.history', props.selectedPatient.id)
  : route('v2.portal.history')))
const patientUploadsCount = computed(() => Number(props.stats?.pending_lab_results || 0))
</script>

<template>
  <Head :title="t('portal.title')" />

  <!-- ============================================ -->
  <!-- VISTA MÉDICO: Sin paciente seleccionado      -->
  <!-- (se conserva en Vuetify: herramienta interna)-->
  <!-- ============================================ -->
  <template v-if="isDoctor && !selectedPatient">
    <h1 class="text-h4 font-weight-bold mb-2">{{ t('portal.title') }}</h1>
    <p class="text-body-1 text-medium-emphasis mb-6">{{ t('portal.doctor_search_subtitle') }}</p>

    <!-- Buscador -->
    <v-text-field
      v-model="searchQuery"
      prepend-inner-icon="mdi-magnify"
      :placeholder="t('portal.search_placeholder')"
      variant="outlined"
      rounded="lg"
      hide-details
      :loading="isSearching"
      class="mb-6"
      style="max-width: 600px"
    />

    <!-- Resultados de búsqueda -->
    <v-row v-if="searchResults.length">
      <v-col v-for="patient in searchResults" :key="patient.id" cols="12" sm="6" md="4" lg="3">
        <v-card
          rounded="xl"
          elevation="0"
          border
          hover
          class="cursor-pointer"
          @click="selectPatient(patient)"
        >
          <v-card-text class="d-flex align-center ga-3 pa-4">
            <v-avatar color="primary" size="48">
              <v-img v-if="patient.photo_url" :src="patient.photo_url" />
              <span v-else class="text-h6 text-white">
                {{ (patient.first_name?.[0] || '') + (patient.paternal_last_name?.[0] || '') }}
              </span>
            </v-avatar>
            <div>
              <div class="font-weight-medium">{{ patient.full_name }}</div>
              <div class="text-caption text-medium-emphasis">
                {{ patient.age }} {{ t('portal.years') }} · {{ patient.sex === 'M' ? t('portal.sex_m') : t('portal.sex_f') }}
              </div>
            </div>
          </v-card-text>
        </v-card>
      </v-col>
    </v-row>

    <!-- Pacientes recientes -->
    <div v-if="recentPatients?.length && !searchQuery">
      <h2 class="text-h6 font-weight-medium mb-4">{{ t('portal.recent_patients') }}</h2>
      <v-row>
        <v-col v-for="patient in recentPatients" :key="patient.id" cols="12" sm="6" md="4" lg="3">
          <v-card
            rounded="xl"
            elevation="0"
            border
            hover
            class="cursor-pointer"
            @click="selectPatient(patient)"
          >
            <v-card-text class="d-flex align-center ga-3 pa-4">
              <v-avatar color="primary-container" size="48">
                <v-img v-if="patient.photo_url" :src="patient.photo_url" />
                <span v-else class="text-body-1 font-weight-medium">
                  {{ (patient.first_name?.[0] || '') + (patient.paternal_last_name?.[0] || '') }}
                </span>
              </v-avatar>
              <div class="flex-grow-1">
                <div class="font-weight-medium">{{ patient.full_name }}</div>
                <div class="text-caption text-medium-emphasis">
                  {{ patient.consultations_count }} {{ t('portal.consultations_count') }}
                  <span v-if="patient.last_visit"> · {{ t('portal.last_abbr') }} {{ formatDate(patient.last_visit) }}</span>
                </div>
              </div>
            </v-card-text>
          </v-card>
        </v-col>
      </v-row>
    </div>

    <EmptyState
      v-if="!recentPatients?.length && !searchQuery"
      icon="mdi-account-search"
      :title="t('portal.no_recent_patients')"
      :subtitle="t('portal.no_recent_patients_sub')"
    />
  </template>

  <!-- ============================================ -->
  <!-- VISTA CON PACIENTE — Tema A "Calma" (2026-11) -->
  <!-- ============================================ -->
  <template v-else-if="selectedPatient || !isDoctor">
    <div class="tema-a pt-wrap">

      <!-- Vista previa del médico: mismas secciones y mismos datos que ve el paciente -->
      <aside v-if="isDoctor && selectedPatient" class="pt-preview" role="note" data-test="portal-preview-banner">
        <span class="pt-preview-ico"><v-icon icon="mdi-eye-outline" size="20" /></span>
        <div class="pt-preview-body">
          <div class="pt-preview-title">{{ t('portal.preview_title') }}</div>
          <div class="pt-preview-text">{{ ti('portal.preview_body', { name: displayName }) }}</div>
        </div>
        <Link :href="route('v2.portal.patient.documents', selectedPatient.id)" class="care-btn-ghost sm">
          <v-icon icon="mdi-file-upload-outline" size="16" /> {{ t('portal.preview_uploads') }}<template v-if="patientUploadsCount"> ({{ patientUploadsCount }})</template>
        </Link>
      </aside>

      <!-- Encabezado del paciente -->
      <header class="pt-hero card">
        <div class="pt-hero-main">
          <button v-if="isDoctor" class="pt-back" :aria-label="t('common.back')" @click="router.visit(route('v2.portal.index'))">
            <v-icon icon="mdi-arrow-left" />
          </button>
          <div class="pt-avatar-wrap">
            <component
              :is="isDoctor ? 'div' : 'button'"
              class="pt-avatar"
              :class="{ clickable: !isDoctor }"
              :aria-label="isDoctor ? undefined : t('portal.change_photo')"
              @click="!isDoctor && pickPhoto()"
            >
              <img v-if="selectedPatient?.photo_url" :src="selectedPatient.photo_url" alt="" />
              <span v-else>{{ (selectedPatient?.first_name?.[0] || displayName[0] || 'P') }}</span>
              <span v-if="photoUploading" class="pt-avatar-load"><v-icon icon="mdi-loading" size="20" class="spin" /></span>
              <span v-else-if="!isDoctor" class="pt-avatar-cam"><v-icon icon="mdi-camera" size="13" /></span>
            </component>
            <input v-if="!isDoctor" ref="photoInput" type="file" accept="image/*" capture="user" class="pt-photo-input" @change="onPhotoPick" />
          </div>
          <div class="pt-hero-text">
            <p v-if="!isDoctor && firstName" class="pt-eyebrow">{{ ti('portal.greeting', { name: firstName }) }}</p>
            <h1 class="pt-name">{{ displayName }}</h1>
            <div class="pt-facts">
              <span v-if="selectedPatient?.age" class="pt-fact">{{ selectedPatient.age }} {{ t('portal.years') }}</span>
              <span v-if="selectedPatient?.sex" class="pt-fact">{{ selectedPatient.sex === 'M' ? t('portal.sex_m') : t('portal.sex_f') }}</span>
              <span v-if="selectedPatient?.blood_type" class="pt-fact"><v-icon icon="mdi-water" size="14" /> {{ t('portal.blood_type') }} {{ selectedPatient.blood_type }}</span>
            </div>
            <div v-if="allergyChips.length" class="pt-allergies">
              <span v-for="allergy in allergyChips" :key="allergy.allergen" class="pt-allergy">
                <v-icon icon="mdi-alert-circle-outline" size="14" />
                {{ t('portal.allergy_to') }} {{ allergy.allergen }}<template v-if="allergy.severity"> · {{ humanSeverity(allergy.severity) }}</template>
              </span>
            </div>
          </div>
        </div>

        <div class="pt-hero-actions">
          <button v-if="isDoctor" class="care-btn-ghost" @click="router.visit(route('v2.patients.show', selectedPatient.id))">
            <v-icon icon="mdi-clipboard-text" size="18" /> {{ t('portal.view_record') }}
          </button>
          <button v-if="isDoctor" class="care-btn-ghost" @click="showScheduleDialog = true">
            <v-icon icon="mdi-video" size="18" /> {{ t('portal.schedule_telemed') }}
          </button>
          <button v-if="!isDoctor" class="care-btn-ghost" @click="showShareDialog = true">
            <v-icon icon="mdi-share-variant-outline" size="18" /> {{ t('portal.share_summary') }}
          </button>
        </div>
      </header>

      <!-- Cuestionario de entrada: invitación mientras no esté completo -->
      <section v-if="!isDoctor && intake && !intake.completed" class="pt-intake card">
        <span class="pt-intake-ico"><v-icon icon="mdi-clipboard-text-outline" size="22" /></span>
        <div class="pt-intake-body">
          <div class="pt-intake-title">{{ t('portal.intake_title') }}</div>
          <div class="row-sub">{{ t('portal.intake_body') }}</div>
          <div v-if="intake.steps_total" class="pt-progress" role="progressbar" :aria-valuenow="intakePct" aria-valuemin="0" aria-valuemax="100">
            <span :style="{ width: Math.max(intakePct, 3) + '%' }" />
          </div>
          <div v-if="intake.steps_total" class="row-sub xs">{{ ti('portal.intake_progress', { done: intake.steps_done || 0, total: intake.steps_total }) }}</div>
        </div>
        <Link :href="route('v2.portal.intake')" class="care-btn">
          {{ intake.steps_done ? t('portal.intake_continue') : t('portal.intake_start') }}
          <v-icon icon="mdi-arrow-right" size="18" />
        </Link>
      </section>

      <!-- Indicadores del paciente -->
      <div class="kpis">
        <component
          :is="canSeeAppointments ? Link : 'div'"
          :href="canSeeAppointments ? appointmentsHref : undefined"
          class="kpi"
          :class="{ accent: nextAppointment, link: canSeeAppointments }"
        >
          <span class="kpi-ico"><v-icon icon="mdi-calendar-clock" size="20" /></span>
          <span class="kpi-label">{{ t('portal.next_appt') }}</span>
          <span class="kpi-val">{{ nextAppointmentLabel(nextAppointment) }}</span>
          <span v-if="nextAppointment?.doctor_name" class="kpi-sub">{{ t('portal.with_doctor') }} {{ nextAppointment.doctor_name }}</span>
        </component>

        <button type="button" class="kpi link" @click="activeTab = 'consultas'">
          <span class="kpi-ico"><v-icon icon="mdi-calendar-check-outline" size="20" /></span>
          <span class="kpi-label">{{ t('portal.last_visit') }}</span>
          <span class="kpi-val">{{ daysAgoLabel(lastVisit?.days_ago) }}</span>
          <span v-if="lastVisit?.doctor_name" class="kpi-sub">{{ t('portal.with_doctor') }} {{ lastVisit.doctor_name }}</span>
        </button>

        <button type="button" class="kpi link" :class="expiringSoonCount > 0 ? 'warn' : ''" @click="activeTab = 'recetas'">
          <span class="kpi-ico"><v-icon icon="mdi-pill" size="20" /></span>
          <span class="kpi-label">{{ t('portal.rx_vigentes') }}</span>
          <span class="kpi-val">{{ activePrescriptionsCount }} <small>{{ activePrescriptionsCount === 1 ? t('portal.active_singular') : t('portal.active_plural') }}</small></span>
          <span v-if="expiringSoonCount > 0" class="kpi-sub warn">{{ expiringSoonCount }} {{ t('portal.expiring_soon') }}</span>
          <span v-else class="kpi-sub">{{ t('portal.view_print') }}</span>
        </button>

        <div class="kpi">
          <span class="kpi-ico"><v-icon icon="mdi-heart-pulse" size="20" /></span>
          <span class="kpi-label">{{ t('portal.my_health') }}</span>
          <span v-if="hasSnapshot" class="chips">
            <span v-if="healthSnapshot.bp_systolic && healthSnapshot.bp_diastolic" class="chip" :class="chipClass('bp_systolic', healthSnapshot.bp_systolic.value)">
              {{ t('portal.abbr_bp') }} {{ Math.round(healthSnapshot.bp_systolic.value) }}/{{ Math.round(healthSnapshot.bp_diastolic.value) }}
            </span>
            <span v-if="healthSnapshot.glucose" class="chip" :class="chipClass('glucose', healthSnapshot.glucose.value)">
              {{ t('portal.abbr_glucose') }} {{ Math.round(healthSnapshot.glucose.value) }}
            </span>
            <span v-if="healthSnapshot.oxygen" class="chip" :class="chipClass('oxygen', healthSnapshot.oxygen.value)">
              {{ t('portal.abbr_spo2') }} {{ Math.round(healthSnapshot.oxygen.value) }}%
            </span>
            <span v-if="healthSnapshot.pulse" class="chip" :class="chipClass('pulse', healthSnapshot.pulse.value)">
              {{ t('portal.abbr_pulse') }} {{ Math.round(healthSnapshot.pulse.value) }}
            </span>
            <span v-if="healthSnapshot.bmi" class="chip" :class="chipClass('bmi', healthSnapshot.bmi.value)">
              {{ t('portal.abbr_bmi') }} {{ Number(healthSnapshot.bmi.value).toFixed(1) }}
            </span>
          </span>
          <span v-else class="kpi-sub">{{ t('portal.no_measures') }}</span>
        </div>
      </div>

      <!-- Pestañas -->
      <nav class="tabs" role="tablist" :aria-label="t('portal.title')">
        <button
          v-for="tab in tabs"
          :id="`tab-${tab.key}`"
          :key="tab.key"
          type="button"
          role="tab"
          class="tab"
          :class="{ on: activeTab === tab.key }"
          :data-tab="tab.key"
          :aria-selected="activeTab === tab.key"
          :aria-controls="`panel-${tab.key}`"
          :tabindex="activeTab === tab.key ? 0 : -1"
          @click="activeTab = tab.key"
          @keydown="onTabKey"
        >
          <v-icon :icon="tab.icon" size="18" />
          <span>{{ tab.label }}</span>
          <span v-if="tab.badge" class="tab-badge">{{ tab.badge }}</span>
        </button>
      </nav>

      <!-- ===================== RESUMEN ===================== -->
      <section v-show="showPanel('resumen')" id="panel-resumen" class="panel" role="tabpanel" aria-labelledby="tab-resumen">
        <div class="resumen-grid">
          <div class="col-main">
            <!-- Signos vitales -->
            <div class="card pad">
              <div class="sec-head">
                <span class="sec-ico"><v-icon icon="mdi-heart-pulse" size="18" /></span>
                <span class="sec-title">{{ t('portal.vitals_title') }}</span>
              </div>
              <p class="row-sub sec-lead">{{ t('portal.vitals_sub') }}</p>
              <div v-if="hasAnyVital" class="vitals">
                <div v-for="v in vitalCards" :key="v.key" class="vital">
                  <div class="vital-head">
                    <v-icon :icon="v.icon" size="18" class="vital-ico" />
                    <span class="vital-name">{{ v.title }}</span>
                  </div>
                  <template v-if="v.chart">
                    <div class="vital-val">{{ v.last?.value }} <small>{{ v.unit }}</small></div>
                    <div class="vital-date">{{ v.last?.date }}</div>
                    <div class="vital-chart" :class="{ tall: v.key === 'bp' }">
                      <Line :data="v.chart.data" :options="v.chart.options" :aria-label="v.title" role="img" />
                    </div>
                  </template>
                  <PortalEmpty v-else compact icon="mdi-chart-timeline-variant" :title="v.empty" />
                </div>
              </div>
              <PortalEmpty v-else icon="mdi-chart-timeline-variant" :title="t('portal.no_vitals_title')" :subtitle="t('portal.no_vitals_sub')" />
            </div>

            <!-- Chequeos de bienestar (PHQ-9/GAD-7/K6) -->
            <div v-if="!isDoctor && checkups.length" class="card pad">
              <div class="sec-head">
                <span class="sec-ico mind"><v-icon icon="mdi-head-heart-outline" size="18" /></span>
                <span class="sec-title">{{ t('portal.checkups_title') }}</span>
              </div>
              <p class="row-sub sec-lead">{{ t('portal.checkups_sub') }}</p>
              <div class="checkups-grid">
                <button v-for="c in checkups" :key="c.code" type="button" class="checkup" @click="openCheckup(c.code)">
                  <span class="checkup-name">{{ c.name }}</span>
                  <span class="checkup-meta">{{ c.items }} {{ t('portal.checkups_items') }} · {{ c.short_name }}</span>
                  <v-icon icon="mdi-chevron-right" size="20" class="checkup-go" />
                </button>
              </div>
            </div>
          </div>

          <div class="col-side">
            <!-- Consultas recientes -->
            <div class="card pad">
              <div class="sec-head">
                <span class="sec-ico"><v-icon icon="mdi-stethoscope" size="18" /></span>
                <span class="sec-title">{{ t('portal.recent_consultations') }}</span>
                <button v-if="recentConsultations.length" type="button" class="sec-link" @click="activeTab = 'consultas'">
                  {{ t('portal.see_all') }} <v-icon icon="mdi-arrow-right" size="16" />
                </button>
              </div>
              <div v-if="recentConsultations.length" class="clist">
                <Link
                  v-for="consultation in recentConsultations"
                  :key="consultation.id"
                  :href="route('v2.portal.consultation.show', consultation.id)"
                  class="citem"
                  :data-consultation-id="consultation.id"
                >
                  <span class="citem-ico date">
                    <span class="d">{{ dateBlock(consultation.consulted_at).day }}</span>
                    <span class="m">{{ dateBlock(consultation.consulted_at).month }}</span>
                  </span>
                  <span class="citem-body">
                    <span class="citem-title clamp">{{ humanDxList(consultation.diagnoses) }}</span>
                    <span class="citem-sub">
                      <span>{{ humanVisitKind(consultation.visit_kind) }}</span>
                      <span aria-hidden="true">·</span>
                      <span>{{ formatDate(consultation.consulted_at) }}</span>
                    </span>
                  </span>
                  <v-icon icon="mdi-chevron-right" size="20" class="chev" />
                </Link>
              </div>
              <PortalEmpty v-else compact icon="mdi-stethoscope" :title="t('portal.no_consultations')" />
            </div>

            <!-- Mi plan de alimentación -->
            <div v-if="dietPlans.length" class="card pad">
              <div class="sec-head">
                <span class="sec-ico"><v-icon icon="mdi-food-apple-outline" size="18" /></span>
                <span class="sec-title">{{ t('portal.diet_plan') }}</span>
              </div>
              <div class="rows">
                <div v-for="plan in dietPlans" :key="plan.id" class="plan">
                  <div class="plan-title">{{ plan.title }}</div>
                  <div class="row-sub xs">{{ formatDate(plan.starts_on) }} – {{ formatDate(plan.ends_on) }}<template v-if="plan.target_kcal_daily"> · {{ t('portal.daily_goal') }} {{ Math.round(plan.target_kcal_daily) }} {{ t('portal.kcal') }}</template></div>
                  <a v-if="plan.has_pdf && !isDoctor" :href="route('v2.portal.diet-plan.pdf', plan.id)" target="_blank" rel="noopener" class="care-btn-ghost sm plan-btn"><v-icon icon="mdi-file-pdf-box" size="16" /> {{ t('portal.view_pdf') }}</a>
                  <div v-else-if="!plan.has_pdf" class="row-sub xs plan-note"><v-icon icon="mdi-information-outline" size="14" /> {{ t('portal.pdf_not_ready') }}</div>
                </div>
              </div>
            </div>

            <!-- Recursos compartidos -->
            <div v-if="sharedResources.length" class="card pad">
              <div class="sec-head">
                <span class="sec-ico"><v-icon icon="mdi-folder-heart-outline" size="18" /></span>
                <span class="sec-title">{{ t('portal.shared_resources') }}</span>
              </div>
              <div class="clist">
                <button v-for="item in sharedResources" :key="item.id" type="button" class="citem" @click="openResource(item)">
                  <span class="citem-ico"><v-icon icon="mdi-file-document-outline" size="20" /></span>
                  <span class="citem-body">
                    <span class="citem-title">{{ item.resource?.name }}</span>
                    <span class="citem-sub"><span class="badge ok">{{ categoryLabel(item.resource?.category) }}</span><span>{{ formatDate(item.applied_at) }}</span></span>
                  </span>
                  <v-icon icon="mdi-chevron-right" size="20" class="chev" />
                </button>
              </div>
            </div>
          </div>
        </div>
      </section>

      <!-- ===================== CONSULTAS ===================== -->
      <section v-show="activeTab === 'consultas'" id="panel-consultas" class="panel" role="tabpanel" aria-labelledby="tab-consultas">
        <div class="card pad">
          <div class="sec-head">
            <span class="sec-ico"><v-icon icon="mdi-stethoscope" size="18" /></span>
            <span class="sec-title">{{ t('portal.all_consultations') }}</span>
            <span v-if="allConsultations.length" class="sec-count">{{ allConsultations.length }}</span>
            <Link :href="historyHref" class="sec-link">{{ t('portal.full_history') }} <v-icon icon="mdi-arrow-right" size="16" /></Link>
          </div>
          <div class="note"><v-icon icon="mdi-shield-check-outline" size="18" /> <span>{{ t('portal.consultas_note') }}</span></div>
          <div v-if="allConsultations.length" class="clist">
            <Link
              v-for="c in allConsultations"
              :key="c.id"
              :href="route('v2.portal.consultation.show', c.id)"
              class="citem"
              :data-consultation-id="c.id"
            >
              <span class="citem-ico date">
                <span class="d">{{ dateBlock(c.consulted_at).day }}</span>
                <span class="m">{{ dateBlock(c.consulted_at).month }}</span>
              </span>
              <span class="citem-body">
                <span class="citem-title">{{ humanDxList(c.diagnoses) }}</span>
                <span class="citem-sub">
                  <span class="badge ok">{{ humanVisitKind(c.visit_kind) }}</span>
                  <span>{{ formatDate(c.consulted_at) }}</span>
                  <span v-if="c.doctor?.user?.name && c.doctor.user.name !== 'Médico'">· {{ c.doctor.user.name }}</span>
                </span>
              </span>
              <v-icon icon="mdi-chevron-right" size="20" class="chev" />
            </Link>
          </div>
          <PortalEmpty v-else icon="mdi-stethoscope" :title="t('portal.no_consultations')" :subtitle="t('portal.no_consultations_sub')" />
        </div>
      </section>

      <!-- ===================== RECETAS ===================== -->
      <section v-show="activeTab === 'recetas'" id="panel-recetas" class="panel" role="tabpanel" aria-labelledby="tab-recetas">
        <div class="card pad">
          <div class="sec-head">
            <span class="sec-ico"><v-icon icon="mdi-pill" size="18" /></span>
            <span class="sec-title">{{ t('portal.active_rx_title') }}</span>
            <span v-if="activeRx.length" class="sec-count">{{ activeRx.length }}</span>
          </div>
          <p v-if="activeRx.length" class="row-sub sec-lead">{{ t('portal.active_rx_note') }}</p>
          <div v-if="activeRx.length" class="rx-list">
            <article v-for="p in activeRx" :key="`a-${p.id}`" class="rx" :class="{ warn: p.status === 'expiring_soon' }">
              <div class="rx-top">
                <span class="rx-ico"><v-icon icon="mdi-pill" size="20" /></span>
                <div class="rx-main">
                  <div class="rx-name">{{ p.medication_name || t('portal.medication_fallback') }}</div>
                  <div v-if="p.dosage" class="rx-dose">{{ p.dosage }}</div>
                </div>
                <span class="badge" :class="p.status === 'expiring_soon' ? 'warn' : 'ok'">{{ p.vigency_label }}</span>
              </div>
              <div v-if="p.frequency || p.duration || p.route" class="rx-sig">
                <span v-if="p.frequency"><v-icon icon="mdi-clock-outline" size="15" /> {{ p.frequency }}</span>
                <span v-if="p.duration"><v-icon icon="mdi-calendar-range" size="15" /> {{ p.duration }}</span>
                <span v-if="p.route"><v-icon icon="mdi-routes" size="15" /> {{ p.route }}</span>
              </div>
              <p v-if="p.instructions" class="rx-instr">{{ p.instructions }}</p>
              <div class="rx-foot">
                <span class="row-sub xs">{{ t('portal.prescribed_on') }} {{ formatDate(p.consultation_date) }}</span>
                <span v-if="p.controlled_group" class="badge err">{{ t('portal.controlled_group') }} {{ p.controlled_group }}</span>
                <a v-if="p.print_url && !isDoctor" :href="p.print_url" target="_blank" rel="noopener" class="care-btn-ghost sm rx-print"><v-icon icon="mdi-printer-outline" size="16" /> {{ t('portal.print_rx') }}</a>
              </div>
            </article>
          </div>
          <PortalEmpty v-else icon="mdi-pill-off" :title="t('portal.no_active_rx')" :subtitle="t('portal.no_active_rx_sub')" />
        </div>

        <div v-if="expiredRx.length" class="card pad">
          <div class="sec-head">
            <span class="sec-ico muted"><v-icon icon="mdi-history" size="18" /></span>
            <span class="sec-title">{{ t('portal.expired_rx_title') }}</span>
            <span class="sec-count">{{ expiredRx.length }}</span>
          </div>
          <p class="row-sub sec-lead">{{ t('portal.expired_rx_note') }}</p>
          <div class="rows">
            <div v-for="p in expiredRx.slice(0, expiredVisible)" :key="`e-${p.id}`" class="rx-old">
              <div class="rx-old-main">
                <div class="row-title"><strong>{{ p.medication_name || t('portal.medication_fallback') }}</strong><span v-if="p.dosage" class="row-sub">{{ p.dosage }}</span><span v-if="p.controlled_group" class="badge err">{{ t('portal.group') }} {{ p.controlled_group }}</span></div>
                <div class="row-sub xs">
                  <span v-if="p.frequency">{{ p.frequency }}</span><span v-if="p.duration"> · {{ p.duration }}</span> · {{ t('portal.prescribed_on') }} {{ formatDate(p.consultation_date) }}
                </div>
              </div>
              <a v-if="p.print_url && !isDoctor" :href="p.print_url" target="_blank" rel="noopener" class="icon-btn" :title="t('portal.print_rx_reference')" :aria-label="t('portal.print_rx_reference')"><v-icon icon="mdi-file-document-outline" size="20" /></a>
            </div>
          </div>
          <div v-if="expiredRx.length > expiredVisible" class="center">
            <button type="button" class="care-btn-outline sm" @click="expiredVisible += 20">{{ t('portal.see_more_historical') }} ({{ expiredRx.length - expiredVisible }} {{ t('portal.remaining') }})</button>
          </div>
        </div>
      </section>

      <!-- ===================== ESTUDIOS ===================== -->
      <section v-show="activeTab === 'estudios'" id="panel-estudios" class="panel" role="tabpanel" aria-labelledby="tab-estudios">
        <!-- Laboratorio -->
        <div class="card pad">
          <div class="sec-head">
            <span class="sec-ico"><v-icon icon="mdi-flask-outline" size="18" /></span>
            <span class="sec-title">{{ t('portal.lab_results') }}</span>
            <span v-if="labResults.length" class="sec-count">{{ labResults.length }}</span>
          </div>
          <div v-if="labResults.length" class="rows">
            <div v-for="r in labResults" :key="r.id" class="study">
              <div class="row-title">
                <strong>{{ r.name || t('portal.result_fallback') }}</strong>
                <span v-if="r.category" class="badge gray">{{ r.category }}</span>
                <span v-if="r.uploaded_by_patient" class="badge info">{{ t('portal.uploaded_by_me') }}</span>
                <span class="row-sub xs study-date">{{ formatDate(r.observed_at) }}</span>
              </div>
              <p v-if="r.result_text" class="prose study-text">{{ r.result_text }}</p>
              <a v-if="r.file_url" :href="r.file_url" target="_blank" rel="noopener" class="link-btn"><v-icon icon="mdi-paperclip" size="16" /> {{ t('portal.view_file') }}</a>
            </div>
          </div>
          <PortalEmpty v-else compact icon="mdi-flask-empty-outline" :title="t('portal.no_lab_results')" />
        </div>

        <!-- Imagen -->
        <div class="card pad">
          <div class="sec-head">
            <span class="sec-ico"><v-icon icon="mdi-radiology-box-outline" size="18" /></span>
            <span class="sec-title">{{ t('portal.radiology') }}</span>
            <span v-if="radiologyUploads.length + radiologyReports.length" class="sec-count">{{ radiologyUploads.length + radiologyReports.length }}</span>
          </div>
          <div v-if="radiologyUploads.length || radiologyReports.length" class="rows">
            <div v-for="r in radiologyReports" :key="`rep-${r.id}`" class="study">
              <div class="row-title">
                <strong>{{ r.title || t('portal.report_fallback') }}</strong>
                <span v-if="r.title" class="badge gray">{{ t('portal.report_badge') }}</span>
                <span class="row-sub xs study-date">{{ formatDate(r.reported_at) }}</span>
              </div>
              <p v-if="r.impression" class="prose study-text">{{ r.impression }}</p>
              <p v-if="r.findings" class="prose study-text">{{ r.findings }}</p>
              <p v-if="!r.impression && !r.findings" class="row-sub xs">{{ t('portal.report_pending_text') }}</p>
            </div>
            <div v-for="u in radiologyUploads" :key="`up-${u.id}`" class="study">
              <div class="row-title">
                <strong>{{ u.study_description || t('portal.study_fallback') }}</strong>
                <span v-if="u.modality" class="badge gray">{{ u.modality }}</span>
                <span class="row-sub xs study-date">{{ formatDate(u.study_date || u.created_at) }}</span>
              </div>
            </div>
          </div>
          <PortalEmpty v-else compact icon="mdi-image-off-outline" :title="t('portal.no_radiology')" />
        </div>

        <!-- Bioseñales -->
        <div class="card pad">
          <div class="sec-head">
            <span class="sec-ico"><v-icon icon="mdi-waveform" size="18" /></span>
            <span class="sec-title">{{ t('portal.biosignals') }}</span>
            <span v-if="biosignals.length" class="sec-count">{{ biosignals.length }}</span>
          </div>
          <div v-if="biosignals.length" class="rows">
            <div v-for="b in biosignals" :key="b.id" class="study">
              <div class="row-title">
                <strong>{{ b.study_type || t('portal.study_fallback') }}</strong>
                <span v-if="b.duration_seconds" class="badge gray">{{ fmtDuration(b.duration_seconds) }}</span>
                <span class="row-sub xs study-date">{{ formatDate(b.recorded_at) }}</span>
              </div>
              <p v-if="b.notes" class="prose study-text">{{ b.notes }}</p>
            </div>
          </div>
          <PortalEmpty v-else compact icon="mdi-waveform" :title="t('portal.no_biosignals')" />
        </div>
      </section>

      <!-- ===================== MI INFORMACIÓN ===================== -->
      <section v-show="activeTab === 'mi-info'" id="panel-mi-info" class="panel" role="tabpanel" aria-labelledby="tab-mi-info">
        <div class="info-grid">
          <!-- Alergias -->
          <div class="card pad">
            <div class="sec-head">
              <span class="sec-ico alert"><v-icon icon="mdi-alert-circle-outline" size="18" /></span>
              <span class="sec-title">{{ t('portal.allergies') }}</span>
              <span v-if="allergies.length" class="sec-count">{{ allergies.length }}</span>
            </div>
            <div v-if="allergies.length" class="rows">
              <div v-for="al in allergies" :key="al.id">
                <div class="row-title"><strong>{{ al.allergen }}</strong><span v-if="al.severity" class="badge" :class="severityTone(al.severity)">{{ humanSeverity(al.severity) }}</span></div>
                <div v-if="al.reaction_description" class="row-sub">{{ al.reaction_description }}</div>
              </div>
            </div>
            <PortalEmpty v-else compact icon="mdi-check-circle-outline" :title="t('portal.no_allergies')" />
          </div>

          <!-- Antecedentes -->
          <div class="card pad">
            <div class="sec-head">
              <span class="sec-ico"><v-icon icon="mdi-history" size="18" /></span>
              <span class="sec-title">{{ t('portal.antecedents') }}</span>
              <span v-if="antecedents.length" class="sec-count">{{ antecedents.length }}</span>
              <Link v-if="!isDoctor" :href="route('v2.portal.intake')" class="sec-link">{{ t('portal.update_my_history') }}</Link>
            </div>
            <div v-if="antecedents.length" class="rows">
              <div v-for="a in antecedents" :key="a.id">
                <div class="row-title"><strong>{{ humanAntecedent(a.antecedent_type) }}</strong><span v-if="a.is_denied" class="badge gray">{{ t('portal.denied') }}</span></div>
                <div v-if="a.description" class="row-sub">{{ a.description }}</div>
              </div>
            </div>
            <PortalEmpty v-else compact icon="mdi-history" :title="t('portal.no_antecedents')" />
          </div>

          <!-- Diagnósticos -->
          <div class="card pad">
            <div class="sec-head">
              <span class="sec-ico"><v-icon icon="mdi-clipboard-pulse-outline" size="18" /></span>
              <span class="sec-title">{{ t('portal.diagnoses') }}</span>
              <span v-if="diagnoses.length" class="sec-count">{{ diagnoses.length }}</span>
            </div>
            <div v-if="diagnoses.length" class="rows">
              <div v-for="(d, idx) in diagnoses" :key="`${d.code || idx}-${idx}`">
                <div class="row-title"><strong>{{ nameOfDx(d) }}</strong><span v-if="d.code" class="badge code">{{ d.code }}</span></div>
                <div v-if="d.date" class="row-sub xs">{{ formatDate(d.date) }}</div>
              </div>
            </div>
            <PortalEmpty v-else compact icon="mdi-clipboard-pulse-outline" :title="t('portal.no_diagnoses')" />
          </div>

          <!-- Aseguradoras -->
          <div class="card pad">
            <div class="sec-head">
              <span class="sec-ico"><v-icon icon="mdi-shield-account-outline" size="18" /></span>
              <span class="sec-title">{{ t('portal.insurances') }}</span>
            </div>
            <div v-if="insurances.length" class="rows">
              <div v-for="ins in insurances" :key="ins.id">
                <div class="row-title"><strong>{{ ins.insurance_company || t('portal.insurance_fallback') }}</strong><span v-if="ins.is_active" class="badge ok">{{ t('portal.active') }}</span></div>
                <div class="row-sub"><span v-if="ins.policy_number">{{ t('portal.policy') }} {{ ins.policy_number }}</span><span v-if="ins.plan_name"> · {{ ins.plan_name }}</span></div>
                <div v-if="ins.valid_from || ins.valid_until" class="row-sub xs">{{ t('portal.validity') }} {{ ins.valid_from ? formatDate(ins.valid_from) : '—' }} – {{ ins.valid_until ? formatDate(ins.valid_until) : '—' }}</div>
              </div>
            </div>
            <PortalEmpty v-else compact icon="mdi-shield-outline" :title="t('portal.no_insurances')" />
          </div>

          <!-- Archivos compartidos por el médico -->
          <div class="card pad span-2">
            <div class="sec-head">
              <span class="sec-ico"><v-icon icon="mdi-file-multiple-outline" size="18" /></span>
              <span class="sec-title">{{ t('portal.shared_files') }}</span>
              <span v-if="sharedFiles.length" class="sec-count">{{ sharedFiles.length }}</span>
            </div>
            <div v-if="sharedFiles.length" class="clist">
              <div v-for="f in sharedFiles" :key="f.id" class="citem static">
                <span class="citem-ico"><v-icon icon="mdi-file-outline" size="20" /></span>
                <span class="citem-body">
                  <span class="citem-title">{{ f.original_name || t('portal.file_fallback') }}</span>
                  <span class="citem-sub"><span v-if="f.category" class="badge gray">{{ f.category }}</span><span>{{ formatDate(f.document_date || f.created_at) }}</span><span v-if="f.description">· {{ f.description }}</span></span>
                </span>
              </div>
            </div>
            <PortalEmpty v-else compact icon="mdi-file-hidden" :title="t('portal.no_shared_files')" />
          </div>

          <!-- Cartilla de vacunación -->
          <div class="card pad span-2">
            <div class="sec-head">
              <span class="sec-ico"><v-icon icon="mdi-needle" size="18" /></span>
              <span class="sec-title">{{ t('vax.title') }}</span>
              <span v-if="appliedVaccines.length" class="sec-count">{{ appliedVaccines.length }}</span>
              <button v-if="!isDoctor" type="button" class="care-btn-ghost sm head-btn" @click="openVaccineDialog()"><v-icon icon="mdi-plus" size="16" /> {{ t('vax.add') }}</button>
            </div>
            <p class="row-sub sec-lead">{{ t('vax.disclaimer') }}</p>

            <div v-if="appliedVaccines.length" class="rows">
              <div v-for="v in appliedVaccines" :key="v.id" class="vac-item">
                <div class="vac-main">
                  <div class="row-title">
                    <strong>{{ v.vaccine_name }}</strong>
                    <span v-if="v.dose_label" class="badge gray">{{ v.dose_label }}</span>
                    <span v-if="v.is_covid" class="badge info">{{ t('vax.covid_badge') }}</span>
                    <span class="badge" :class="v.validated ? 'ok' : 'gray'">{{ v.validated ? t('vax.validated') : t('vax.pending_validation') }}</span>
                  </div>
                  <div class="row-sub xs"><span v-if="v.applied_on">{{ formatDate(v.applied_on) }}</span><span v-if="v.manufacturer"> · {{ v.manufacturer }}</span><span v-if="v.lot_number"> · {{ t('cd.vaccine_lot') }} {{ v.lot_number }}</span></div>
                </div>
                <button v-if="v.can_delete && !isDoctor" type="button" class="icon-btn danger" :aria-label="t('vax.delete_confirm')" @click="deleteVaccine(v)"><v-icon icon="mdi-delete-outline" size="18" /></button>
              </div>
            </div>
            <PortalEmpty v-else compact icon="mdi-needle" :title="t('vax.no_applied')" />

            <details class="vax-schedule">
              <summary><v-icon icon="mdi-chevron-down" size="18" class="acc-chev" /> {{ t('vax.schedule_title') }} <span v-if="vaccineScheduleItems.length" class="sec-count">({{ vaccineScheduleItems.length }})</span></summary>
              <div v-if="!vaccineScheduleItems.length" class="row-sub" style="padding-top:8px">{{ t('vax.no_schedule') }}</div>
              <div v-else class="vgrid">
                <div v-for="item in vaccineScheduleItems" :key="item.id" class="card-inner vcell">
                  <div class="row-title vcell-title">
                    {{ item.name }}
                    <span v-if="item.is_covid" class="badge info">{{ t('vax.covid_badge') }}</span>
                  </div>
                  <div v-if="item.disease" class="row-sub xs">{{ item.disease }}</div>
                  <div class="row-sub xs"><span v-if="item.recommended_age">{{ item.recommended_age }}</span><span v-if="item.doses"> · {{ item.doses }} {{ t('vax.doses') }}</span></div>
                  <button v-if="!isDoctor" type="button" class="link-btn vcell-add" @click="openVaccineDialog(item)"><v-icon icon="mdi-plus" size="16" /> {{ t('vax.add') }}</button>
                </div>
              </div>
            </details>
          </div>
        </div>
      </section>

      <!-- Más mediciones (pestaña Mi información) -->
      <section v-if="vital_signs_chart" v-show="activeTab === 'mi-info'" class="panel">
        <div class="card pad">
          <div class="sec-head">
            <span class="sec-ico"><v-icon icon="mdi-chart-multiple" size="18" /></span>
            <span class="sec-title">{{ t('portal.more_metrics') }}</span>
          </div>
          <div class="vitals four">
            <div v-for="v in moreMetrics" :key="v.key" class="vital">
              <div class="vital-head">
                <v-icon :icon="v.icon" size="18" class="vital-ico" />
                <span class="vital-name">{{ v.title }}</span>
              </div>
              <template v-if="v.chart">
                <div class="vital-val">{{ v.last?.value }} <small>{{ v.unit }}</small></div>
                <div class="vital-date">{{ v.last?.date }}</div>
                <div class="vital-chart"><Line :data="v.chart.data" :options="v.chart.options" :aria-label="v.title" role="img" /></div>
              </template>
              <PortalEmpty v-else compact icon="mdi-chart-timeline-variant" :title="v.empty" />
            </div>
            <div class="vital">
              <div class="vital-head">
                <v-icon icon="mdi-human-male-height" size="18" class="vital-ico" />
                <span class="vital-name">{{ t('portal.height_title') }}</span>
              </div>
              <template v-if="heightLast">
                <div class="vital-val">{{ heightLast }} <small>m</small></div>
                <div class="vital-date">{{ t('portal.height_unit_caption') }}</div>
              </template>
              <PortalEmpty v-else compact icon="mdi-human-male-height" :title="t('portal.no_height')" />
            </div>
          </div>
        </div>
      </section>

      <!-- Privacidad visible -->
      <aside v-if="!isDoctor" class="pt-privacy">
        <span class="sec-ico"><v-icon icon="mdi-shield-lock-outline" size="18" /></span>
        <div class="pt-privacy-text">
          <strong>{{ t('portal.privacy_title') }}</strong>
          <span>{{ t('portal.privacy_body') }}</span>
        </div>
        <Link v-if="canSeePrivacyPage" :href="route('c26.portal.privacy')" class="sec-link">{{ t('portal.privacy_cta') }} <v-icon icon="mdi-arrow-right" size="16" /></Link>
      </aside>

      <!-- Modal de chequeo -->
      <div v-if="fillingCheckup" class="tema-a-modal-bg" @click.self="fillingCheckup = null">
        <div class="tema-a-modal cmodal" role="dialog" aria-modal="true" :aria-label="fillingCheckup.short_name">
          <template v-if="!checkDone">
            <div class="m-head">
              <div>
                <div class="m-title">{{ fillingCheckup.short_name }}</div>
                <div class="row-sub xs">{{ fillingCheckup.subdomains[0].label }} · {{ checkAnswered }}/{{ fillingCheckup.subdomains[0].items.length }}</div>
              </div>
              <button type="button" class="m-x" :aria-label="t('common.close')" @click="fillingCheckup = null"><v-icon icon="mdi-close" /></button>
            </div>
            <div class="m-body cmodal-body">
              <div v-for="it in fillingCheckup.subdomains[0].items" :key="it.number" class="cq">
                <div class="cq-text">{{ it.number }}. {{ it.text }}</div>
                <div class="cq-opts">
                  <button
                    v-for="(label, v) in checkScaleOptions()"
                    :key="v"
                    type="button"
                    class="cq-opt"
                    :class="{ on: checkAnswers[fillingCheckup.subdomains[0].code]?.[it.number] === v }"
                    :aria-pressed="checkAnswers[fillingCheckup.subdomains[0].code]?.[it.number] === v"
                    @click="pickCheck(fillingCheckup.subdomains[0].code, it.number, v)"
                  >{{ label }}</button>
                </div>
              </div>
            </div>
            <div class="m-foot">
              <button
                type="button"
                class="care-btn block"
                :disabled="checkAnswered < fillingCheckup.subdomains[0].items.length || checkSaving"
                @click="submitCheckup"
              >
                {{ checkAnswered < fillingCheckup.subdomains[0].items.length ? ti('q.answer_all', { n: fillingCheckup.subdomains[0].items.length }) : t('common.send') }}
              </button>
            </div>
          </template>
          <div v-else class="cmodal-done">
            <span class="done-ico"><v-icon icon="mdi-check" size="36" /></span>
            <div class="cmodal-done-title">{{ t('q.thanks') }}</div>
            <div class="row-sub" style="text-align:center">{{ t('q.thanks_body') }}</div>
          </div>
        </div>
      </div>
    </div>
  </template>

  <!-- ============================================ -->
  <!-- MODALES — Tema A "Calma"                     -->
  <!-- ============================================ -->

  <!-- Compartir resumen -->
  <div v-if="showShareDialog" class="tema-a-modal-bg" @click.self="showShareDialog = false; sharedLink = null">
    <div class="tema-a-modal" role="dialog" aria-modal="true" :aria-label="t('portal.share_summary_title')">
      <div class="m-head">
        <div class="m-title">{{ t('portal.share_summary_title') }}</div>
        <button type="button" class="m-x" :aria-label="t('common.close')" @click="showShareDialog = false; sharedLink = null"><v-icon icon="mdi-close" /></button>
      </div>
      <div class="m-body">
        <div class="note"><v-icon icon="mdi-information-outline" size="18" /> <span>{{ t('portal.share_disclaimer') }}</span></div>

        <button v-if="!sharedLink" type="button" class="care-btn block" :disabled="loadingLink" @click="generateShareLink">
          <v-icon icon="mdi-link-variant" size="18" /> {{ t('portal.generate_secure_link') }}
        </button>
        <template v-else>
          <div class="field">
            <label class="field-label" for="pt-share-link">{{ t('portal.share_summary_title') }}</label>
            <div style="display:flex;gap:8px">
              <input id="pt-share-link" class="input" :value="sharedLink" readonly style="flex:1" />
              <button type="button" class="care-btn-ghost" :title="t('portal.link_copied')" :aria-label="t('portal.link_copied')" @click="copyLink"><v-icon icon="mdi-content-copy" size="18" /></button>
            </div>
          </div>
          <a class="care-btn block" :href="`https://wa.me/?text=${encodeURIComponent('Mi resumen médico: ' + sharedLink)}`" target="_blank" rel="noopener">
            <v-icon icon="mdi-whatsapp" size="18" /> {{ t('portal.send_whatsapp') }}
          </a>
          <button type="button" class="care-btn-ghost block" style="margin-top:8px" @click="revokeShareLinks(true)">
            <v-icon icon="mdi-link-variant-off" size="18" /> {{ t('portal.revoke_link') }}
          </button>
        </template>
        <button v-if="!sharedLink" type="button" class="care-btn-ghost block" style="margin-top:8px" @click="revokeShareLinks(false)">
          <v-icon icon="mdi-link-variant-off" size="18" /> {{ t('portal.revoke_all_links') }}
        </button>
      </div>
      <div class="m-foot">
        <button type="button" class="care-btn-ghost" @click="showShareDialog = false; sharedLink = null">{{ t('common.close') }}</button>
      </div>
    </div>
  </div>

  <!-- Agendar telemedicina -->
  <div v-if="showScheduleDialog" class="tema-a-modal-bg" @click.self="showScheduleDialog = false">
    <div class="tema-a-modal" role="dialog" aria-modal="true" :aria-label="t('portal.schedule_dialog_title')">
      <div class="m-head">
        <div class="m-title">{{ t('portal.schedule_dialog_title') }}</div>
        <button type="button" class="m-x" :aria-label="t('common.close')" @click="showScheduleDialog = false"><v-icon icon="mdi-close" /></button>
      </div>
      <div class="m-body">
        <div class="field">
          <label class="field-label" for="pt-sched-date">{{ t('portal.date') }}</label>
          <input id="pt-sched-date" v-model="scheduleDate" type="date" class="input" :min="new Date().toISOString().split('T')[0]" />
        </div>
        <div class="field">
          <label class="field-label" for="pt-sched-time">{{ t('portal.time') }}</label>
          <select id="pt-sched-time" v-model="scheduleTime" class="select">
            <option :value="null" disabled>{{ t('portal.select_time') }}</option>
            <option v-for="opt in timeOptions" :key="opt.value" :value="opt.value">{{ opt.title }}</option>
          </select>
        </div>
        <div class="field">
          <label class="field-label" for="pt-sched-notes">{{ t('portal.notes_optional') }}</label>
          <textarea id="pt-sched-notes" v-model="scheduleNotes" class="textarea" rows="2" :placeholder="t('portal.consult_reason_placeholder')"></textarea>
        </div>
      </div>
      <div class="m-foot">
        <button type="button" class="care-btn-ghost" @click="showScheduleDialog = false">{{ t('common.cancel') }}</button>
        <button type="button" class="care-btn" :disabled="schedulingLoading" @click="scheduleTelemedicine">
          <v-icon icon="mdi-video" size="18" /> {{ t('portal.schedule_action') }}
        </button>
      </div>
    </div>
  </div>

  <!-- Ver recurso compartido -->
  <div v-if="showResourceDialog && viewingResource" class="tema-a-modal-bg" @click.self="showResourceDialog = false">
    <div class="tema-a-modal" role="dialog" aria-modal="true" :aria-label="viewingResource.resource?.name">
      <div class="m-head">
        <div class="m-title">{{ viewingResource.resource?.name }}</div>
        <button type="button" class="m-x" :aria-label="t('common.close')" @click="showResourceDialog = false"><v-icon icon="mdi-close" /></button>
      </div>
      <div class="m-body">
        <div style="display:flex;align-items:center;gap:8px;margin-bottom:14px">
          <span class="badge ok">{{ categoryLabel(viewingResource.resource?.category) }}</span>
          <span class="m-meta">{{ formatDate(viewingResource.applied_at) }}<template v-if="viewingResource.applied_by?.name"> · {{ t('portal.by') }} {{ viewingResource.applied_by.name }}</template></span>
        </div>

        <div v-if="viewingResource.custom_notes" class="note" style="display:block">
          <div style="font-weight:600;margin-bottom:4px">{{ t('portal.doctor_notes') }}</div>
          {{ viewingResource.custom_notes }}
        </div>

        <div v-if="viewingResource.resource?.content" class="m-content">{{ viewingResource.resource.content }}</div>

        <a v-if="viewingResource.resource?.file" class="care-btn" style="margin-top:16px"
           :href="route('files.download', viewingResource.resource.file.id)" target="_blank" rel="noopener">
          <v-icon icon="mdi-download" size="18" /> {{ t('portal.download') }} {{ viewingResource.resource.file.original_name }}
        </a>
      </div>
      <div class="m-foot">
        <button type="button" class="care-btn-ghost" @click="showResourceDialog = false">{{ t('common.close') }}</button>
      </div>
    </div>
  </div>

  <!-- Registrar vacuna -->
  <div v-if="showVaccineDialog" class="tema-a-modal-bg" @click.self="showVaccineDialog = false">
    <div class="tema-a-modal" role="dialog" aria-modal="true" :aria-label="t('vax.add_title')">
      <div class="m-head">
        <div class="m-title">{{ t('vax.add_title') }}</div>
        <button type="button" class="m-x" :aria-label="t('common.close')" @click="showVaccineDialog = false"><v-icon icon="mdi-close" /></button>
      </div>
      <div class="m-body">
        <div class="field">
          <label class="field-label" for="pt-vax-name">{{ t('vax.vaccine_name') }}</label>
          <input id="pt-vax-name" v-model="vaccineForm.vaccine_name" class="input" />
        </div>
        <div class="field">
          <label class="field-label" for="pt-vax-dose">{{ t('vax.dose_label') }}</label>
          <input id="pt-vax-dose" v-model="vaccineForm.dose_label" class="input" />
        </div>
        <div class="field">
          <label class="field-label" for="pt-vax-date">{{ t('vax.applied_on') }}</label>
          <input id="pt-vax-date" v-model="vaccineForm.applied_on" type="date" class="input" :max="new Date().toISOString().split('T')[0]" />
        </div>
        <div style="display:grid;grid-template-columns:1fr 1fr;gap:12px">
          <div class="field">
            <label class="field-label" for="pt-vax-man">{{ t('vax.manufacturer') }}</label>
            <input id="pt-vax-man" v-model="vaccineForm.manufacturer" class="input" />
          </div>
          <div class="field">
            <label class="field-label" for="pt-vax-lot">{{ t('vax.lot_number') }}</label>
            <input id="pt-vax-lot" v-model="vaccineForm.lot_number" class="input" />
          </div>
        </div>
        <label class="field m-check">
          <input v-model="vaccineForm.is_covid" type="checkbox" />
          <span>{{ t('vax.is_covid') }}</span>
        </label>
        <div class="field">
          <label class="field-label" for="pt-vax-notes">{{ t('vax.notes') }}</label>
          <textarea id="pt-vax-notes" v-model="vaccineForm.notes" class="textarea" rows="2"></textarea>
        </div>
      </div>
      <div class="m-foot">
        <button type="button" class="care-btn-ghost" @click="showVaccineDialog = false">{{ t('common.cancel') }}</button>
        <button type="button" class="care-btn" :disabled="vaccineSaving || !vaccineForm.vaccine_name?.trim()" @click="saveVaccine">
          <v-icon icon="mdi-needle" size="18" /> {{ t('vax.save') }}
        </button>
      </div>
    </div>
  </div>

</template>

<style scoped>
/* ===========================================================
   Portal del paciente — página principal.
   Tokens y piezas comunes (tarjetas, botones, listas, modales) en resources/css/portal-tema-a.css.
   Aquí solo el acomodo propio de esta página. Sin colores fijos: todo sale de --pt-* (tema de Vuetify).
   =========================================================== */
.pt-wrap { max-width: 1120px; }

/* Encabezado */
.pt-hero { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 20px; padding: 24px; margin-bottom: 16px; background: linear-gradient(135deg, var(--pt-accent-soft), transparent 60%), var(--pt-card); }
.pt-hero-main { display: flex; align-items: center; gap: 20px; min-width: 0; }
.pt-hero-text { min-width: 0; }
.pt-eyebrow { margin: 0 0 2px; font-size: 14px; font-weight: 600; color: var(--pt-accent-ink); }
.pt-name { font-size: 28px; font-weight: 700; letter-spacing: -0.025em; line-height: 1.15; margin: 0; }
.pt-facts { margin-top: 8px; display: flex; flex-wrap: wrap; gap: 6px; }
.pt-fact { display: inline-flex; align-items: center; gap: 4px; padding: 3px 10px; border-radius: 999px; background: var(--pt-chip); font-size: 13px; font-weight: 500; color: var(--pt-soft); }
.pt-allergies { margin-top: 8px; display: flex; flex-wrap: wrap; gap: 6px; }
.pt-allergy { display: inline-flex; align-items: center; gap: 4px; border-radius: 999px; background: var(--pt-err-soft); padding: 3px 10px; font-size: 13px; font-weight: 600; color: var(--pt-err); }
.pt-hero-actions { display: flex; flex-wrap: wrap; gap: 8px; }
.pt-avatar-wrap { position: relative; flex-shrink: 0; }
.pt-avatar { display: grid; place-items: center; height: 72px; width: 72px; overflow: hidden; border-radius: 999px; background: var(--pt-accent); color: var(--pt-on-accent); font-size: 28px; font-weight: 700; box-shadow: 0 0 0 4px var(--pt-card); }
.pt-avatar img { height: 100%; width: 100%; object-fit: cover; }
.pt-avatar.clickable { padding: 0; border: 0; cursor: pointer; position: relative; font-family: inherit; }
.pt-avatar-cam { position: absolute; right: 0; bottom: 0; display: grid; place-items: center; height: 24px; width: 24px; border-radius: 999px; background: var(--pt-card); color: var(--pt-accent-ink); box-shadow: 0 1px 3px rgba(0, 0, 0, .2); }
.pt-avatar-load { position: absolute; inset: 0; display: grid; place-items: center; border-radius: 999px; background: rgba(0, 0, 0, .4); color: #fff; }
.pt-photo-input { display: none; }
.spin { animation: pt-spin 1s linear infinite; }
@keyframes pt-spin { to { transform: rotate(360deg); } }
@media (max-width: 599px) {
  .pt-hero { padding: 20px 16px; gap: 16px; }
  .pt-hero-main { gap: 14px; align-items: flex-start; }
  .pt-avatar { height: 56px; width: 56px; font-size: 22px; }
  .pt-name { font-size: 22px; }
  .pt-hero-actions { width: 100%; }
  .pt-hero-actions > * { flex: 1; }
}

/* Historia clínica pendiente */
.pt-intake { display: flex; flex-wrap: wrap; align-items: center; gap: 16px; padding: 18px 20px; margin-bottom: 16px; border-color: var(--pt-accent-line); }
.pt-intake-ico { display: grid; place-items: center; height: 44px; width: 44px; border-radius: 14px; background: var(--pt-accent); color: var(--pt-on-accent); flex-shrink: 0; }
.pt-intake-body { flex: 1; min-width: 220px; }
.pt-intake-title { font-weight: 600; font-size: 16px; }
.pt-progress { margin: 10px 0 4px; height: 6px; border-radius: 999px; background: var(--pt-accent-soft-2); overflow: hidden; max-width: 360px; }
.pt-progress span { display: block; height: 100%; border-radius: 999px; background: var(--pt-accent); transition: width var(--pt-dur-l) var(--pt-ease); }
@media (max-width: 599px) { .pt-intake { align-items: flex-start; } .pt-intake .care-btn { width: 100%; } }

/* Indicadores */
.kpis { margin-bottom: 24px; display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 12px; }
@media (min-width: 960px) { .kpis { grid-template-columns: repeat(4, minmax(0, 1fr)); } }
.kpi { position: relative; display: flex; flex-direction: column; align-items: flex-start; gap: 2px; border-radius: 16px; border: 1px solid var(--pt-line); background: var(--pt-card); box-shadow: var(--pt-shadow); padding: 16px; text-align: left; font: inherit; color: inherit; text-decoration: none; min-width: 0; transition: border-color var(--pt-dur-s) var(--pt-ease), box-shadow var(--pt-dur-s) var(--pt-ease), transform var(--pt-dur-s) var(--pt-ease); }
.kpi.link { cursor: pointer; }
.kpi.link:hover { border-color: var(--pt-accent-line); box-shadow: var(--pt-shadow-hover); transform: translateY(-1px); }
.kpi.accent { border-color: var(--pt-accent-line); background: linear-gradient(var(--pt-accent-soft), var(--pt-accent-soft)), var(--pt-card); }
.kpi.warn { border-color: var(--pt-warn-line); background: linear-gradient(var(--pt-warn-soft), var(--pt-warn-soft)), var(--pt-card); }
.kpi-ico { display: grid; place-items: center; height: 36px; width: 36px; border-radius: 12px; background: var(--pt-accent-soft); color: var(--pt-accent-ink); margin-bottom: 8px; }
.kpi.accent .kpi-ico { background: var(--pt-accent); color: var(--pt-on-accent); }
.kpi-label { font-size: 13px; font-weight: 500; color: var(--pt-soft); }
.kpi-val { font-size: 20px; font-weight: 700; line-height: 1.25; letter-spacing: -0.01em; }
.kpi-val small { font-size: 14px; font-weight: 500; color: var(--pt-soft); }
.kpi-sub { font-size: 13px; color: var(--pt-soft); overflow: hidden; text-overflow: ellipsis; white-space: nowrap; max-width: 100%; }
.kpi-sub.warn { color: var(--pt-warn); font-weight: 600; }
@media (max-width: 599px) {
  .kpis { gap: 10px; }
  .kpi { padding: 14px; }
  .kpi-val { font-size: 17px; }
  .kpi-ico { height: 32px; width: 32px; margin-bottom: 6px; }
}

/* Chips de salud */
.chips { margin-top: 6px; display: flex; flex-wrap: wrap; gap: 4px; }
.chip { border-radius: 999px; padding: 2px 8px; font-size: 12px; font-weight: 600; white-space: nowrap; }
.chip.ok { background: var(--pt-accent-soft); color: var(--pt-accent-ink); }
.chip.warn { background: var(--pt-warn-soft); color: var(--pt-warn); }
.chip.err { background: var(--pt-err-soft); color: var(--pt-err); }
.chip.gray { background: var(--pt-chip); color: var(--pt-soft); }

/* Stats médico */
.pt-preview { display: flex; flex-wrap: wrap; align-items: center; gap: 12px; margin-bottom: 16px; padding: 12px 16px; border-radius: 14px; border: 1px dashed var(--pt-warn-line); background: var(--pt-warn-soft); color: var(--pt-ink); }
.pt-preview-ico { display: inline-flex; flex-shrink: 0; color: var(--pt-warn); }
.pt-preview-body { flex: 1 1 260px; min-width: 0; }
.pt-preview-title { font-weight: 700; }
.pt-preview-text { font-size: 14px; color: var(--pt-soft); }

/* Pestañas (MD3 primary tabs) */
.tabs { position: sticky; top: 64px; z-index: 4; margin: 0 0 20px; display: flex; gap: 4px; overflow-x: auto; scrollbar-width: none; background: rgb(var(--v-theme-background)); border-bottom: 1px solid var(--pt-line); }
.tabs::-webkit-scrollbar { display: none; }
.tab { position: relative; display: inline-flex; flex-shrink: 0; align-items: center; gap: 8px; white-space: nowrap; padding: 14px 16px; font-size: 14px; font-weight: 600; color: var(--pt-soft); background: transparent; border: 0; cursor: pointer; font-family: inherit; border-radius: 10px 10px 0 0; transition: color var(--pt-dur-s) var(--pt-ease), background var(--pt-dur-s) var(--pt-ease); }
.tab:hover { color: var(--pt-ink); background: var(--pt-hover); }
.tab::after { content: ''; position: absolute; left: 12px; right: 12px; bottom: -1px; height: 3px; border-radius: 3px 3px 0 0; background: var(--pt-accent); transform: scaleX(0); transition: transform var(--pt-dur-m) var(--pt-ease); }
.tab.on { color: var(--pt-accent-ink); }
.tab.on::after { transform: scaleX(1); }
.tab-badge { border-radius: 999px; background: var(--pt-accent-soft-2); color: var(--pt-accent-ink); padding: 0 7px; font-size: 12px; line-height: 20px; min-width: 20px; text-align: center; }
.tab.on .tab-badge { background: var(--pt-accent); color: var(--pt-on-accent); }
@media (max-width: 599px) {
  /* En el celular las pestañas se deslizan; el desvanecido a la derecha avisa que hay más */
  .tabs { top: 56px; margin-inline: -12px; padding-inline: 4px; -webkit-mask-image: linear-gradient(to right, #000 82%, transparent); mask-image: linear-gradient(to right, #000 82%, transparent); }
  .tab { padding: 12px; }
}

/* Paneles */
.panel { animation: pt-in var(--pt-dur-m) var(--pt-ease); }
.panel > .card + .card { margin-top: 16px; }
.panel + .panel { margin-top: 16px; }
.sec-lead { margin: -6px 0 14px; }
.sec-ico.muted { background: var(--pt-chip); color: var(--pt-soft); }
.sec-ico.alert { background: var(--pt-err-soft); color: var(--pt-err); }
.sec-ico.mind { background: var(--pt-info-soft); color: var(--pt-info); }
.head-btn { margin-left: auto; }
.center { text-align: center; margin-top: 14px; }

.resumen-grid { display: grid; grid-template-columns: 1fr; gap: 16px; align-items: start; }
@media (min-width: 1100px) { .resumen-grid { grid-template-columns: minmax(0, 1.55fr) minmax(0, 1fr); } }
.col-main, .col-side { display: flex; flex-direction: column; gap: 16px; min-width: 0; }
.col-main > .card + .card, .col-side > .card + .card { margin-top: 0; }

.info-grid { display: grid; grid-template-columns: 1fr; gap: 16px; align-items: start; }
@media (min-width: 960px) { .info-grid { grid-template-columns: repeat(2, minmax(0, 1fr)); } .info-grid .span-2 { grid-column: 1 / -1; } }
.info-grid > .card + .card { margin-top: 0; }

/* Signos vitales */
.vitals { display: grid; grid-template-columns: 1fr; gap: 12px; }
@media (min-width: 600px) { .vitals { grid-template-columns: repeat(2, minmax(0, 1fr)); } }
@media (min-width: 960px) { .vitals.four { grid-template-columns: repeat(3, minmax(0, 1fr)); } }
.vital { border-radius: 14px; border: 1px solid var(--pt-line); padding: 14px; min-width: 0; }
.vital-head { display: flex; align-items: center; gap: 8px; font-size: 14px; font-weight: 600; color: var(--pt-soft); }
.vital-ico { color: var(--pt-accent-ink); }
.vital-val { margin-top: 8px; font-size: 26px; font-weight: 700; letter-spacing: -0.02em; line-height: 1.1; font-variant-numeric: tabular-nums; }
.vital-val small { font-size: 13px; font-weight: 500; color: var(--pt-soft); letter-spacing: 0; }
.vital-date { font-size: 12.5px; color: var(--pt-faint); margin-top: 2px; }
.vital-chart { height: 120px; margin-top: 10px; }
.vital-chart.tall { height: 150px; }

/* Lista de consultas: título a dos líneas máximo */
.clamp { display: -webkit-box; -webkit-line-clamp: 2; -webkit-box-orient: vertical; overflow: hidden; }

/* Plan de alimentación */
.plan-title { font-weight: 600; }
.plan-btn { margin-top: 10px; }
.plan-note { display: flex; align-items: center; gap: 4px; margin-top: 6px; }

/* Chequeos de bienestar */
.checkups-grid { display: grid; grid-template-columns: 1fr; gap: 10px; }
@media (min-width: 600px) { .checkups-grid { grid-template-columns: 1fr 1fr; } }
.checkup { position: relative; display: flex; flex-direction: column; gap: 2px; text-align: left; border-radius: 14px; border: 1px solid var(--pt-line); background: var(--pt-card); padding: 14px 40px 14px 14px; cursor: pointer; transition: border-color var(--pt-dur-s) var(--pt-ease), background var(--pt-dur-s) var(--pt-ease); color: inherit; font: inherit; }
.checkup:hover { border-color: var(--pt-accent-line); background: var(--pt-hover); }
.checkup-name { font-weight: 600; }
.checkup-meta { font-size: 13px; color: var(--pt-soft); }
.checkup-go { position: absolute; right: 12px; top: 50%; transform: translateY(-50%); color: var(--pt-faint); }

/* Recetas */
.rx-list { display: flex; flex-direction: column; gap: 12px; }
.rx { border-radius: 14px; border: 1px solid var(--pt-line); padding: 16px; }
.rx.warn { border-color: var(--pt-warn-line); background: var(--pt-warn-soft); }
.rx-top { display: flex; align-items: flex-start; gap: 12px; }
.rx-ico { display: grid; place-items: center; height: 40px; width: 40px; border-radius: 12px; background: var(--pt-accent-soft); color: var(--pt-accent-ink); flex-shrink: 0; }
.rx-main { flex: 1; min-width: 0; }
.rx-name { font-size: 16px; font-weight: 700; line-height: 1.3; }
.rx-dose { font-size: 14px; color: var(--pt-soft); }
.rx-sig { margin: 12px 0 0 52px; display: flex; flex-wrap: wrap; gap: 6px 16px; font-size: 14px; }
.rx-sig span { display: inline-flex; align-items: center; gap: 6px; }
.rx-sig .v-icon { color: var(--pt-faint); }
.rx-instr { margin: 8px 0 0 52px; font-size: 14px; color: var(--pt-soft); }
.rx-foot { margin: 12px 0 0 52px; display: flex; flex-wrap: wrap; align-items: center; gap: 8px; }
.rx-print { margin-left: auto; }
@media (max-width: 599px) {
  .rx-sig, .rx-instr, .rx-foot { margin-left: 0; }
  .rx-print { width: 100%; margin-left: 0; }
}
.rx-old { display: flex; align-items: center; gap: 12px; }
.rx-old-main { flex: 1; min-width: 0; }

/* Estudios */
.study-date { margin-left: auto; }
.study-text { margin: 6px 0 0; }

/* Vacunas */
.vac-item { display: flex; align-items: flex-start; gap: 8px; }
.vac-main { flex: 1; min-width: 0; }
.icon-btn.danger:hover { background: var(--pt-err-soft); color: var(--pt-err); }
.vax-schedule { margin-top: 16px; border-top: 1px solid var(--pt-line); padding-top: 12px; }
.vax-schedule > summary { display: flex; align-items: center; gap: 6px; cursor: pointer; list-style: none; font-size: 14px; font-weight: 600; color: var(--pt-accent-ink); padding: 4px 0; }
.vax-schedule > summary::-webkit-details-marker { display: none; }
.vax-schedule .acc-chev { transition: transform var(--pt-dur-s) var(--pt-ease); transform: rotate(-90deg); }
.vax-schedule[open] .acc-chev { transform: none; }
.vgrid { margin-top: 10px; display: grid; grid-template-columns: 1fr; gap: 8px; }
@media (min-width: 640px) { .vgrid { grid-template-columns: 1fr 1fr; } }
@media (min-width: 1024px) { .vgrid { grid-template-columns: repeat(3, 1fr); } }
.vcell { padding: 12px; }
.vcell-title { font-weight: 600; }
.vcell-add { margin-top: 8px; display: inline-flex; align-items: center; gap: 4px; }

/* Privacidad visible */
.pt-privacy { margin-top: 24px; display: flex; flex-wrap: wrap; align-items: center; gap: 12px; padding: 16px 20px; border-radius: 16px; border: 1px dashed var(--pt-line); }
.pt-privacy-text { flex: 1; min-width: 220px; display: flex; flex-direction: column; font-size: 14px; color: var(--pt-soft); }
.pt-privacy-text strong { color: var(--pt-ink); font-size: 15px; }

/* Modales propios */
.cmodal { max-width: 560px; }
.cmodal-body { display: flex; flex-direction: column; gap: 16px; }
.cq-text { font-weight: 600; margin-bottom: 8px; line-height: 1.4; }
.cq-opts { display: flex; flex-direction: column; gap: 8px; }
.cq-opt { text-align: left; border: 1px solid var(--pt-line); border-radius: 12px; padding: 12px 14px; background: transparent; cursor: pointer; font: inherit; color: var(--pt-ink); transition: background var(--pt-dur-s) var(--pt-ease), border-color var(--pt-dur-s) var(--pt-ease); }
.cq-opt:hover { background: var(--pt-hover); }
.cq-opt.on { background: var(--pt-accent-soft); border-color: var(--pt-accent); color: var(--pt-accent-ink); font-weight: 600; }
.cmodal-done { display: flex; flex-direction: column; align-items: center; gap: 8px; padding: 40px 24px; }
.done-ico { display: grid; place-items: center; height: 64px; width: 64px; border-radius: 999px; background: var(--pt-accent); color: var(--pt-on-accent); }
.cmodal-done-title { font-size: 20px; font-weight: 700; margin-top: 8px; }
.m-meta { font-size: 13px; color: var(--pt-soft); }
.m-content { white-space: pre-wrap; border-radius: 12px; background: var(--pt-chip); padding: 14px; font-size: 14px; }
.m-check { display: flex; align-items: center; gap: 8px; cursor: pointer; }
.m-check input { width: 18px; height: 18px; accent-color: rgb(var(--v-theme-primary)); }

/* Legacy (dialogs Vuetify) */
.cursor-pointer { cursor: pointer; }

@media (prefers-reduced-motion: reduce) {
  .panel, .spin, .kpi, .tab::after, .pt-progress span { animation: none !important; transition: none !important; }
}
</style>
