<script setup>
// Panel "Recordatorios de mañana" para recepción (2026-10-02).
// El correo se envía solo (comando programado ~24 h antes); aquí se cubre a los
// pacientes sin correo: un botón por cita abre WhatsApp (wa.me) con el mensaje
// prellenado y marca la cita como "recordada". Exclie no tiene API de WhatsApp.
import { ref, computed, watch } from 'vue'
import axios from 'axios'
import { useSnackbar } from '@/composables/useSnackbar'
import { useLocale } from '@/composables/useLocale'

const { tr } = useLocale()

const props = defineProps({
  modelValue: { type: Boolean, default: false },
})
const emit = defineEmits(['update:modelValue'])

const snackbar = useSnackbar()
const loading = ref(false)
const error = ref(false)
const panel = ref(null)
const date = ref('')
const busyId = ref(null)
const savingSetting = ref(false)

const rows = computed(() => panel.value?.rows ?? [])
const summary = computed(() => panel.value?.summary ?? {})

watch(() => props.modelValue, (open) => {
  if (open) load()
})

async function load(selectedDate = null) {
  loading.value = true
  error.value = false
  try {
    const res = await axios.get(route('clinical.appointment-reminders.index'), {
      params: selectedDate ? { date: selectedDate } : {},
    })
    panel.value = res.data
    date.value = res.data.date
  } catch (e) {
    error.value = true
  } finally {
    loading.value = false
  }
}

function replaceRow(row) {
  const idx = panel.value.rows.findIndex(r => r.id === row.id)
  if (idx >= 0) panel.value.rows[idx] = row
}

async function sendWhatsapp(row) {
  if (!row.whatsapp_url) return
  window.open(row.whatsapp_url, '_blank', 'noopener,noreferrer')
  busyId.value = row.id
  try {
    const res = await axios.post(route('clinical.appointments.whatsapp-reminded', row.id))
    replaceRow(res.data.row)
  } catch (e) {
    snackbar.showError(tr('Se abrió WhatsApp, pero no se pudo marcar como recordado.'))
  } finally {
    busyId.value = null
  }
}

async function toggleOptOut(row) {
  busyId.value = row.id
  try {
    const res = await axios.patch(route('clinical.appointments.reminder-opt-out', row.id), { opt_out: !row.opted_out })
    replaceRow(res.data.row)
    snackbar.showSuccess(res.data.row.opted_out ? tr('El paciente ya no recibirá recordatorios.') : tr('Recordatorios reactivados para el paciente.'))
  } catch (e) {
    snackbar.showError(tr('No se pudo actualizar la preferencia del paciente.'))
  } finally {
    busyId.value = null
  }
}

async function toggleOrgSetting(enabled) {
  savingSetting.value = true
  try {
    const res = await axios.patch(route('clinical.appointment-reminders.settings'), { enabled })
    panel.value.org_reminders_enabled = res.data.org_reminders_enabled
    snackbar.showSuccess(enabled ? tr('Recordatorios por correo activados.') : tr('Recordatorios por correo desactivados para la organización.'))
  } catch (e) {
    snackbar.showError(tr('No se pudo cambiar la configuración.'))
  } finally {
    savingSetting.value = false
  }
}

function contactLabel(row) {
  if (row.opted_out) return { text: tr('No desea recordatorios'), color: 'grey', icon: 'mdi-bell-off-outline' }
  if (row.contact === 'none') return { text: tr('Sin forma de contacto'), color: 'error', icon: 'mdi-phone-off-outline' }
  if (row.contact === 'email') return { text: tr('Solo correo'), color: 'info', icon: 'mdi-email-outline' }
  return { text: 'WhatsApp', color: 'success', icon: 'mdi-whatsapp' }
}
</script>

