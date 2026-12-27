<script setup>
import { computed } from 'vue'
import { Head, Link } from '@inertiajs/vue3'
import LayoutV2 from '@/Layouts/LayoutV2.vue'
import { usePortalFormat } from '@/composables/usePortalFormat'
import { useLocale } from '@/composables/useLocale'

const { tr } = useLocale()

defineOptions({ layout: LayoutV2 })

/**
 * Detalle de consulta — VISTA DEL PACIENTE (tema A).
 * Consume el payload YA filtrado server-side por ConsultationResource
 * (rama paciente): nunca llegan SOAP, notas privadas ni exploración física.
 * El médico sigue viendo V2/Consultations/Show (vista clínica completa).
 */
const props = defineProps({
  consultation: { type: Object, required: true },
})

const { t, fmtDate, fmtDateLong, fmtTime, humanVisitKind, humanAntecedent } = usePortalFormat()

const c = computed(() => props.consultation || {})
const vitals = computed(() => c.value.vital_signs || {})
const diagnoses = computed(() => c.value.diagnoses || [])
const prescriptions = computed(() => c.value.prescriptions || [])
const labRequests = computed(() => c.value.lab_requests || [])
const orders = computed(() => c.value.orders || [])
const vaccines = computed(() => c.value.vaccines || [])
const antecedents = computed(() => c.value.antecedents || [])

// Datos administrativos de la consulta: el paciente los necesita para
// reimprimir/comprobar lo que se le cobró.
const basicRows = computed(() => {
  const rows = []
  if (c.value.service) rows.push({ k: t('cd.service'), v: c.value.service })
  if (c.value.clinic_or_hospital) rows.push({ k: t('cd.clinic'), v: c.value.clinic_or_hospital })
  if (c.value.consult_charge) rows.push({ k: t('cd.consult_cost'), v: `$${Number(c.value.consult_charge).toFixed(2)}` })
  return rows
})

// Nombre del médico: el recurso manda 'Médico' como relleno cuando no lo conoce; no lo mostramos como si fuera nombre.
const doctorName = computed(() => {
  const n = c.value.doctor?.user?.name
  return n && n !== 'Médico' ? n : ''
})

// Signos vitales de ESTA consulta, ya en formato presentable.
const vitalRows = computed(() => {
  const v = vitals.value
  const rows = []
  if (v.bp_systolic && v.bp_diastolic) rows.push({ k: t('portal.bp'), v: `${Math.round(v.bp_systolic)}/${Math.round(v.bp_diastolic)}`, u: 'mmHg' })
  if (v.pulse) rows.push({ k: t('portal.pulse'), v: Math.round(v.pulse), u: 'bpm' })
  if (v.temperature_c) rows.push({ k: t('portal.temp_title'), v: Number(v.temperature_c).toFixed(1), u: '°C' })
  if (v.oxygen_saturation) rows.push({ k: t('portal.sat_title'), v: Math.round(v.oxygen_saturation), u: '%' })
  if (v.glucose_mg_dl) rows.push({ k: t('portal.glucose'), v: Math.round(v.glucose_mg_dl), u: 'mg/dL' })
  if (v.weight_kg) rows.push({ k: t('portal.weight'), v: Number(v.weight_kg).toFixed(1), u: 'kg' })
  if (v.bmi) rows.push({ k: t('portal.bmi_title'), v: Number(v.bmi).toFixed(1), u: '' })
  return rows
})

function formatDate(dateStr) {
  if (!dateStr) return '—'
  return `${fmtDateLong(dateStr)} · ${fmtTime(dateStr)}`
}

function dxLabel(dx) {
  return dx.name || dx.description || dx.diagnosis_name || '—'
}
</script>

