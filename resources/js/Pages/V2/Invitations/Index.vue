<script setup>
import { ref } from 'vue'
import { Head, useForm, router } from '@inertiajs/vue3'
import LayoutV2 from '@/Layouts/LayoutV2.vue'
import EmptyState from '@/Components/V2/EmptyState.vue'
import { useSnackbar } from '@/composables/useSnackbar'
import { useConfirmDialog } from '@/composables/useConfirmDialog'
import { useLocale } from '@/composables/useLocale'

const { tr, trEn } = useLocale()

const props = defineProps({
  invitations: { type: Object, required: true },
  stats: { type: Object, default: () => ({}) },
  defaultMessageTemplate: { type: String, default: '' },
})

const snackbar = useSnackbar()
const { confirm } = useConfirmDialog()

const showCreateDialog = ref(false)
const showShareDialog = ref(false)
const selectedInvitation = ref(null)
const shareLoading = ref(false)

const form = useForm({
  email: '',
  phone: '',
  message: props.defaultMessageTemplate || '',
  role_assigned: 'Médico',
})

const headers = [
  { title: tr('Correo'), key: 'email' },
  { title: tr('Teléfono'), key: 'phone', width: 140 },
  { title: tr('Rol'), key: 'role_assigned', width: 120 },
  { title: trEn('estatus')('Estado'), key: 'status', width: 120 },
  { title: tr('Expira'), key: 'expires_at', width: 140 },
  { title: tr('Acciones'), key: 'actions', sortable: false, width: 180, align: 'center' },
]

const statCards = [
  { label: tr('Total Enviadas'), key: 'total', color: 'primary', icon: 'mdi-send' },
  { label: tr('Pendientes'), key: 'pending', color: 'warning', icon: 'mdi-clock-outline' },
  { label: tr('Aceptadas'), key: 'accepted', color: 'success', icon: 'mdi-check-circle' },
  { label: tr('Expiradas'), key: 'expired', color: 'error', icon: 'mdi-alert-circle' },
]

function resetForm() {
  form.reset()
  form.clearErrors()
  form.message = props.defaultMessageTemplate || ''
  form.role_assigned = 'Médico'
}

function submitInvitation() {
  form.post(route('invitations.store'), {
    onSuccess: (response) => {
      showCreateDialog.value = false
      resetForm()

      if (response.props.invitation) {
        selectedInvitation.value = response.props.invitation
        showShareDialog.value = true
      }

      snackbar.showSuccess(tr('Invitación creada con usuario y contraseña temporal.'))
    },
    onError: () => {
      snackbar.showError(tr('No se pudo crear la invitación'))
    },
  })
}

async function openShareDialog(invitation) {
  selectedInvitation.value = {
    ...invitation,
    registration_url: invitation.registration_url || route('invitations.register', invitation.token),
    login_url: invitation.login_url || route('v2.login'),
  }

  showShareDialog.value = true
  shareLoading.value = true

  try {
    const response = await fetch(route('invitations.whatsapp', invitation.id), {
      headers: {
        Accept: 'application/json',
        'X-Requested-With': 'XMLHttpRequest',
      },
    })

    if (!response.ok) throw new Error('Failed')

    const payload = await response.json()
    selectedInvitation.value = { ...selectedInvitation.value, ...payload }
  } catch {
    snackbar.showWarning(tr('No se pudo refrescar el enlace de WhatsApp.'))
  } finally {
    shareLoading.value = false
  }
}

async function cancelInvitation(invitation) {
  const confirmed = await confirm({
    title: tr('Cancelar invitación'),
    message: tr`¿Cancelar la invitación para ${invitation.email}?`,
    confirmText: tr('Sí, cancelar'),
    confirmColor: 'error',
  })

  if (confirmed) {
    router.delete(route('invitations.cancel', invitation.id), {
      preserveScroll: true,
      onSuccess: () => snackbar.showSuccess(tr('Invitación cancelada')),
    })
  }
}

function resendInvitation(invitation) {
  router.post(route('invitations.resend', invitation.id), {}, {
    preserveScroll: true,
    onSuccess: (response) => {
      if (response.props.invitation) {
        selectedInvitation.value = response.props.invitation
        showShareDialog.value = true
      }
      snackbar.showSuccess(tr('Invitación renovada con nueva contraseña temporal.'))
    },
  })
}

function formatDate(dateString) {
  if (!dateString) return '—'
  return new Date(dateString).toLocaleDateString('es-MX', { year: 'numeric', month: 'short', day: 'numeric' })
}

