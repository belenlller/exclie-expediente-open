<script setup>
import { computed, onBeforeUnmount, onMounted } from 'vue'
import { Head, Link, useForm, router } from '@inertiajs/vue3'
import LayoutV2 from '@/Layouts/LayoutV2.vue'
import EmptyState from '@/Components/V2/EmptyState.vue'
import { useLocale } from '@/composables/useLocale'

const { tr } = useLocale()

defineOptions({ layout: LayoutV2 })

const props = defineProps({
  copy: { type: Object, required: true },
  exports: { type: Array, default: () => [] },
})

const form = useForm({})
const requestZip = () => form.post(route('c26.portal.copy.export'), { preserveScroll: true })

const preparing = computed(() => props.exports.some(e => e.status === 'pending' || e.status === 'running'))
let timer = null
onMounted(() => {
  // Mientras se arma el ZIP, refresca solo la lista de descargas.
  timer = setInterval(() => { if (preparing.value) router.reload({ only: ['exports'] }) }, 8000)
})
onBeforeUnmount(() => clearInterval(timer))

const fmt = (iso) => iso ? new Date(iso.length === 10 ? iso + 'T12:00:00' : iso).toLocaleDateString('es-MX', { year: 'numeric', month: 'short', day: 'numeric' }) : '—'
const size = (b) => b ? (b > 1048576 ? (b / 1048576).toFixed(1) + ' MB' : Math.ceil(b / 1024) + ' KB') : ''
const exportLabel = { pending: tr('En cola'), running: tr('Preparando…'), ready: tr('Lista'), expired: tr('Caducó'), failed: tr('No se pudo generar') }

const sections = computed(() => [
  { key: 'diagnoses', title: tr('Diagnósticos'), icon: 'mdi-clipboard-pulse-outline', count: props.copy.diagnoses.length },
  { key: 'consultations', title: tr('Consultas y tratamientos'), icon: 'mdi-stethoscope', count: props.copy.consultations.length },
  { key: 'results', title: tr('Resultados'), icon: 'mdi-flask-outline', count: props.copy.results.length },
  { key: 'vaccines', title: tr('Vacunas'), icon: 'mdi-needle', count: props.copy.vaccines.length },
  { key: 'antecedents', title: tr('Historia clínica'), icon: 'mdi-account-heart-outline', count: props.copy.antecedents.length + props.copy.allergies.length },
  { key: 'signed_documents', title: tr('Documentos firmados'), icon: 'mdi-file-certificate-outline', count: props.copy.signed_documents.length },
])
</script>

