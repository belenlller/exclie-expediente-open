<script setup>
import { ref, computed } from 'vue'
import { Head, Link, useForm } from '@inertiajs/vue3'
import LayoutV2 from '@/Layouts/LayoutV2.vue'
import EmptyState from '@/Components/V2/EmptyState.vue'
import { useLocale } from '@/composables/useLocale'

const { tr } = useLocale()

defineOptions({ layout: LayoutV2 })

const props = defineProps({
  patient: Object,
  responsible: { type: String, default: null },
  consents: { type: Array, default: () => [] },
  ai_allowed: { type: Boolean, default: true },
  consent_history: { type: Array, default: () => [] },
  arco: { type: Array, default: () => [] },
  arco_rights: { type: Object, default: () => ({}) },
  access: { type: Object, default: () => ({ views: [], access_changes: [], current_access: [] }) },
  legal: { type: Array, default: () => [] },
})

const HELP = {
  health_data: tr('Permite registrar y usar tu información de salud para atenderte. Si la revocas, tu médico conserva lo que la ley obliga (al menos 5 años), pero no podrá seguir integrando tu expediente en Exclie.'),
  ai: tr('Herramientas de apoyo: a tu médico le resumen tu expediente y le proponen borradores que él revisa y firma; a ti te explican tu información. Nunca deciden por sí solas.'),
  telemedicine: tr('Consultas por videollamada o mensajes con tu médico.'),
  share_doctors: tr('Que tu médico pueda dar acceso a tu expediente a otros médicos (segunda opinión, interconsulta).'),
}
const STATUS = {
  granted: { label: tr('Autorizado'), color: 'success' },
  revoked: { label: tr('Revocado'), color: 'error' },
  objected: { label: tr('Me opongo'), color: 'error' },
  pending: { label: tr('Sin decidir'), color: undefined },
}

// ---- Consentimientos ----
const consentForm = useForm({ purpose: null, status: null })
const confirm = ref(null)
function decide(purpose, status) {
  if (status !== 'granted' && purpose === 'health_data') {
    confirm.value = { purpose, status }
    return
  }
  send(purpose, status)
}
function send(purpose, status) {
  consentForm.purpose = purpose
  consentForm.status = status
  consentForm.post(route('c26.portal.privacy.consent'), { preserveScroll: true, onFinish: () => { confirm.value = null } })
}
const aiConsent = computed(() => props.consents.find(c => c.purpose === 'ai'))
const otherConsents = computed(() => props.consents.filter(c => c.purpose !== 'ai'))

// ---- ARCO ----
const arcoDialog = ref(false)
const arcoForm = useForm({ right: 'access', description: '', target_doctor_user_id: null })
function newArco(prefill = {}) {
  arcoForm.reset()
  arcoForm.clearErrors()
  Object.assign(arcoForm, prefill)
  arcoDialog.value = true
}
function askRevoke(a) {
  newArco({
    right: 'opposition',
    target_doctor_user_id: a.user_id,
    description: `Solicito que se retire el acceso a mi expediente de ${a.who.name} (${a.role_label}).`,
  })
}
function submitArco() {
  arcoForm.post(route('c26.portal.privacy.arco'), { preserveScroll: true, onSuccess: () => { arcoDialog.value = false } })
}
const rightOptions = computed(() => Object.entries(props.arco_rights).map(([value, title]) => ({ value, title })))
const RIGHT_HELP = {
  access: tr('Conocer qué datos tuyos se tienen y cómo se usan. Recuerda que en "Mi copia" puedes descargarlos de inmediato.'),
  rectification: tr('Corregir un dato inexacto o incompleto (por ejemplo, tu fecha de nacimiento o una alergia).'),
  cancellation: tr('Que se eliminen datos que ya no son necesarios. El expediente clínico se conserva el tiempo que exige la ley; mientras tanto se bloquea para otros usos.'),
  opposition: tr('Que se deje de usar tu información para un fin específico, o retirar el acceso a un médico.'),
}
const arcoStatus = (a) => {
  if (a.status === 'received') return { label: a.overdue ? tr('Plazo vencido') : tr('En revisión'), color: a.overdue ? 'error' : 'info' }
  if (a.status === 'answered') return { label: tr('Procedente: en proceso'), color: 'primary' }
  return { label: a.resolution === 'denied' ? tr('Improcedente') : tr('Cumplida'), color: a.resolution === 'denied' ? 'warning' : 'success' }
}