<template>
  <Head :title="t('cd.title')" />

  <div class="tema-a cd-wrap">
    <!-- Header -->
    <div class="pt-head">
      <Link :href="route('v2.portal.history')" class="pt-back" :aria-label="t('common.back')"><v-icon icon="mdi-arrow-left" /></Link>
      <div class="grow">
        <h1 class="pt-title">{{ t('cd.title') }}</h1>
        <p class="pt-subtitle">{{ formatDate(c.consulted_at) }}</p>
      </div>
      <span class="badge ok">{{ humanVisitKind(c.visit_kind) }}</span>
    </div>

    <div class="grid-2">
      <!-- Columna principal: lo que el médico emitió para el paciente -->
      <div class="cd-col">
        <!-- Diagnósticos -->
        <div v-if="diagnoses.length" class="card pad">
          <div class="sec-head"><span class="sec-ico"><v-icon icon="mdi-clipboard-pulse-outline" size="18" /></span> <span class="sec-title">{{ t('cd.diagnoses') }}</span></div>
          <div class="rows">
            <div v-for="(dx, i) in diagnoses" :key="dx.id || i" class="row-title">
              <strong>{{ dxLabel(dx) }}</strong><span v-if="dx.code" class="badge code">{{ dx.code }}</span>
            </div>
          </div>
        </div>

        <!-- Medicamentos indicados -->
        <div v-if="prescriptions.length" class="card pad">
          <div class="sec-head">
            <span class="sec-ico"><v-icon icon="mdi-pill" size="18" /></span> <span class="sec-title">{{ t('cd.prescriptions') }}</span>
            <a class="care-btn-ghost sm head-btn" :href="route('v2.portal.consultation.print-prescription', c.id)" target="_blank" rel="noopener">
              <v-icon icon="mdi-printer-outline" size="16" /> {{ t('portal.print_rx') }}
            </a>
          </div>
          <div class="rows">
            <div v-for="(rx, i) in prescriptions" :key="i">
              <div class="rx-name">{{ rx.medication || rx.medication_name }}</div>
              <div class="row-sub">
                <span v-if="rx.dosage">{{ rx.dosage }}</span><span v-if="rx.frequency"> · {{ rx.frequency }}</span><span v-if="rx.duration"> · {{ rx.duration }}</span>
              </div>
              <div v-if="rx.instructions" class="row-sub italic">{{ rx.instructions }}</div>
            </div>
          </div>
        </div>

        <!-- Estudios solicitados -->
        <div v-if="labRequests.length" class="card pad">
          <div class="sec-head"><span class="sec-ico"><v-icon icon="mdi-flask-outline" size="18" /></span> <span class="sec-title">{{ t('cd.lab_requests') }}</span></div>
          <div class="rows">
            <div v-for="(lr, i) in labRequests" :key="i">
              <div class="row-title"><strong>{{ lr.study_type || lr.description || '—' }}</strong><span v-if="lr.status" class="badge gray">{{ lr.status }}</span></div>
              <div v-if="lr.requested_at" class="row-sub xs">{{ fmtDate(lr.requested_at) }}</div>
            </div>
          </div>
        </div>

        <!-- Órdenes e indicaciones -->
        <div v-if="orders.length" class="card pad">
          <div class="sec-head"><span class="sec-ico"><v-icon icon="mdi-clipboard-list-outline" size="18" /></span> <span class="sec-title">{{ t('cd.orders') }}</span></div>
          <div class="rows">
            <div v-for="(od, i) in orders" :key="od.id || i">
              <div class="row-title"><strong>{{ od.type || '—' }}</strong></div>
              <div v-if="od.content" class="prose">{{ od.content }}</div>
              <div v-if="od.notes" class="row-sub italic">{{ od.notes }}</div>
              <div v-if="od.created_at" class="row-sub xs">{{ fmtDate(od.created_at) }}</div>
            </div>
          </div>
        </div>

        <!-- Vacunas aplicadas (trazabilidad COFEPRIS para la cartilla) -->
        <div v-if="vaccines.length" class="card pad">
          <div class="sec-head"><span class="sec-ico"><v-icon icon="mdi-needle" size="18" /></span> <span class="sec-title">{{ t('cd.vaccines') }}</span></div>
          <div class="rows">
            <div v-for="(vx, i) in vaccines" :key="vx.id || i">
              <div class="row-title">
                <strong>{{ vx.vaccine_name }}</strong>
                <span v-if="vx.dose_type" class="badge gray">{{ t('cd.vaccine_dose') }}: {{ tr(vx.dose_type) }}</span>
              </div>
              <div v-if="vx.application_date" class="row-sub xs">{{ fmtDate(vx.application_date) }}</div>
              <div class="row-sub xs">
                <span v-if="vx.lot_number">{{ t('cd.vaccine_lot') }}: {{ vx.lot_number }}</span>
                <span v-if="vx.expiry_date"> · {{ t('cd.vaccine_expiry') }}: {{ fmtDate(vx.expiry_date) }}</span>
                <span v-if="vx.manufacturer"> · {{ t('cd.vaccine_manufacturer') }}: {{ vx.manufacturer }}</span>
              </div>
              <div v-if="vx.notes" class="row-sub italic">{{ vx.notes }}</div>
            </div>
          </div>
        </div>

        <!-- Nada que mostrar -->
        <div v-if="!diagnoses.length && !prescriptions.length && !vitalRows.length && !labRequests.length && !orders.length && !vaccines.length && !antecedents.length && !basicRows.length" class="card pad">
          <div class="pt-empty">
            <span class="pt-empty-ico"><v-icon icon="mdi-clipboard-text-outline" size="26" /></span>
            <div class="pt-empty-sub">{{ t('cd.empty_note') }}</div>
          </div>
        </div>

        <div class="note cd-note"><v-icon icon="mdi-shield-check-outline" size="18" /> <span>{{ t('portal.consultas_note') }}</span></div>
      </div>

      <!-- Columna lateral: contexto -->
      <div class="cd-col">
        <!-- Médico -->
        <div class="card pad cd-doctor">
          <span class="citem-ico"><v-icon icon="mdi-stethoscope" size="20" /></span>
          <div>
            <div class="label">{{ t('cd.doctor') }}</div>
            <div class="cd-doctor-name">{{ doctorName || t('cd.doctor_generic') }}</div>
            <div v-if="doctorName && c.doctor?.specialty" class="row-sub xs">{{ c.doctor.specialty }}</div>
          </div>
        </div>

        <!-- Signos vitales de esta consulta -->
        <div v-if="vitalRows.length" class="card pad">
          <div class="sec-head"><span class="sec-ico"><v-icon icon="mdi-heart-pulse" size="18" /></span> <span class="sec-title">{{ t('cd.vitals') }}</span></div>
          <div class="kv" v-for="row in vitalRows" :key="row.k">
            <span class="k">{{ row.k }}</span>
            <span class="v">{{ row.v }} <span class="row-sub xs">{{ row.u }}</span></span>
          </div>
        </div>

        <!-- Información de la consulta (servicio, sede, costo) -->
        <div v-if="basicRows.length" class="card pad">
          <div class="sec-head"><span class="sec-ico"><v-icon icon="mdi-receipt-text-outline" size="18" /></span> <span class="sec-title">{{ t('cd.basic_info') }}</span></div>
          <div class="kv" v-for="row in basicRows" :key="row.k">
            <span class="k">{{ row.k }}</span>
            <span class="v">{{ row.v }}</span>
          </div>
        </div>

        <!-- Antecedentes clínicos del paciente -->
        <div v-if="antecedents.length" class="card pad">
          <div class="sec-head"><span class="sec-ico"><v-icon icon="mdi-history" size="18" /></span> <span class="sec-title">{{ t('cd.antecedents') }}</span></div>
          <div class="rows">
            <div v-for="(an, i) in antecedents" :key="an.id || i">
              <div class="row-title">
                <strong>{{ humanAntecedent(an.antecedent_type) }}</strong>
                <span v-if="an.is_denied" class="badge gray">{{ t('cd.antecedent_denied') }}</span>
              </div>
              <div v-if="an.description" class="row-sub">{{ an.description }}</div>
              <div v-if="an.since_date || an.since_text" class="row-sub xs">{{ an.since_text || fmtDate(an.since_date) }}</div>
            </div>
          </div>
        </div>

        <!-- Acciones -->
        <div class="cd-actions">
          <Link :href="route('v2.portal.history')" class="care-btn-outline block">
            <v-icon icon="mdi-history" size="18" /> {{ t('cd.view_full_history') }}
          </Link>
          <Link :href="route('v2.portal.documents')" class="care-btn-outline block">
            <v-icon icon="mdi-file-document-outline" size="18" /> {{ t('cd.view_documents') }}
          </Link>
        </div>
      </div>
    </div>
  </div>
</template>

<style scoped>
.cd-wrap { max-width: 1040px; }
.cd-col { display: flex; flex-direction: column; gap: 16px; min-width: 0; }
.cd-col > .card + .card { margin-top: 0; }
.head-btn { margin-left: auto; }
.rx-name { font-weight: 700; font-size: 15px; }
.cd-doctor { display: flex; align-items: center; gap: 12px; }
.cd-doctor-name { font-weight: 600; }
.cd-actions { display: flex; flex-direction: column; gap: 8px; }
.cd-actions .care-btn-outline { width: 100%; }
.cd-note { margin: 0; }
</style>
