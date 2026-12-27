<script setup>
// Una vulneración: datos, decisión de afectación, avisos (se generan aquí, los envía una persona) y bitácora.
import { ref, computed } from 'vue'
import { Head, Link, useForm } from '@inertiajs/vue3'
import LayoutV2 from '@/Layouts/LayoutV2.vue'
import IncidentForm from '@/Components/V2/Privacy/IncidentForm.vue'
import { STATUS_COLOR, SIGNIFICANCE_COLOR, fmtDate } from '@/Components/V2/Privacy/incidentes'
import { useLocale } from '@/composables/useLocale'

const { tr } = useLocale()

defineOptions({ layout: LayoutV2 })

const props = defineProps({
  incident: { type: Object, required: true },
  notices: { type: Array, default: () => [] },
  events: { type: Array, default: () => [] },
  options: { type: Object, required: true },
})

const isClosed = computed(() => props.incident.status === 'closed')
const categoryLabel = (k) => props.options.categories.find(c => c.value === k)?.title ?? k
const isSensitive = (k) => !!props.options.categories.find(c => c.value === k)?.sensitive
const factorLabel = (k) => props.options.factors.find(f => f.value === k)?.title ?? k

// ── Editar datos ──
const editDialog = ref(false)
const editData = () => ({
  title: props.incident.title,
  type: props.incident.type,
  detected_at: props.incident.detected_at_local,
  occurred_at: props.incident.occurred_at_local,
  description: props.incident.description,
  data_categories: [...props.incident.data_categories],
  establishments: props.incident.establishments
    .filter(e => e.organization_id)
    .map(e => ({ organization_id: e.organization_id, affected_patients_count: e.affected_patients_count })),
  affected_staff_count: props.incident.affected_staff_count,
  counts_are_estimates: props.incident.counts_are_estimates,
  containment_measures: props.incident.containment_measures ?? '',
  holder_summary: props.incident.holder_summary ?? '',
  holder_recommendations: props.incident.holder_recommendations ?? '',
  post_review: props.incident.post_review ?? '',
})
const editForm = useForm(editData())
function openEdit() {
  editForm.defaults(editData())
  editForm.reset()
  editForm.clearErrors()
  editDialog.value = true
}
function submitEdit() {
  editForm.patch(route('c26.incidents.update', props.incident.uuid), { preserveScroll: true, onSuccess: () => { editDialog.value = false } })
}

// ── Estado ──
const statusDialog = ref(false)
const statusForm = useForm({ status: null, note: '' })
function openStatus() {
  statusForm.defaults({ status: null, note: '' })
  statusForm.reset()
  statusForm.clearErrors()
  statusDialog.value = true
}
const statusItems = computed(() => props.options.statuses.filter(s => s.value !== props.incident.status))
function submitStatus() {
  statusForm.post(route('c26.incidents.status', props.incident.uuid), { preserveScroll: true, onSuccess: () => { statusDialog.value = false } })
}

// ── Afectación significativa ──
const sigDialog = ref(false)
const sigData = () => ({
  significance: props.incident.significance === 'pending' ? null : props.incident.significance,
  factors: [...props.incident.significance_factors],
  reason: props.incident.significance_reason ?? '',
})
const sigForm = useForm(sigData())
function openSig() {
  sigForm.defaults(sigData())
  sigForm.reset()
  sigForm.clearErrors()
  sigDialog.value = true
}
function submitSig() {
  sigForm.post(route('c26.incidents.significance', props.incident.uuid), { preserveScroll: true, onSuccess: () => { sigDialog.value = false } })
}

// ── Nota ──
const noteForm = useForm({ note: '' })
function submitNote() {
  noteForm.post(route('c26.incidents.note', props.incident.uuid), { preserveScroll: true, onSuccess: () => noteForm.reset() })
}

// ── Avisos ──
const noticeDialog = ref(false)
const noticeForm = useForm({ audience: 'patient', organization_id: null, contact: props.options.default_contact })
const establishmentItems = computed(() => props.incident.establishments
  .filter(e => e.organization_id)
  .map(e => ({ value: e.organization_id, title: e.organization_name })))