const fmt = (iso) => iso ? new Date(iso.length === 10 ? iso + 'T12:00:00' : iso.replace(' ', 'T')).toLocaleDateString('es-MX', { year: 'numeric', month: 'short', day: 'numeric' }) : '—'
const fmtTime = (iso) => iso ? new Date(iso.replace(' ', 'T')).toLocaleString('es-MX', { dateStyle: 'medium', timeStyle: 'short' }) : '—'
</script>

<template>
  <Head title="Mi privacidad" />

  <v-container class="py-4 py-md-8 portal-page" style="max-width: 860px">
    <div class="d-flex align-center ga-3 mb-4">
      <Link :href="route('v2.portal.index')" class="text-decoration-none">
        <v-btn icon="mdi-arrow-left" variant="text" aria-label="Volver" />
      </Link>
      <div>
        <h1 class="text-h5 font-weight-bold">Mi privacidad</h1>
        <p class="text-body-2 text-medium-emphasis mb-0">
          Tú decides cómo se usan tus datos.<template v-if="responsible"> Responsable de tu expediente: <strong>{{ responsible }}</strong>.</template>
        </p>
      </div>
    </div>

    <!-- Inteligencia artificial -->
    <v-card rounded="lg" variant="flat" class="border mb-4">
      <v-card-item>
        <template #prepend><v-icon icon="mdi-robot-outline" color="primary" /></template>
        <v-card-title class="text-subtitle-1 font-weight-bold">Inteligencia artificial con mi expediente</v-card-title>
        <template #append>
          <v-chip size="small" :color="ai_allowed ? 'success' : 'error'" variant="tonal">{{ ai_allowed ? 'Permitida' : 'Desactivada' }}</v-chip>
        </template>
      </v-card-item>
      <v-card-text>
        <p class="text-body-2 mb-3">{{ HELP.ai }}</p>
        <div class="d-flex flex-wrap ga-2">
          <v-btn :variant="aiConsent?.status === 'granted' ? 'flat' : 'outlined'" :color="aiConsent?.status === 'granted' ? 'primary' : undefined" :prepend-icon="aiConsent?.status === 'granted' ? 'mdi-check' : undefined" :loading="consentForm.processing && consentForm.status === 'granted'" @click="decide('ai', 'granted')">Autorizo</v-btn>
          <v-btn :variant="aiConsent?.status === 'revoked' ? 'flat' : 'outlined'" :color="aiConsent?.status === 'revoked' ? 'error' : undefined" :prepend-icon="aiConsent?.status === 'revoked' ? 'mdi-check' : undefined" @click="decide('ai', 'revoked')">Revoco mi consentimiento</v-btn>
          <v-btn :variant="aiConsent?.status === 'objected' ? 'flat' : 'outlined'" :color="aiConsent?.status === 'objected' ? 'error' : undefined" :prepend-icon="aiConsent?.status === 'objected' ? 'mdi-check' : undefined" @click="decide('ai', 'objected')">Me opongo</v-btn>
        </div>
        <p class="text-caption text-medium-emphasis mt-3 mb-0">
          Oponerte (un derecho que te da la Ley Federal de Protección de Datos Personales en Posesión de los Particulares) o revocar apaga la IA con tu expediente
          para tu médico y para ti. Tu atención no cambia: tu médico te sigue atendiendo igual.
        </p>
      </v-card-text>
    </v-card>

    <!-- Otros consentimientos -->
    <v-card rounded="lg" variant="flat" class="border mb-4">
      <v-card-item>
        <template #prepend><v-icon icon="mdi-check-decagram-outline" color="primary" /></template>
        <v-card-title class="text-subtitle-1 font-weight-bold">Mis consentimientos</v-card-title>
        <v-card-subtitle>Puedes darlos o revocarlos cuando quieras. Queda registro de cada cambio.</v-card-subtitle>
      </v-card-item>
      <v-list lines="three" bg-color="transparent">
        <template v-for="(c, i) in otherConsents" :key="c.purpose">
          <v-divider v-if="i" />
          <v-list-item>
            <v-list-item-title class="font-weight-medium d-flex align-center flex-wrap ga-2">
              {{ c.label }}
              <v-chip size="x-small" :color="STATUS[c.status]?.color" variant="tonal">{{ STATUS[c.status]?.label }}</v-chip>
            </v-list-item-title>
            <div class="text-body-2 text-medium-emphasis my-1">{{ HELP[c.purpose] }}</div>
            <div class="d-flex ga-2 mt-1">
              <v-btn size="small" :variant="c.status === 'granted' ? 'flat' : 'outlined'" :color="c.status === 'granted' ? 'primary' : undefined" :prepend-icon="c.status === 'granted' ? 'mdi-check' : undefined" @click="decide(c.purpose, 'granted')">Autorizo</v-btn>
              <v-btn size="small" :variant="c.status === 'revoked' ? 'flat' : 'outlined'" :color="c.status === 'revoked' ? 'error' : undefined" :prepend-icon="c.status === 'revoked' ? 'mdi-check' : undefined" @click="decide(c.purpose, 'revoked')">Revoco</v-btn>
            </div>
          </v-list-item>
        </template>
      </v-list>
    </v-card>

    <!-- Quién vio mi expediente -->
    <v-card rounded="lg" variant="flat" class="border mb-4">
      <v-card-item>
        <template #prepend><v-icon icon="mdi-eye-outline" color="primary" /></template>
        <v-card-title class="text-subtitle-1 font-weight-bold">Quién vio mi expediente</v-card-title>
      </v-card-item>
      <v-card-text>
        <div class="text-overline">Con acceso hoy</div>
        <p v-if="!access.current_access.length" class="text-body-2 text-medium-emphasis">Nadie más tiene acceso.</p>
        <v-list density="compact" bg-color="transparent" class="mb-2">
          <v-list-item v-for="a in access.current_access" :key="a.user_id" :title="a.who.name"
            :subtitle="a.role_label + (a.until ? ' · hasta ' + fmt(a.until) : '')">
            <template #prepend><v-icon :icon="a.role === 'owner' ? 'mdi-account-star' : 'mdi-account-clock-outline'" /></template>
            <template #append>
              <v-btn v-if="a.role !== 'owner'" size="small" variant="text" color="error" @click="askRevoke(a)">Pedir que se retire</v-btn>
            </template>
          </v-list-item>
        </v-list>

        <div class="text-overline">Consultas recientes</div>
        <EmptyState v-if="!access.views.length" icon="mdi-eye-off-outline" title="Sin consultas registradas" subtitle="Aquí verás quién abre tu expediente y cuándo." />
        <v-timeline v-else density="compact" side="end" truncate-line="both">
          <v-timeline-item v-for="(v, i) in access.views" :key="i" size="x-small" dot-color="primary">
            <div class="text-body-2"><strong>{{ v.who.name }}</strong><span v-if="v.who.role" class="text-medium-emphasis"> · {{ v.who.role }}</span></div>
            <div class="text-caption text-medium-emphasis">{{ v.action }}<template v-if="v.times > 1"> ({{ v.times }} veces)</template> · {{ fmtTime(v.at) }}</div>
          </v-timeline-item>
        </v-timeline>

        <template v-if="access.access_changes.length">
          <div class="text-overline mt-2">Cambios de acceso</div>
          <v-list density="compact" bg-color="transparent">
            <v-list-item v-for="(c, i) in access.access_changes" :key="i" :title="c.who.name" :subtitle="c.action + (c.role ? ' (' + c.role + ')' : '') + ' · ' + fmt(c.at)" />
          </v-list>
        </template>
      </v-card-text>
    </v-card>

    <!-- ARCO -->
    <v-card rounded="lg" variant="flat" class="border mb-4">
      <v-card-item>
        <template #prepend><v-icon icon="mdi-scale-balance" color="primary" /></template>
        <v-card-title class="text-subtitle-1 font-weight-bold">Mis solicitudes (derechos ARCO)</v-card-title>
        <v-card-subtitle>Acceso, rectificación, cancelación u oposición. Respuesta en 20 días hábiles.</v-card-subtitle>
        <template #append><v-btn color="primary" prepend-icon="mdi-plus" @click="newArco()">Nueva</v-btn></template>
      </v-card-item>
      <v-card-text>
        <EmptyState v-if="!arco.length" icon="mdi-scale-balance" title="No has hecho solicitudes" />
        <v-expansion-panels v-else variant="accordion">
          <v-expansion-panel v-for="a in arco" :key="a.id">
            <v-expansion-panel-title>
              <div class="d-flex flex-column flex-sm-row ga-1 ga-sm-3 align-sm-center w-100">
                <span class="font-weight-medium">{{ a.folio }}</span>
                <span class="text-body-2">{{ a.right_label }}</span>
                <v-chip size="x-small" :color="arcoStatus(a).color" variant="tonal" class="ml-sm-auto mr-2">{{ arcoStatus(a).label }}</v-chip>
              </div>
            </v-expansion-panel-title>
            <v-expansion-panel-text>
              <p class="text-body-2 mb-2">{{ a.description }}</p>
              <div class="text-caption text-medium-emphasis">Recibida {{ fmt(a.received_at) }} · respuesta a más tardar {{ fmt(a.response_due_on) }}</div>
              <v-alert v-if="a.extended" type="info" variant="tonal" density="compact" class="mt-2">Plazo ampliado: {{ a.extension_reason }}</v-alert>
              <v-alert v-if="a.response_text" :type="a.resolution === 'denied' ? 'warning' : 'success'" variant="tonal" density="compact" class="mt-2">
                <strong>{{ a.resolution_label }}.</strong> {{ a.response_text }}
                <div v-if="a.effective_due_on && !a.effective_at" class="text-caption mt-1">Se hará efectiva a más tardar el {{ fmt(a.effective_due_on) }}.</div>
                <div v-if="a.effective_at" class="text-caption mt-1">Cumplida el {{ fmt(a.effective_at) }}.</div>
              </v-alert>
              <p v-if="a.resolution === 'denied'" class="text-caption text-medium-emphasis mt-2 mb-0">
                Si no estás de acuerdo, puedes acudir a la Secretaría Anticorrupción y Buen Gobierno.
              </p>
            </v-expansion-panel-text>
          </v-expansion-panel>
        </v-expansion-panels>
      </v-card-text>
    </v-card>

    <!-- Documentos legales -->
    <v-card rounded="lg" variant="flat" class="border mb-4">
      <v-card-item>
        <template #prepend><v-icon icon="mdi-file-document-outline" color="primary" /></template>
        <v-card-title class="text-subtitle-1 font-weight-bold">Avisos y condiciones</v-card-title>
      </v-card-item>
      <v-list density="compact" bg-color="transparent">
        <v-list-item v-for="l in legal" :key="l.type" :href="l.url" target="_blank" rel="noopener" :title="l.title"
          :subtitle="'Versión ' + l.version + (l.accepted_at ? ' · aceptada el ' + fmt(l.accepted_at) : '')">
          <template #append><v-icon icon="mdi-open-in-new" size="18" /></template>
        </v-list-item>
      </v-list>
      <v-expansion-panels v-if="consent_history.length" variant="accordion" class="px-4 pb-4">
        <v-expansion-panel title="Historial de mis decisiones" elevation="0">
          <v-expansion-panel-text>
            <div v-for="(h, i) in consent_history" :key="i" class="text-body-2 py-1">
              {{ fmtTime(h.at) }} · {{ h.purpose }}: <strong>{{ STATUS[h.status]?.label || h.status }}</strong>
            </div>
          </v-expansion-panel-text>
        </v-expansion-panel>
      </v-expansion-panels>
    </v-card>

    <!-- Diálogo: nueva solicitud ARCO -->
    <v-dialog v-model="arcoDialog" max-width="560" :fullscreen="$vuetify.display.xs">
      <v-card rounded="lg">
        <v-card-title class="text-h6">Nueva solicitud</v-card-title>
        <v-card-text>
          <v-select v-model="arcoForm.right" :items="rightOptions" label="¿Qué derecho quieres ejercer?" variant="outlined" :error-messages="arcoForm.errors.right" />
          <p class="text-caption text-medium-emphasis mt-n2 mb-3">{{ RIGHT_HELP[arcoForm.right] }}</p>
          <v-textarea v-model="arcoForm.description" label="Cuéntanos qué datos y qué necesitas" variant="outlined" rows="4" auto-grow counter="3000" :error-messages="arcoForm.errors.description" />
          <p class="text-caption text-medium-emphasis mb-0">
            La recibe tu médico (responsable de tu expediente) y Exclie vigila el plazo: te responden en máximo 20 días hábiles
            y, si procede, se cumple en 15 días hábiles más. Te avisamos de cada avance.
          </p>
        </v-card-text>
        <v-card-actions>
          <v-spacer />
          <v-btn variant="text" @click="arcoDialog = false">Cancelar</v-btn>
          <v-btn color="primary" variant="flat" :loading="arcoForm.processing" @click="submitArco">Enviar solicitud</v-btn>
        </v-card-actions>
      </v-card>
    </v-dialog>

    <!-- Confirmación: revocar datos de salud -->
    <v-dialog :model-value="!!confirm" max-width="480" @update:model-value="v => { if (!v) confirm = null }">
      <v-card rounded="lg">
        <v-card-title class="text-h6">¿Revocar el tratamiento de tus datos de salud?</v-card-title>
        <v-card-text class="text-body-2">{{ HELP.health_data }}</v-card-text>
        <v-card-actions>
          <v-spacer />
          <v-btn variant="text" @click="confirm = null">Cancelar</v-btn>
          <v-btn color="error" variant="flat" :loading="consentForm.processing" @click="send(confirm.purpose, confirm.status)">Revocar</v-btn>
        </v-card-actions>
      </v-card>
    </v-dialog>
  </v-container>
</template>