<template>
  <v-dialog :model-value="modelValue" max-width="860" scrollable @update:model-value="emit('update:modelValue', $event)">
    <v-card rounded="xl">
      <v-card-title class="d-flex align-center ga-3 pa-4">
        <v-avatar color="primary-container" size="40"><v-icon icon="mdi-bell-ring-outline" /></v-avatar>
        <div class="flex-grow-1">
          <div class="text-h6">Recordatorios de citas</div>
          <div class="text-body-2 text-medium-emphasis text-capitalize">{{ panel?.date_label || '' }}</div>
        </div>
        <v-text-field
          v-model="date"
          type="date"
          label="Día"
          variant="outlined"
          density="compact"
          hide-details
          style="max-width: 180px"
          @update:model-value="load($event)"
        />
      </v-card-title>

      <v-divider />

      <v-card-text class="pa-4">
        <div v-if="loading" class="d-flex flex-column ga-2">
          <v-skeleton-loader v-for="n in 4" :key="n" type="list-item-two-line" />
        </div>

        <v-alert v-else-if="error" type="error" variant="tonal" icon="mdi-alert-circle-outline">
          No se pudieron cargar los recordatorios.
          <template #append>
            <v-btn variant="text" @click="load(date)">Reintentar</v-btn>
          </template>
        </v-alert>

        <template v-else-if="panel">
          <v-alert type="info" variant="tonal" density="compact" class="mb-4" icon="mdi-information-outline">
            Los pacientes con correo reciben el recordatorio automáticamente un día antes.
            Para los demás, usa el botón de WhatsApp: abre el chat con el mensaje listo para enviar.
          </v-alert>

          <div class="d-flex flex-wrap ga-2 mb-4">
            <v-chip size="small" variant="tonal">{{ summary.total || 0 }} citas</v-chip>
            <v-chip size="small" variant="tonal" color="success" prepend-icon="mdi-check">{{ summary.reminded || 0 }} recordadas</v-chip>
            <v-chip size="small" variant="tonal" color="success" prepend-icon="mdi-whatsapp">{{ summary.whatsapp || 0 }} con WhatsApp</v-chip>
            <v-chip v-if="summary.no_contact" size="small" variant="tonal" color="error" prepend-icon="mdi-phone-off-outline">{{ summary.no_contact }} sin forma de contacto</v-chip>
          </div>

          <div v-if="!rows.length" class="text-center py-8">
            <v-icon icon="mdi-calendar-check-outline" size="48" class="text-medium-emphasis mb-2" />
            <div class="text-body-1">No hay citas pendientes para este día.</div>
          </div>

          <v-list v-else lines="two" class="pa-0">
            <v-list-item v-for="row in rows" :key="row.id" class="px-0" rounded="lg">
              <template #prepend>
                <div class="text-subtitle-2 font-weight-bold mr-4" style="min-width: 48px">{{ row.time }}</div>
              </template>

              <v-list-item-title class="font-weight-medium">{{ row.patient_name || 'Sin nombre' }}</v-list-item-title>
              <v-list-item-subtitle>
                <v-chip size="x-small" variant="tonal" :color="contactLabel(row).color" :prepend-icon="contactLabel(row).icon" class="mr-1">
                  {{ contactLabel(row).text }}
                </v-chip>
                <v-chip v-if="row.email_sent_at" size="x-small" variant="tonal" color="info" prepend-icon="mdi-email-check-outline" class="mr-1">
                  Correo enviado {{ row.email_sent_at }}
                </v-chip>
                <v-chip v-if="row.whatsapp_reminded_at" size="x-small" variant="tonal" color="success" prepend-icon="mdi-check-all" class="mr-1">
                  WhatsApp {{ row.whatsapp_reminded_at }}
                </v-chip>
                <span v-if="row.is_legacy" class="text-caption text-medium-emphasis">Cita del sistema anterior</span>
              </v-list-item-subtitle>

              <template #append>
                <div class="d-flex align-center ga-1">
                  <v-btn
                    v-if="row.whatsapp_url"
                    size="small"
                    color="success"
                    :variant="row.whatsapp_reminded_at ? 'text' : 'tonal'"
                    prepend-icon="mdi-whatsapp"
                    :loading="busyId === row.id"
                    @click="sendWhatsapp(row)"
                  >
                    {{ row.whatsapp_reminded_at ? 'Reenviar' : 'Recordar' }}
                  </v-btn>
                  <v-btn
                    v-if="row.patient_id"
                    size="small"
                    variant="text"
                    :icon="row.opted_out ? 'mdi-bell-outline' : 'mdi-bell-off-outline'"
                    :disabled="busyId === row.id"
                    v-tooltip="row.opted_out ? 'Reactivar recordatorios a este paciente' : 'No enviar recordatorios a este paciente'"
                    @click="toggleOptOut(row)"
                  />
                </div>
              </template>
            </v-list-item>
          </v-list>
        </template>
      </v-card-text>

      <v-divider />

      <v-card-actions class="pa-4">
        <v-switch
          v-if="panel?.can_manage_org_setting"
          :model-value="panel.org_reminders_enabled"
          color="primary"
          density="compact"
          hide-details
          inset
          :loading="savingSetting"
          label="Enviar recordatorios automáticos por correo"
          @update:model-value="toggleOrgSetting"
        />
        <v-spacer />
        <v-btn variant="text" @click="emit('update:modelValue', false)">Cerrar</v-btn>
      </v-card-actions>
    </v-card>
  </v-dialog>
</template>