function openNotice(audience) {
  noticeForm.defaults({ audience, organization_id: establishmentItems.value[0]?.value ?? null, contact: props.options.default_contact })
  noticeForm.reset()
  noticeForm.clearErrors()
  noticeDialog.value = true
}
const noticeSenderHint = computed(() => {
  if (noticeForm.audience === 'establishment') return tr('Lo envía Exclie al responsable del establecimiento.')
  return noticeForm.organization_id
    ? tr('Le corresponde enviarlo al establecimiento, responsable del expediente; Exclie le ayuda.')
    : tr('Sin establecimiento: lo envía Exclie, responsable de la cuenta y el portal.')
})
function submitNotice() {
  noticeForm.post(route('c26.incidents.notices.store', props.incident.uuid), { preserveScroll: true, onSuccess: () => { noticeDialog.value = false } })
}

const shown = ref(null)
const copied = ref(null)
async function copyBody(n) {
  try {
    await navigator.clipboard.writeText(n.body)
    copied.value = n.uuid
    setTimeout(() => { if (copied.value === n.uuid) copied.value = null }, 2500)
  } catch {
    shown.value = n.uuid
  }
}

const deliveryNotice = ref(null)
const deliveryForm = useForm({ sent_at: props.options.now_local, channel: null, recipients_count: null, note: '' })
function openDelivery(n) {
  deliveryNotice.value = n
  deliveryForm.defaults({ sent_at: props.options.now_local, channel: null, recipients_count: null, note: '' })
  deliveryForm.reset()
  deliveryForm.clearErrors()
}
function submitDelivery() {
  deliveryForm.post(route('c26.incidents.notices.delivery', [props.incident.uuid, deliveryNotice.value.uuid]), {
    preserveScroll: true, onSuccess: () => { deliveryNotice.value = null },
  })
}

const EVENT_ICON = {
  created: 'mdi-flag-outline', updated: 'mdi-pencil-outline', status_changed: 'mdi-swap-horizontal',
  significance_decided: 'mdi-scale-balance', note: 'mdi-note-text-outline', notice_generated: 'mdi-file-document-outline',
  notice_sent: 'mdi-send-check-outline',
}
const eventsDesc = computed(() => [...props.events].reverse())
</script>