function getStatusColor(status) {
  const colors = { pending: 'warning', accepted: 'success', expired: 'error', cancelled: 'default' }
  return colors[status] || 'default'
}

function getStatusLabel(status) {
  const labels = { pending: tr('Pendiente'), accepted: tr('Aceptada'), expired: tr('Expirada'), cancelled: tr('Cancelada') }
  return labels[status] || status
}

async function copyToClipboard(text) {
  if (!text) return
  try {
    await navigator.clipboard.writeText(text)
    snackbar.showInfo(tr('Copiado al portapapeles'))
  } catch {
    snackbar.showWarning(tr('No se pudo copiar. Copia manualmente.'))
  }
}

function openWhatsApp(invitation) {
  const url = invitation?.whatsapp_url_with_phone || invitation?.whatsapp_url
  if (!url) {
    snackbar.showWarning(tr('Primero genera o refresca el enlace de WhatsApp.'))
    return
  }
  window.open(url, '_blank', 'noopener,noreferrer')
}
</script>

<template>
  <LayoutV2>
    <Head title="Invitaciones" />
    <template #title>Invitaciones</template>

    <!-- Stats Cards -->
    <v-row class="mb-6">
      <v-col v-for="card in statCards" :key="card.key" cols="6" md="3">
        <v-card rounded="xl" elevation="0" border>
          <v-card-text class="text-center py-4">
            <v-icon :icon="card.icon" :color="card.color" size="28" class="mb-2" />
            <div class="text-h4 font-weight-bold" :class="`text-${card.color}`">
              {{ stats[card.key] || 0 }}
            </div>
            <div class="text-caption text-medium-emphasis">{{ card.label }}</div>
          </v-card-text>
        </v-card>
      </v-col>
    </v-row>

    <!-- Invitations Table -->
    <v-card rounded="xl" elevation="0" border>
      <v-card-title class="d-flex align-center ga-3 pa-4">
        <v-icon icon="mdi-email-send" color="primary" />
        <span class="text-h6">Mis Invitaciones</span>
        <v-spacer />
        <v-btn
          color="primary"
          variant="flat"
          prepend-icon="mdi-plus"
          rounded="lg"
          @click="showCreateDialog = true"
        >
          Nueva Invitación
        </v-btn>
      </v-card-title>

      <v-divider />

      <v-card-text class="pa-4">
        <EmptyState
          v-if="!invitations.data?.length"
          icon="mdi-email-off"
          title="No hay invitaciones"
          subtitle="Invita a médicos a unirse a tu organización"
        />

        <v-data-table-server
          v-else
          :headers="headers"
          :items="invitations.data"
          :items-length="invitations.total"
          :items-per-page="invitations.per_page"
          :page="invitations.current_page"
          hover
        >
          <template #item.phone="{ item }">
            <span v-if="item.phone">{{ item.phone }}</span>
            <span v-else class="text-medium-emphasis">—</span>
          </template>

          <template #item.role_assigned="{ item }">
            <v-chip size="small" variant="tonal" color="info">{{ item.role_assigned }}</v-chip>
          </template>

          <template #item.status="{ item }">
            <v-chip
              :color="getStatusColor(item.status)"
              size="small"
              variant="tonal"
            >
              {{ getStatusLabel(item.status) }}
            </v-chip>
          </template>

          <template #item.expires_at="{ item }">
            {{ formatDate(item.expires_at) }}
          </template>

          <template #item.actions="{ item }">
            <div class="d-flex justify-center ga-1">
              <v-btn
                v-if="item.status === 'pending'"
                icon="mdi-whatsapp"
                variant="text"
                size="small"
                color="success"
                @click="openShareDialog(item)"
              />
              <v-btn
                v-if="['pending', 'expired', 'cancelled'].includes(item.status)"
                icon="mdi-refresh"
                variant="text"
                size="small"
                @click="resendInvitation(item)"
              />
              <v-btn
                v-if="item.status === 'pending'"
                icon="mdi-close"
                variant="text"
                size="small"
                color="error"
                @click="cancelInvitation(item)"
              />
            </div>
          </template>
        </v-data-table-server>
      </v-card-text>
    </v-card>

    <!-- Create Dialog -->
    <v-dialog v-model="showCreateDialog" max-width="560" persistent>
      <v-card rounded="xl">
        <v-card-title class="text-h6 pa-4">Nueva Invitación de Médico</v-card-title>
        <v-divider />

        <v-card-text class="pa-4">
          <v-form @submit.prevent="submitInvitation">
            <div class="d-flex flex-column ga-4">
              <v-text-field
                v-model="form.email"
                label="Correo Electrónico *"
                type="email"
                placeholder="doctor@ejemplo.com"
                variant="outlined"
                hint="Se usará como usuario para iniciar sesión."
                persistent-hint
                :error-messages="form.errors.email"
              />

              <v-text-field
                v-model="form.phone"
                label="Teléfono (WhatsApp)"
                placeholder="521234567890"
                variant="outlined"
                hint="Opcional. 10 dígitos = se asumirá México (+52)."
                persistent-hint
                :error-messages="form.errors.phone"
              />

              <v-textarea
                v-model="form.message"
                label="Mensaje para WhatsApp"
                variant="outlined"
                rows="5"
                :error-messages="form.errors.message"
              >
                <template #append-inner>
                  <v-btn
                    icon="mdi-restore"
                    variant="text"
                    size="x-small"
                    @click="form.message = props.defaultMessageTemplate || ''"
                  />
                </template>
              </v-textarea>
            </div>
          </v-form>
        </v-card-text>

        <v-divider />
        <v-card-actions class="pa-4">
          <v-spacer />
          <v-btn variant="text" @click="showCreateDialog = false">Cancelar</v-btn>
          <v-btn
            color="primary"
            variant="flat"
            :loading="form.processing"
            @click="submitInvitation"
          >
            Crear Invitación
          </v-btn>
        </v-card-actions>
      </v-card>
    </v-dialog>

    <!-- Share Dialog -->
    <v-dialog v-model="showShareDialog" max-width="620" persistent>
      <v-card v-if="selectedInvitation" rounded="xl">
        <v-card-title class="text-h6 pa-4">Compartir Invitación</v-card-title>
        <v-divider />

        <v-card-text class="pa-4">
          <v-alert type="success" variant="tonal" class="mb-4">
            <div class="font-weight-medium">Invitación lista para enviar</div>
            <div class="text-body-2">Comparte estas credenciales con el médico invitado.</div>
          </v-alert>

          <v-row dense class="mb-3">
            <v-col cols="12" md="6">
              <v-text-field
                :model-value="selectedInvitation.email"
                label="Usuario"
                variant="outlined"
                readonly
                density="compact"
              >
                <template #append-inner>
                  <v-btn icon="mdi-content-copy" variant="text" size="x-small" @click="copyToClipboard(selectedInvitation.email)" />
                </template>
              </v-text-field>
            </v-col>
            <v-col cols="12" md="6">
              <v-text-field
                :model-value="selectedInvitation.temporary_password"
                label="Contraseña Temporal"
                variant="outlined"
                readonly
                density="compact"
              >
                <template #append-inner>
                  <v-btn icon="mdi-content-copy" variant="text" size="x-small" @click="copyToClipboard(selectedInvitation.temporary_password)" />
                </template>
              </v-text-field>
            </v-col>
          </v-row>

          <v-text-field
            :model-value="selectedInvitation.login_url"
            label="URL de Login"
            variant="outlined"
            readonly
            density="compact"
            class="mb-3"
          >
            <template #append-inner>
              <v-btn icon="mdi-content-copy" variant="text" size="x-small" @click="copyToClipboard(selectedInvitation.login_url)" />
            </template>
          </v-text-field>

          <v-text-field
            :model-value="selectedInvitation.registration_url"
            label="URL de Invitación (alternativa)"
            variant="outlined"
            readonly
            density="compact"
            class="mb-3"
          >
            <template #append-inner>
              <v-btn icon="mdi-content-copy" variant="text" size="x-small" @click="copyToClipboard(selectedInvitation.registration_url)" />
            </template>
          </v-text-field>

          <v-textarea
            :model-value="selectedInvitation.share_message || selectedInvitation.message"
            label="Mensaje generado"
            variant="outlined"
            rows="5"
            readonly
          />

          <div class="d-flex flex-column ga-2 mt-4">
            <v-btn
              color="success"
              variant="flat"
              prepend-icon="mdi-whatsapp"
              block
              :loading="shareLoading"
              @click="openWhatsApp(selectedInvitation)"
            >
              Abrir WhatsApp con Mensaje
            </v-btn>
            <v-btn
              variant="outlined"
              prepend-icon="mdi-content-copy"
              block
              @click="copyToClipboard(selectedInvitation.share_message || selectedInvitation.message)"
            >
              Copiar Mensaje
            </v-btn>
          </div>
        </v-card-text>

        <v-divider />
        <v-card-actions class="pa-4">
          <v-spacer />
          <v-btn variant="text" @click="showShareDialog = false">Cerrar</v-btn>
        </v-card-actions>
      </v-card>
    </v-dialog>
  </LayoutV2>
</template>