<template>
  <Head title="Mi copia" />

  <v-container class="py-4 py-md-8 portal-page" style="max-width: 860px">
    <div class="d-flex align-center ga-3 mb-2">
      <Link :href="route('v2.portal.index')" class="text-decoration-none">
        <v-btn icon="mdi-arrow-left" variant="text" aria-label="Volver" />
      </Link>
      <div>
        <h1 class="text-h5 font-weight-bold">Mi copia</h1>
        <p class="text-body-2 text-medium-emphasis mb-0">Tu información de salud es tuya: consúltala y descárgala cuando quieras.</p>
      </div>
    </div>

    <v-card rounded="lg" variant="flat" class="border my-4">
      <v-card-text>
        <div class="text-subtitle-1 font-weight-bold mb-1">Descargar mi expediente</div>
        <p class="text-body-2 text-medium-emphasis mb-3">
          Incluye historia clínica, diagnósticos, tratamientos, resultados, vacunas y documentos emitidos.
          Las notas clínicas internas de tu médico no se incluyen (NOM-004-SSA3-2012); si necesitas un resumen clínico, pídeselo.
        </p>
        <div class="d-flex flex-wrap ga-2">
          <v-btn color="primary" prepend-icon="mdi-file-pdf-box" :href="route('c26.portal.copy.pdf')">Resumen en PDF</v-btn>
          <v-btn variant="tonal" color="primary" prepend-icon="mdi-folder-zip-outline" :loading="form.processing" :disabled="preparing" @click="requestZip">
            Todo en un ZIP (con archivos)
          </v-btn>
        </div>
        <v-alert v-if="form.errors.export" type="warning" variant="tonal" density="compact" class="mt-3">{{ form.errors.export }}</v-alert>

        <v-list v-if="exports.length" density="compact" bg-color="transparent" class="mt-3">
          <v-list-item v-for="e in exports" :key="e.uuid" :title="'Expediente del ' + fmt(e.created_at)"
            :subtitle="exportLabel[e.status] + (e.status === 'ready' ? ' · disponible hasta ' + fmt(e.expires_at) + ' · ' + size(e.size_bytes) : '')">
            <template #prepend>
              <v-progress-circular v-if="e.status === 'pending' || e.status === 'running'" indeterminate size="20" width="2" color="primary" class="mr-4" />
              <v-icon v-else :icon="e.status === 'ready' ? 'mdi-check-circle' : 'mdi-alert-circle-outline'" :color="e.status === 'ready' ? 'success' : 'medium-emphasis'" />
            </template>
            <template #append>
              <v-btn v-if="e.status === 'ready'" size="small" variant="text" color="primary" prepend-icon="mdi-download" :href="route('c26.portal.copy.download', e.uuid)">Descargar</v-btn>
            </template>
          </v-list-item>
        </v-list>
      </v-card-text>
    </v-card>

    <v-row dense class="mb-2">
      <v-col v-for="s in sections" :key="s.key" cols="6" sm="4">
        <v-card rounded="lg" variant="tonal" color="primary" class="pa-3 h-100">
          <v-icon :icon="s.icon" color="primary" />
          <div class="text-h6 font-weight-bold mt-1 text-high-emphasis">{{ s.count }}</div>
          <div class="text-caption text-medium-emphasis">{{ s.title }}</div>
        </v-card>
      </v-col>
    </v-row>

    <v-expansion-panels variant="accordion" multiple class="mt-2">
      <v-expansion-panel rounded="lg" title="Diagnósticos">
        <v-expansion-panel-text>
          <EmptyState v-if="!copy.diagnoses.length" icon="mdi-clipboard-pulse-outline" title="Sin diagnósticos registrados" />
          <v-list v-else density="compact" bg-color="transparent">
            <v-list-item v-for="(d, i) in copy.diagnoses" :key="i" :title="d.name" :subtitle="[d.code, fmt(d.date)].filter(Boolean).join(' · ')" />
          </v-list>
        </v-expansion-panel-text>
      </v-expansion-panel>

      <v-expansion-panel rounded="lg" title="Consultas y tratamientos">
        <v-expansion-panel-text>
          <EmptyState v-if="!copy.consultations.length" icon="mdi-stethoscope" title="Sin consultas registradas" />
          <div v-for="(c, i) in copy.consultations" :key="i" class="py-2" :class="{ 'border-t': i }">
            <div class="text-body-2 font-weight-bold">{{ fmt(c.date) }}<span v-if="c.doctor" class="font-weight-regular text-medium-emphasis"> · {{ c.doctor }}</span></div>
            <div v-if="c.diagnoses.length" class="text-body-2">Diagnósticos: {{ c.diagnoses.join('; ') }}</div>
            <div v-for="(rx, j) in c.prescriptions" :key="'rx' + j" class="text-body-2">
              <v-icon icon="mdi-pill" size="14" class="mr-1" />{{ rx.medication }} {{ rx.dosage }} {{ rx.frequency }} {{ rx.duration }}
            </div>
            <div v-for="(o, j) in c.study_orders" :key="'so' + j" class="text-body-2">
              <v-icon icon="mdi-flask-outline" size="14" class="mr-1" />{{ o.study }}
            </div>
          </div>
        </v-expansion-panel-text>
      </v-expansion-panel>

      <v-expansion-panel rounded="lg" title="Resultados">
        <v-expansion-panel-text>
          <EmptyState v-if="!copy.results.length" icon="mdi-flask-outline" title="Sin resultados registrados" />
          <v-list v-else density="compact" bg-color="transparent">
            <v-list-item v-for="r in copy.results" :key="r.kind + r.id" :title="r.title || 'Resultado'"
              :subtitle="fmt(r.date) + (r.has_file ? ' · archivo incluido en el ZIP' : '')" />
          </v-list>
        </v-expansion-panel-text>
      </v-expansion-panel>

      <v-expansion-panel rounded="lg" title="Vacunas">
        <v-expansion-panel-text>
          <EmptyState v-if="!copy.vaccines.length" icon="mdi-needle" title="Sin vacunas registradas" />
          <v-list v-else density="compact" bg-color="transparent">
            <v-list-item v-for="(v, i) in copy.vaccines" :key="i" :title="v.name + (v.dose ? ' · ' + v.dose : '')"
              :subtitle="[fmt(v.date), v.lot ? tr('Lote ') + v.lot : null, v.manufacturer, v.source].filter(Boolean).join(' · ')" />
          </v-list>
        </v-expansion-panel-text>
      </v-expansion-panel>

      <v-expansion-panel rounded="lg" title="Historia clínica">
        <v-expansion-panel-text>
          <div class="text-overline">Alergias</div>
          <p v-if="!copy.allergies.length" class="text-body-2 text-medium-emphasis">Sin alergias registradas.</p>
          <div v-for="(a, i) in copy.allergies" :key="'a' + i" class="text-body-2">{{ a.allergen }}<span v-if="a.severity"> · {{ a.severity }}</span></div>
          <div class="text-overline mt-2">Antecedentes</div>
          <p v-if="!copy.antecedents.length" class="text-body-2 text-medium-emphasis">Sin antecedentes registrados.</p>
          <div v-for="(a, i) in copy.antecedents" :key="'h' + i" class="text-body-2">
            <strong>{{ String(a.antecedent_type || '').replaceAll('_', ' ') }}:</strong> {{ a.is_denied ? 'Niega' : a.description }}
          </div>
        </v-expansion-panel-text>
      </v-expansion-panel>

      <v-expansion-panel rounded="lg" title="Documentos firmados">
        <v-expansion-panel-text>
          <EmptyState v-if="!copy.signed_documents.length" icon="mdi-file-certificate-outline" title="Sin documentos firmados" />
          <v-list v-else density="compact" bg-color="transparent">
            <v-list-item v-for="d in copy.signed_documents" :key="d.uuid" :title="d.type_label + ' · ' + d.folio"
              :subtitle="fmt(d.issued_at) + (d.status === 'cancelled' ? ' · Cancelado' : ' · Vigente')">
              <template #append>
                <v-btn size="small" variant="text" icon="mdi-download" :href="d.pdf_url" aria-label="Descargar" />
              </template>
            </v-list-item>
          </v-list>
        </v-expansion-panel-text>
      </v-expansion-panel>
    </v-expansion-panels>
  </v-container>
</template>
