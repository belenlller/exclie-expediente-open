<script setup>
import { ref, computed } from 'vue'
import { Head, Link, useForm } from '@inertiajs/vue3'
import LayoutV2 from '@/Layouts/LayoutV2.vue'
import EmptyState from '@/Components/V2/EmptyState.vue'
import { useLocale } from '@/composables/useLocale'

const { tr } = useLocale()

defineOptions({ layout: LayoutV2 })

const props = defineProps({
  isSuperAdmin: { type: Boolean, default: false },
  requests: { type: Array, default: () => [] },
})

const tab = ref('open')
const open = computed(() => props.requests.filter(r => r.status !== 'completed'))
const closed = computed(() => props.requests.filter(r => r.status === 'completed'))
const overdue = computed(() => props.requests.filter(r => r.overdue).length)
const list = computed(() => tab.value === 'open' ? open.value : closed.value)

const selected = ref(null)
const form = useForm({ action: 'respond', resolution: 'granted', text: '' })
function openDialog(r, action) {
  selected.value = r
  form.reset()
  form.clearErrors()
  form.action = action
  if (action === 'respond') form.resolution = 'granted'
}
function submit() {
  form.patch(route('c26.privacy.arco.update', selected.value.id), { preserveScroll: true, onSuccess: () => { selected.value = null } })
}
const dialogTitle = computed(() => ({ respond: tr('Responder solicitud'), extend: tr('Ampliar el plazo (una sola vez)'), complete: tr('Marcar como cumplida') }[form.action]))

const STATUS = {
  received: { label: tr('Por responder'), color: 'info' },
  answered: { label: tr('Procedente: por cumplir'), color: 'primary' },
  completed: { label: tr('Cerrada'), color: 'success' },
}
const fmt = (iso) => iso ? new Date(iso.length === 10 ? iso + 'T12:00:00' : iso).toLocaleDateString('es-MX', { year: 'numeric', month: 'short', day: 'numeric' }) : '—'
</script>

<template>
  <Head title="Solicitudes ARCO" />

  <v-container class="py-4 py-md-8" style="max-width: 1000px">
    <h1 class="text-h5 font-weight-bold">Solicitudes ARCO</h1>
    <p class="text-body-2 text-medium-emphasis mb-4">
      Como médico titular eres responsable de los datos de tus pacientes. Responde en 20 días hábiles y, si procede,
      cúmplela en 15 días hábiles más (Ley Federal de Protección de Datos Personales en Posesión de los Particulares).
      Exclie vigila los plazos.
    </p>

    <v-alert v-if="overdue" type="error" variant="tonal" rounded="lg" class="mb-4" icon="mdi-alarm">
      {{ overdue }} {{ overdue === 1 ? 'solicitud tiene' : 'solicitudes tienen' }} el plazo vencido.
    </v-alert>

    <v-tabs v-model="tab" color="primary" class="mb-2">
      <v-tab value="open">Abiertas ({{ open.length }})</v-tab>
      <v-tab value="closed">Cerradas ({{ closed.length }})</v-tab>
    </v-tabs>

    <v-card rounded="lg" variant="flat" class="border">
      <EmptyState v-if="!list.length" icon="mdi-scale-balance" :title="tab === 'open' ? 'Sin solicitudes pendientes' : 'Sin solicitudes cerradas'" />
      <v-list v-else lines="three" bg-color="transparent">
        <template v-for="(r, i) in list" :key="r.id">
          <v-divider v-if="i" />
          <v-list-item>
            <v-list-item-title class="d-flex flex-wrap align-center ga-2">
              <span class="font-weight-bold">{{ r.folio }}</span>
              <span>{{ r.right_label }}</span>
              <v-chip size="x-small" :color="r.overdue ? 'error' : STATUS[r.status].color" variant="tonal">{{ r.overdue ? 'Vencida' : STATUS[r.status].label }}</v-chip>
              <v-chip v-if="r.extended" size="x-small" variant="outlined">Plazo ampliado</v-chip>
            </v-list-item-title>
            <v-list-item-subtitle>
              <Link v-if="r.patient_id" :href="'/v2/patients/' + r.patient_id" class="text-primary">{{ r.patient_name || 'Paciente' }}</Link>
              · recibida {{ fmt(r.received_at) }}
              · responder antes del <strong>{{ fmt(r.response_due_on) }}</strong>
              <template v-if="r.effective_due_on"> · cumplir antes del <strong>{{ fmt(r.effective_due_on) }}</strong></template>
              <template v-if="isSuperAdmin && r.responsible"> · responsable: {{ r.responsible }}</template>
            </v-list-item-subtitle>
            <p class="text-body-2 mt-2 mb-1">{{ r.description }}</p>
            <v-alert v-if="r.revoke_access_user" type="warning" variant="tonal" density="compact" class="my-2">
              Pide retirar el acceso de <strong>{{ r.revoke_access_user }}</strong>. Retíralo desde el expediente del paciente (Accesos) y márcala como cumplida.
            </v-alert>
            <p v-if="r.response_text" class="text-body-2 text-medium-emphasis mb-1"><strong>{{ r.resolution_label }}:</strong> {{ r.response_text }}</p>
            <div class="d-flex flex-wrap ga-2 mt-2">
              <template v-if="r.status === 'received'">
                <v-btn size="small" color="primary" variant="flat" v-contexto:solicitud @click="openDialog(r, 'respond')">Responder</v-btn>
                <v-btn v-if="!r.extended" size="small" variant="outlined" @click="openDialog(r, 'extend')">Ampliar plazo</v-btn>
              </template>
              <v-btn v-if="r.status === 'answered'" size="small" color="success" variant="flat" @click="openDialog(r, 'complete')">Marcar como cumplida</v-btn>
            </div>
          </v-list-item>
        </template>
      </v-list>
    </v-card>

    <v-dialog :model-value="!!selected" max-width="560" :fullscreen="$vuetify.display.xs" @update:model-value="v => { if (!v) selected = null }">
      <v-card v-if="selected" rounded="lg">
        <v-card-title class="text-h6">{{ dialogTitle }} · {{ selected.folio }}</v-card-title>
        <v-card-text>
          <v-radio-group v-if="form.action === 'respond'" v-model="form.resolution" inline :error-messages="form.errors.resolution">
            <v-radio label="Procedente" value="granted" color="primary" />
            <v-radio label="Improcedente" value="denied" color="warning" />
          </v-radio-group>
          <v-textarea v-if="form.action !== 'complete'" v-model="form.text" variant="outlined" rows="4" auto-grow
            :label="form.action === 'extend' ? 'Motivo de la ampliación' : (form.resolution === 'denied' ? 'Motivo (fundado y explicado)' : 'Respuesta al paciente')"
            :error-messages="form.errors.text" />
          <v-textarea v-else v-model="form.text" variant="outlined" rows="2" auto-grow label="Nota (opcional)" />
          <p class="text-caption text-medium-emphasis mb-0">El paciente recibe un aviso y ve la respuesta en su portal.</p>
          <v-alert v-if="form.errors.action" type="error" variant="tonal" density="compact" class="mt-2">{{ form.errors.action }}</v-alert>
        </v-card-text>
        <v-card-actions>
          <v-spacer />
          <v-btn variant="text" @click="selected = null">Cancelar</v-btn>
          <v-btn color="primary" variant="flat" :loading="form.processing" @click="submit">Guardar</v-btn>
        </v-card-actions>
      </v-card>
    </v-dialog>
  </v-container>
</template>