<template>
  <Head :title="`Vulneración ${incident.folio}`" />

  <v-container class="py-4 py-md-8" style="max-width: 1000px">
    <Link :href="route('c26.incidents.index')" class="text-body-2 text-primary text-decoration-none">
      <v-icon size="16" icon="mdi-arrow-left" /> Vulneraciones
    </Link>

    <div class="d-flex flex-wrap align-center ga-2 mt-2">
      <h1 class="text-h5 font-weight-bold">{{ incident.folio }}</h1>
      <v-chip size="small" :color="STATUS_COLOR[incident.status]" variant="tonal">{{ incident.status_label }}</v-chip>
      <v-chip size="small" :color="SIGNIFICANCE_COLOR[incident.significance]" variant="outlined">{{ incident.significance_label }}</v-chip>
    </div>
    <p class="text-subtitle-1 mb-3">{{ incident.title }}</p>

    <div class="d-flex flex-wrap ga-2 mb-4">
      <v-btn variant="outlined" prepend-icon="mdi-pencil-outline" :disabled="isClosed" @click="openEdit">Editar datos</v-btn>
      <v-btn variant="outlined" prepend-icon="mdi-swap-horizontal" @click="openStatus">Cambiar estado</v-btn>
    </div>
    <v-alert v-if="isClosed" type="success" variant="tonal" rounded="lg" density="compact" class="mb-4">
      Cerrada el {{ fmtDate(incident.closed_at, true) }}. Para cambiar algo, reábrela con «Cambiar estado».
    </v-alert>

    <!-- Datos -->
    <v-card rounded="lg" variant="flat" class="border mb-4">
      <v-card-text>
        <v-row dense>
          <v-col cols="12" sm="4">
            <p class="text-caption text-medium-emphasis mb-0">Tipo</p>
            <p class="text-body-2">{{ incident.type_label }}</p>
          </v-col>
          <v-col cols="6" sm="4">
            <p class="text-caption text-medium-emphasis mb-0">Detectada</p>
            <p class="text-body-2">{{ fmtDate(incident.detected_at, true) }}</p>
          </v-col>
          <v-col cols="6" sm="4">
            <p class="text-caption text-medium-emphasis mb-0">Ocurrió</p>
            <p class="text-body-2">{{ incident.occurred_at ? fmtDate(incident.occurred_at, true) : 'Sin saber todavía' }}</p>
          </v-col>
        </v-row>

        <p class="text-caption text-medium-emphasis mt-2 mb-1">Categorías de datos</p>
        <div class="d-flex flex-wrap ga-1 mb-3">
          <v-chip v-for="c in incident.data_categories" :key="c" size="small" variant="tonal" :color="isSensitive(c) ? 'warning' : undefined">
            {{ categoryLabel(c) }}<span v-if="isSensitive(c)">&nbsp;· sensible</span>
          </v-chip>
        </div>

        <p class="text-caption text-medium-emphasis mb-1">
          Alcance{{ incident.counts_are_estimates ? ' (cifras estimadas)' : '' }}
        </p>
        <v-table density="compact" class="mb-2 bg-transparent">
          <thead>
            <tr><th>Establecimiento</th><th class="text-right">Pacientes</th></tr>
          </thead>
          <tbody>
            <tr v-for="e in incident.establishments" :key="e.organization_name + e.organization_id">
              <td>{{ e.organization_name }}</td>
              <td class="text-right">{{ e.affected_patients_count === null ? 'Sin cifra' : e.affected_patients_count.toLocaleString('es-MX') }}</td>
            </tr>
            <tr v-if="!incident.establishments.length"><td colspan="2" class="text-medium-emphasis">Ningún establecimiento registrado</td></tr>
            <tr v-if="incident.affected_patients_total !== null">
              <td class="font-weight-bold">Total de pacientes</td>
              <td class="text-right font-weight-bold">{{ incident.affected_patients_total.toLocaleString('es-MX') }}</td>
            </tr>
            <tr v-if="incident.affected_staff_count !== null">
              <td>Cuentas del personal</td>
              <td class="text-right">{{ incident.affected_staff_count.toLocaleString('es-MX') }}</td>
            </tr>
          </tbody>
        </v-table>

        <p class="text-caption text-medium-emphasis mt-3 mb-0">Qué pasó (uso interno)</p>
        <p class="text-body-2 texto-libre">{{ incident.description }}</p>
        <p class="text-caption text-medium-emphasis mt-3 mb-0">Medidas tomadas</p>
        <p class="text-body-2 texto-libre">{{ incident.containment_measures || 'Sin registrar todavía' }}</p>
        <p class="text-caption text-medium-emphasis mt-3 mb-0">Para los titulares: qué pasó</p>
        <p class="text-body-2 texto-libre">{{ incident.holder_summary || 'Sin escribir todavía (se pide para el aviso a pacientes)' }}</p>
        <p class="text-caption text-medium-emphasis mt-3 mb-0">Para los titulares: qué les recomendamos</p>
        <p class="text-body-2 texto-libre">{{ incident.holder_recommendations || 'Sin escribir todavía (se pide para el aviso a pacientes)' }}</p>
        <template v-if="incident.post_review">
          <p class="text-caption text-medium-emphasis mt-3 mb-0">Revisión posterior</p>
          <p class="text-body-2 texto-libre">{{ incident.post_review }}</p>
        </template>
      </v-card-text>
    </v-card>

    <!-- Afectación significativa -->
    <v-card rounded="lg" variant="flat" class="border mb-4">
      <v-card-text>
        <div class="d-flex flex-wrap align-center ga-2 mb-2">
          <p class="text-subtitle-2 flex-grow-1 mb-0">¿Afecta de forma significativa a las personas?</p>
          <v-btn size="small" :color="incident.significance === 'pending' ? 'primary' : undefined"
            :variant="incident.significance === 'pending' ? 'flat' : 'outlined'" :disabled="isClosed" @click="openSig">
            {{ incident.significance === 'pending' ? 'Decidir' : 'Revisar decisión' }}
          </v-btn>
        </div>
        <p class="text-body-2 text-medium-emphasis">
          La ley pide avisar de inmediato cuando la vulneración afecta de forma significativa sus derechos patrimoniales
          (dinero, bienes) o morales (honor, vida privada, trato digno), para que puedan defenderse.
        </p>
        <template v-if="incident.significance !== 'pending'">
          <p class="text-body-2 mb-1"><strong>{{ incident.significance_label }}</strong> · decidido {{ fmtDate(incident.significance_decided_at, true) }}</p>
          <ul v-if="incident.significance_factors.length" class="text-body-2 pl-5 mb-1">
            <li v-for="f in incident.significance_factors" :key="f">{{ factorLabel(f) }}</li>
          </ul>
          <p class="text-body-2 texto-libre mb-0">{{ incident.significance_reason }}</p>
        </template>
      </v-card-text>
    </v-card>

    <!-- Avisos -->
    <v-card rounded="lg" variant="flat" class="border mb-4">
      <v-card-text>
        <div class="d-flex flex-wrap align-center ga-2 mb-2">
          <p class="text-subtitle-2 flex-grow-1 mb-0">Avisos</p>
          <v-btn size="small" variant="outlined" prepend-icon="mdi-account-multiple-outline" :disabled="isClosed" @click="openNotice('patient')">Aviso a pacientes</v-btn>
          <v-btn size="small" variant="outlined" prepend-icon="mdi-domain" :disabled="isClosed || !establishmentItems.length" @click="openNotice('establishment')">Aviso a establecimiento</v-btn>
        </div>
        <p class="text-body-2 text-medium-emphasis">
          Exclie no envía estos avisos por su cuenta: genera el texto, una persona lo revisa y lo envía, y aquí registra
          cuándo y por qué medio.
        </p>

        <p v-if="!notices.length" class="text-body-2 text-medium-emphasis mb-0">Todavía no se ha generado ningún aviso.</p>
        <div v-for="n in notices" :key="n.uuid" class="aviso pa-3 mb-2">
          <div class="d-flex flex-wrap align-center ga-2">
            <span class="font-weight-bold text-body-2">{{ n.recipient_label }}</span>
            <v-chip size="x-small" :color="n.sent ? 'success' : 'warning'" variant="tonal">{{ n.sent ? 'Enviado' : 'Por enviar' }}</v-chip>
          </div>
          <p class="text-caption text-medium-emphasis mb-1">
            {{ n.audience_label }} · le corresponde enviarlo: {{ n.sender_label }} · generado {{ fmtDate(n.generated_at, true) }}{{ n.generated_by ? ' por ' + n.generated_by : '' }}
          </p>
          <p v-if="n.sent" class="text-body-2 mb-1">
            Enviado el {{ fmtDate(n.sent_at, true) }} por {{ n.sent_channel_label }}<template v-if="n.sent_recipients_count !== null"> a {{ n.sent_recipients_count.toLocaleString('es-MX') }} destinatarios</template>.
            Registró: {{ n.sent_recorded_by || 'Sin dato' }}. {{ n.sent_note }}
          </p>
          <div class="d-flex flex-wrap ga-2 mt-1">
            <v-btn size="small" variant="text" :prepend-icon="shown === n.uuid ? 'mdi-eye-off-outline' : 'mdi-eye-outline'"
              @click="shown = shown === n.uuid ? null : n.uuid">{{ shown === n.uuid ? 'Ocultar texto' : 'Ver texto' }}</v-btn>
            <v-btn size="small" variant="text" prepend-icon="mdi-content-copy" @click="copyBody(n)">{{ copied === n.uuid ? 'Copiado' : 'Copiar' }}</v-btn>
            <v-btn v-if="!n.sent" size="small" color="primary" variant="flat" prepend-icon="mdi-send-check-outline" @click="openDelivery(n)">Registrar envío</v-btn>
          </div>
          <pre v-if="shown === n.uuid" class="aviso-texto text-body-2 mt-2 pa-3">{{ n.body }}</pre>
        </div>
      </v-card-text>
    </v-card>

    <!-- Bitácora -->
    <v-card rounded="lg" variant="flat" class="border">
      <v-card-text>
        <p class="text-subtitle-2 mb-1">Bitácora</p>
        <p class="text-body-2 text-medium-emphasis">Cada cambio queda aquí con su hora y quién lo hizo. Nada se borra.</p>
        <div class="d-flex flex-wrap align-start ga-2 mb-3">
          <v-textarea v-model="noteForm.note" label="Agregar una nota" variant="outlined" rows="1" auto-grow density="compact"
            class="flex-grow-1" style="min-width: 220px" :error-messages="noteForm.errors.note" />
          <v-btn color="primary" variant="flat" :disabled="!noteForm.note.trim()" :loading="noteForm.processing" @click="submitNote">Agregar</v-btn>
        </div>
        <v-timeline side="end" density="compact" align="start" truncate-line="both">
          <v-timeline-item v-for="e in eventsDesc" :key="e.id" size="small" dot-color="surface-variant" :icon="EVENT_ICON[e.event]">
            <p class="text-body-2 mb-0"><strong>{{ e.event_label }}</strong> · {{ fmtDate(e.created_at, true) }}{{ e.user ? ' · ' + e.user : '' }}</p>
            <p v-if="e.note" class="text-body-2 texto-libre mb-1">{{ e.note }}</p>
            <ul v-if="e.changes.length" class="text-caption pl-4 mb-1 cambios">
              <li v-for="(c, k) in e.changes" :key="k">
                <strong>{{ c.field }}:</strong>&nbsp;<template v-if="c.from !== null"><span class="text-medium-emphasis">{{ c.from }}</span>&nbsp;→&nbsp;</template>{{ c.to ?? '(vacío)' }}
              </li>
            </ul>
          </v-timeline-item>
        </v-timeline>
      </v-card-text>
    </v-card>

    <!-- Diálogos -->
    <v-dialog v-model="editDialog" max-width="720" scrollable :fullscreen="$vuetify.display.xs">
      <v-card rounded="lg">
        <v-card-title class="text-h6">Editar datos · {{ incident.folio }}</v-card-title>
        <v-card-text><IncidentForm :form="editForm" :options="options" editing /></v-card-text>
        <v-card-actions>
          <v-spacer />
          <v-btn variant="text" @click="editDialog = false">Cancelar</v-btn>
          <v-btn color="primary" variant="flat" :loading="editForm.processing" @click="submitEdit">Guardar</v-btn>
        </v-card-actions>
      </v-card>
    </v-dialog>

    <v-dialog v-model="statusDialog" max-width="520" :fullscreen="$vuetify.display.xs">
      <v-card rounded="lg">
        <v-card-title class="text-h6">Cambiar estado</v-card-title>
        <v-card-text>
          <v-radio-group v-model="statusForm.status" :error-messages="statusForm.errors.status">
            <v-radio v-for="s in statusItems" :key="s.value" :label="s.title" :value="s.value" color="primary" />
          </v-radio-group>
          <p v-if="statusForm.status === 'closed'" class="text-caption text-medium-emphasis">
            Para cerrar: la afectación ya decidida, la revisión posterior escrita y, si afecta de forma significativa, cada aviso con su envío registrado.
          </p>
          <v-textarea v-model="statusForm.note" label="Nota (opcional)" variant="outlined" rows="2" auto-grow :error-messages="statusForm.errors.note" />
        </v-card-text>
        <v-card-actions>
          <v-spacer />
          <v-btn variant="text" @click="statusDialog = false">Cancelar</v-btn>
          <v-btn color="primary" variant="flat" :disabled="!statusForm.status" :loading="statusForm.processing" @click="submitStatus">Guardar</v-btn>
        </v-card-actions>
      </v-card>
    </v-dialog>

    <v-dialog v-model="sigDialog" max-width="620" scrollable :fullscreen="$vuetify.display.xs">
      <v-card rounded="lg">
        <v-card-title class="text-h6">¿Afecta de forma significativa?</v-card-title>
        <v-card-text>
          <p class="text-body-2 text-medium-emphasis">Marca lo que aplica; ayuda a decidir, pero la decisión y su razón son tuyas.</p>
          <v-checkbox v-for="f in options.factors" :key="f.value" v-model="sigForm.factors" :value="f.value" :label="f.title"
            density="compact" hide-details color="primary" />
          <v-radio-group v-model="sigForm.significance" class="mt-3" :error-messages="sigForm.errors.significance">
            <v-radio label="Sí afecta de forma significativa: hay que avisar de inmediato" value="yes" color="error" />
            <v-radio label="No afecta de forma significativa" value="no" color="success" />
          </v-radio-group>
          <v-textarea v-model="sigForm.reason" label="Por qué" variant="outlined" rows="3" auto-grow :error-messages="sigForm.errors.reason" />
        </v-card-text>
        <v-card-actions>
          <v-spacer />
          <v-btn variant="text" @click="sigDialog = false">Cancelar</v-btn>
          <v-btn color="primary" variant="flat" :disabled="!sigForm.significance" :loading="sigForm.processing" @click="submitSig">Guardar decisión</v-btn>
        </v-card-actions>
      </v-card>
    </v-dialog>

    <v-dialog v-model="noticeDialog" max-width="560" :fullscreen="$vuetify.display.xs">
      <v-card rounded="lg">
        <v-card-title class="text-h6">{{ noticeForm.audience === 'patient' ? 'Aviso a pacientes' : 'Aviso a establecimiento' }}</v-card-title>
        <v-card-text>
          <v-select v-model="noticeForm.organization_id" :items="establishmentItems" label="Establecimiento" variant="outlined" density="comfortable"
            :clearable="noticeForm.audience === 'patient'" :error-messages="noticeForm.errors.organization_id"
            :hint="noticeForm.audience === 'patient' ? 'Vacío si son datos de la cuenta o del portal, de los que Exclie es responsable' : ''" persistent-hint />
          <v-text-field v-model="noticeForm.contact" label="Contacto para dudas" variant="outlined" density="comfortable" class="mt-3"
            hint="Correo o teléfono del responsable que atenderá las preguntas" persistent-hint :error-messages="noticeForm.errors.contact" />
          <v-alert type="info" variant="tonal" density="compact" class="mt-3">{{ noticeSenderHint }}</v-alert>
          <v-alert v-if="noticeForm.errors.audience" type="error" variant="tonal" density="compact" class="mt-2">{{ noticeForm.errors.audience }}</v-alert>
          <v-alert v-if="noticeForm.audience === 'patient' && incident.significance !== 'yes'" type="warning" variant="tonal" density="compact" class="mt-2">
            Todavía no se decidió que afecte de forma significativa. Puedes generar el aviso igual.
          </v-alert>
        </v-card-text>
        <v-card-actions>
          <v-spacer />
          <v-btn variant="text" @click="noticeDialog = false">Cancelar</v-btn>
          <v-btn color="primary" variant="flat" :loading="noticeForm.processing" @click="submitNotice">Generar texto</v-btn>
        </v-card-actions>
      </v-card>
    </v-dialog>

    <v-dialog :model-value="!!deliveryNotice" max-width="560" :fullscreen="$vuetify.display.xs" @update:model-value="v => { if (!v) deliveryNotice = null }">
      <v-card v-if="deliveryNotice" rounded="lg">
        <v-card-title class="text-h6">Registrar envío</v-card-title>
        <v-card-text>
          <p class="text-body-2 mb-3">{{ deliveryNotice.recipient_label }}</p>
          <v-text-field v-model="deliveryForm.sent_at" type="datetime-local" label="Cuándo se envió" variant="outlined" density="comfortable"
            :max="options.now_local" :error-messages="deliveryForm.errors.sent_at" />
          <v-select v-model="deliveryForm.channel" :items="options.channels" label="Por qué medio" variant="outlined" density="comfortable"
            :error-messages="deliveryForm.errors.channel" />
          <v-text-field v-model.number="deliveryForm.recipients_count" type="number" min="0" label="A cuántas personas (si aplica)"
            variant="outlined" density="comfortable" :error-messages="deliveryForm.errors.recipients_count" />
          <v-textarea v-model="deliveryForm.note" label="Quién lo envió y por qué por ese medio" variant="outlined" rows="2" auto-grow
            hint="Sin nombres de pacientes" persistent-hint :error-messages="deliveryForm.errors.note" />
          <p class="text-caption text-medium-emphasis mt-2 mb-0">El registro de envío no se puede cambiar después.</p>
        </v-card-text>
        <v-card-actions>
          <v-spacer />
          <v-btn variant="text" @click="deliveryNotice = null">Cancelar</v-btn>
          <v-btn color="primary" variant="flat" :disabled="!deliveryForm.channel" :loading="deliveryForm.processing" @click="submitDelivery">Registrar</v-btn>
        </v-card-actions>
      </v-card>
    </v-dialog>
  </v-container>
</template>

<style scoped>
.texto-libre { white-space: pre-wrap; }
.aviso { border: 1px solid rgba(var(--v-border-color), var(--v-border-opacity)); border-radius: 8px; }
.aviso-texto {
  white-space: pre-wrap;
  font-family: inherit;
  background: rgba(var(--v-theme-on-surface), 0.04);
  border-radius: 8px;
  max-height: 720px;
  overflow: auto;
}
.cambios { word-break: break-word; }
</style>
