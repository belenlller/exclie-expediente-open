<script setup>
import { ref, computed, watch } from 'vue'
import axios from 'axios'
import { router } from '@inertiajs/vue3'
import { useSnackbar } from '@/composables/useSnackbar'
import { useConfirmDialog } from '@/composables/useConfirmDialog'
import { useLocale } from '@/composables/useLocale'

const { tr } = useLocale()

const props = defineProps({
  modelValue: { type: Boolean, default: false },
  userId: { type: [Number, null], default: null },
})

const emit = defineEmits(['update:modelValue', 'refresh'])

const snackbar = useSnackbar()
const { confirm } = useConfirmDialog()

const loading = ref(false)
const detail = ref(null)
const error = ref(null)
const tab = ref('resumen')

const tempPasswordDialog = ref({ open: false, password: '', userName: '' })

const adjustDialog = ref({
  open: false,
  amount: null,
  reason: '',
  submitting: false,
  errors: {},
})

const presetAmounts = [50, 100, 500, 1000, -50, -100]

async function fetchDetail() {
  if (!props.userId) return
  loading.value = true
  error.value = null
  detail.value = null
  try {
    const { data } = await axios.get(`/admin/users/${props.userId}/details`, {
      headers: { 'X-Requested-With': 'XMLHttpRequest' },
    })
    detail.value = data
  } catch (e) {
    error.value = e?.response?.data?.message || tr('No se pudo cargar el detalle del usuario.')
  } finally {
    loading.value = false
  }
}

watch(() => [props.modelValue, props.userId], ([open, id]) => {
  if (open && id) {
    tab.value = 'resumen'
    fetchDetail()
  }
})

function close() {
  emit('update:modelValue', false)
}

function getInitials(name) {
  if (!name) return '?'
  const parts = name.trim().split(/\s+/).filter(Boolean)
  if (parts.length === 0) return '?'
  if (parts.length === 1) return parts[0].slice(0, 2).toUpperCase()
  return (parts[0][0] + parts[1][0]).toUpperCase()
}

function getRoleColor(roleName) {
  const colors = {
    'Super Admin': 'error',
    'Médico': 'success',
    'Asistente': 'info',
    'Enfermería': 'info',
    'Paciente': 'warning',
    'Administrador': 'primary',
  }
  return colors[roleName] || 'grey'
}

function formatDateTime(iso) {
  if (!iso) return '—'
  return new Date(iso).toLocaleString('es-MX', {
    day: '2-digit', month: 'short', year: 'numeric', hour: '2-digit', minute: '2-digit',
  })
}

function formatDate(iso) {
  if (!iso) return '—'
  return new Date(iso).toLocaleDateString('es-MX', {
    day: '2-digit', month: 'short', year: 'numeric',
  })
}

function loginStatusColor(status) {
  if (status === 'success') return 'success'
  if (status === 'failed') return 'error'
  if (status === 'logout') return 'grey'
  return 'default'
}

function loginStatusLabel(status) {
  if (status === 'success') return tr('Login')
  if (status === 'failed') return tr('Fallido')
  if (status === 'logout') return tr('Logout')
  return status
}

function deviceIcon(deviceType) {
  if (deviceType === 'mobile') return 'mdi-cellphone'
  if (deviceType === 'tablet') return 'mdi-tablet'
  return 'mdi-monitor'
}

function browserFromUA(ua) {
  if (!ua) return tr('Desconocido')
  if (/Edg\//.test(ua)) return 'Edge'
  if (/Chrome\//.test(ua) && !/Edg\//.test(ua)) return 'Chrome'
  if (/Firefox\//.test(ua)) return 'Firefox'
  if (/Safari\//.test(ua) && !/Chrome\//.test(ua)) return 'Safari'
  return tr('Navegador')
}

const isMedico = computed(() => {
  return detail.value?.user?.roles?.some(r => ['Médico', 'Medico'].includes(r.name)) || !!detail.value?.doctor
})

const isPaciente = computed(() => detail.value?.user?.roles?.some(r => r.name === 'Paciente'))

const isCurrentUserSelf = computed(() => {
  return detail.value?.user?.id === window.Inertia?.page?.props?.auth?.user?.id
})

async function doImpersonate() {
  if (!detail.value) return
  const confirmed = await confirm({
    title: tr`Impersonar a ${detail.value.user.name}`,
    message: tr('Vas a iniciar sesión como este usuario. Verás Exclie como él lo ve. Esta acción queda registrada.'),
    confirmText: tr('Impersonar'),
    confirmColor: 'warning',
  })
  if (!confirmed) return

  router.post(`/admin/users/${detail.value.user.id}/impersonate`, {}, {
    onError: (errs) => {
      const first = Object.values(errs || {})[0]
      snackbar.showError(first || tr('No se pudo impersonar.'))
    },
  })
}

async function doResetPassword() {
  if (!detail.value) return
  const confirmed = await confirm({
    title: tr`Resetear contraseña de ${detail.value.user.name}`,
    message: tr('Se generará una contraseña temporal aleatoria. La verás una sola vez — guárdala y compártela al usuario por canal seguro.'),
    confirmText: tr('Generar nueva'),
    confirmColor: 'primary',
  })
  if (!confirmed) return

  try {
    const { data } = await axios.post(`/admin/users/${detail.value.user.id}/reset-password`)
    tempPasswordDialog.value = {
      open: true,
      password: data.temporary_password,
      userName: detail.value.user.name,
    }
  } catch (e) {
    snackbar.showError(e?.response?.data?.error || tr('No se pudo resetear la contraseña.'))
  }
}

async function doForceLogout() {
  if (!detail.value) return
  const confirmed = await confirm({
    title: tr`Cerrar todas las sesiones de ${detail.value.user.name}`,
    message: tr('Se invalidarán todas sus sesiones activas. Tendrá que volver a iniciar sesión.'),
    confirmText: tr('Cerrar sesiones'),
    confirmColor: 'error',
  })
  if (!confirmed) return

  try {
    const { data } = await axios.post(`/admin/users/${detail.value.user.id}/force-logout`)
    snackbar.showSuccess(data.message)
  } catch (e) {
    snackbar.showError(e?.response?.data?.error || tr('No se pudieron cerrar las sesiones.'))
  }
}

function copyToClipboard(text, label = tr('Copiado')) {
  navigator.clipboard.writeText(text).then(
    () => snackbar.showSuccess(label),
    () => snackbar.showError(tr('No se pudo copiar.')),
  )
}

function openAdjustDialog() {
  adjustDialog.value = { open: true, amount: null, reason: '', submitting: false, errors: {} }
}

function applyPreset(amount) {
  adjustDialog.value.amount = amount
}

async function submitAdjust() {
  if (!detail.value) return
  adjustDialog.value.errors = {}

  const amount = Number(adjustDialog.value.amount)
  if (!amount || isNaN(amount)) {
    adjustDialog.value.errors.amount = tr('Ingresa un monto distinto de cero.')
    return
  }
  if (!adjustDialog.value.reason?.trim()) {
    adjustDialog.value.errors.reason = tr('Especifica un motivo.')
    return
  }

  adjustDialog.value.submitting = true
  try {
    const { data } = await axios.post(
      `/admin/users/${detail.value.user.id}/adjust-credits`,
      {
        amount,
        reason: adjustDialog.value.reason.trim(),
      },
    )
    snackbar.showSuccess(data.message)
    adjustDialog.value.open = false
    await fetchDetail()
  } catch (e) {
    if (e?.response?.status === 422) {
      adjustDialog.value.errors = e.response.data?.errors || {}
    } else {
      snackbar.showError(e?.response?.data?.message || tr('No se pudo ajustar el saldo.'))
    }
  } finally {
    adjustDialog.value.submitting = false
  }
}

function transactionColor(type) {
  if (type === 'recharge') return 'success'
  if (type === 'bonus') return 'primary'
  if (type === 'adjustment') return 'warning'
  if (type === 'refund') return 'info'
  return 'grey'
}

function transactionLabel(type) {
  if (type === 'recharge') return tr('Recarga')
  if (type === 'bonus') return tr('Bono')
  if (type === 'adjustment') return tr('Ajuste')
  if (type === 'refund') return tr('Reembolso')
  return type
}
</script>

<template>
  <v-navigation-drawer
    :model-value="modelValue"
    @update:model-value="(v) => emit('update:modelValue', v)"
    location="right"
    width="560"
    temporary
    floating
    scrim
  >
    <div v-if="loading" class="d-flex justify-center align-center" style="height: 100vh;">
      <v-progress-circular indeterminate color="primary" size="48" />
    </div>

    <v-alert
      v-else-if="error"
      type="error"
      class="ma-4"
      :text="error"
    />

    <div v-else-if="detail" class="d-flex flex-column" style="height: 100vh;">
      <!-- Header con avatar y datos básicos -->
      <div class="pa-4 pb-3" style="background: rgb(var(--v-theme-surface-variant), 0.4);">
        <div class="d-flex justify-space-between align-start mb-2">
          <v-btn icon="mdi-close" variant="text" size="small" @click="close" />
        </div>

        <div class="d-flex align-center ga-3">
          <v-badge
            :icon="detail.user.google_id ? 'mdi-google' : 'mdi-email-outline'"
            :color="detail.user.google_id ? 'red-lighten-1' : 'grey-darken-1'"
            offset-x="8"
            offset-y="8"
            location="bottom end"
            bordered
          >
            <v-avatar :color="getRoleColor(detail.user.roles?.[0]?.name)" size="64">
              <span class="text-h5 font-weight-bold text-white">{{ getInitials(detail.user.name) }}</span>
            </v-avatar>
          </v-badge>

          <div class="flex-grow-1" style="min-width: 0;">
            <div class="text-h6 font-weight-bold">{{ detail.user.name }}</div>
            <div class="text-body-2 text-medium-emphasis d-flex align-center ga-1">
              {{ detail.user.email }}
              <v-btn
                icon="mdi-content-copy"
                variant="text"
                size="x-small"
                @click="copyToClipboard(detail.user.email, tr('Email copiado'))"
              />
            </div>
            <div class="d-flex ga-1 mt-1 flex-wrap">
              <v-chip
                v-for="role in detail.user.roles"
                :key="role.id"
                :color="getRoleColor(role.name)"
                size="x-small"
                variant="tonal"
              >
                {{ role.name }}
              </v-chip>
              <v-chip
                :color="detail.user.is_active ? 'success' : 'error'"
                size="x-small"
                variant="tonal"
              >
                {{ detail.user.is_active ? 'Activo' : 'Inactivo' }}
              </v-chip>
            </div>
          </div>
        </div>

        <!-- Botones de contacto rápido -->
        <div class="d-flex ga-2 mt-3 flex-wrap">
          <v-btn
            v-if="detail.activity_metrics?.whatsapp_url"
            :href="detail.activity_metrics.whatsapp_url"
            target="_blank"
            color="success"
            variant="tonal"
            size="small"
            prepend-icon="mdi-whatsapp"
          >
            WhatsApp
          </v-btn>
          <v-btn
            :href="`mailto:${detail.user.email}`"
            color="primary"
            variant="tonal"
            size="small"
            prepend-icon="mdi-email-outline"
          >
            Email
          </v-btn>
          <v-btn
            v-if="detail.user.mobile_phone"
            :href="`tel:${detail.user.mobile_phone}`"
            color="primary"
            variant="tonal"
            size="small"
            prepend-icon="mdi-phone"
          >
            {{ detail.user.mobile_phone }}
          </v-btn>
        </div>
      </div>

      <v-divider />

      <!-- Tabs -->
      <v-tabs v-model="tab" color="primary" density="comfortable" align-tabs="start" show-arrows>
        <v-tab value="resumen" prepend-icon="mdi-view-dashboard-outline">Resumen</v-tab>
        <v-tab value="actividad" prepend-icon="mdi-history" v-contexto:bitacora>Actividad</v-tab>
        <v-tab v-if="isMedico" value="profesional" prepend-icon="mdi-stethoscope">Profesional</v-tab>
        <v-tab value="suscripcion" prepend-icon="mdi-credit-card-outline">Cuenta</v-tab>
        <v-tab value="acciones" prepend-icon="mdi-cog-outline">Acciones</v-tab>
      </v-tabs>

      <v-divider />

      <div class="flex-grow-1 overflow-y-auto pa-4">
        <v-window v-model="tab">

          <!-- TAB: RESUMEN -->
          <v-window-item value="resumen">
            <div class="d-flex flex-column ga-3">

              <!-- KPI cards -->
              <v-row dense>
                <v-col cols="6">
                  <v-card variant="tonal" color="primary" class="pa-3">
                    <div class="text-caption text-medium-emphasis">Último login</div>
                    <div class="text-h6 font-weight-bold">
                      {{ detail.activity_metrics?.last_login_human || 'Nunca' }}
                    </div>
                    <div class="text-caption text-medium-emphasis">
                      {{ formatDateTime(detail.activity_metrics?.last_login_at) }}
                    </div>
                  </v-card>
                </v-col>
                <v-col cols="6">
                  <v-card variant="tonal" color="success" class="pa-3">
                    <div class="text-caption text-medium-emphasis">Logins 30d</div>
                    <div class="text-h4 font-weight-bold">{{ detail.activity_metrics?.logins_30d ?? 0 }}</div>
                    <div class="text-caption text-medium-emphasis">
                      {{ detail.activity_metrics?.active_days_30d ?? 0 }} / 30 días activos
                    </div>
                  </v-card>
                </v-col>
                <v-col cols="6">
                  <v-card variant="tonal" color="info" class="pa-3">
                    <div class="text-caption text-medium-emphasis">Consultas totales</div>
                    <div class="text-h4 font-weight-bold">{{ detail.activity_metrics?.total_consultations ?? 0 }}</div>
                    <div class="text-caption text-medium-emphasis">
                      {{ detail.activity_metrics?.consultations_30d ?? 0 }} en últimos 30d
                    </div>
                  </v-card>
                </v-col>
                <v-col cols="6">
                  <v-card variant="tonal" color="warning" class="pa-3">
                    <div class="text-caption text-medium-emphasis">Pacientes</div>
                    <div class="text-h4 font-weight-bold">{{ detail.activity_metrics?.patients_count ?? 0 }}</div>
                    <div class="text-caption text-medium-emphasis">
                      creados por este usuario
                    </div>
                  </v-card>
                </v-col>
                <v-col cols="12">
                  <v-card
                    variant="tonal"
                    :color="detail.ai_wallet ? (detail.ai_wallet.balance > 100 ? 'success' : detail.ai_wallet.balance > 0 ? 'warning' : 'error') : 'grey'"
                    class="pa-3"
                  >
                    <div class="d-flex align-center justify-space-between">
                      <div>
                        <div class="text-caption text-medium-emphasis d-flex align-center ga-1">
                          <v-icon size="small">mdi-creation</v-icon>
                          Créditos Exclie
                        </div>
                        <div v-if="detail.ai_wallet" class="d-flex align-baseline ga-2">
                          <div class="text-h3 font-weight-bold">
                            {{ Math.round(detail.ai_wallet.balance) }}
                          </div>
                          <div class="text-body-2 text-medium-emphasis">créditos disponibles</div>
                        </div>
                        <div v-else class="d-flex align-baseline ga-2">
                          <div class="text-h5 font-weight-medium">Sin wallet</div>
                          <div class="text-caption text-medium-emphasis">aún no activado</div>
                        </div>
                        <div v-if="detail.ai_wallet" class="text-caption text-medium-emphasis mt-1">
                          Grace limit: {{ Math.round(detail.ai_wallet.grace_limit) }} · puede ir hasta este monto en negativo
                        </div>
                      </div>
                      <v-btn
                        :color="detail.ai_wallet ? 'primary' : 'success'"
                        variant="flat"
                        size="small"
                        :prepend-icon="detail.ai_wallet ? 'mdi-cash-edit' : 'mdi-plus'"
                        @click="openAdjustDialog"
                      >
                        {{ detail.ai_wallet ? 'Ajustar' : 'Crear wallet' }}
                      </v-btn>
                    </div>
                  </v-card>
                </v-col>
              </v-row>

              <!-- Datos básicos -->
              <v-card variant="outlined" class="pa-3">
                <div class="text-overline text-medium-emphasis mb-2">Datos básicos</div>
                <v-row dense>
                  <v-col cols="12" sm="6">
                    <div class="text-caption">Registrado</div>
                    <div class="text-body-2">{{ formatDate(detail.user.created_at) }}</div>
                  </v-col>
                  <v-col cols="12" sm="6">
                    <div class="text-caption">Primera consulta</div>
                    <div class="text-body-2">{{ detail.activity_metrics?.first_consultation_formatted || 'Sin activar' }}</div>
                  </v-col>
                  <v-col v-if="detail.user.rfc" cols="12" sm="6">
                    <div class="text-caption">RFC</div>
                    <div class="text-body-2">{{ detail.user.rfc }}</div>
                  </v-col>
                  <v-col v-if="detail.user.consultory_address" cols="12">
                    <div class="text-caption">Consultorio</div>
                    <div class="text-body-2">{{ detail.user.consultory_address }}</div>
                  </v-col>
                </v-row>
              </v-card>

              <!-- Organizaciones -->
              <v-card v-if="detail.organizations?.length" variant="outlined" class="pa-3">
                <div class="text-overline text-medium-emphasis mb-2">Organizaciones ({{ detail.organizations.length }})</div>
                <div class="d-flex flex-wrap ga-2">
                  <v-chip
                    v-for="org in detail.organizations"
                    :key="org.id"
                    :color="org.is_current ? 'primary' : 'default'"
                    :variant="org.is_current ? 'flat' : 'tonal'"
                    size="small"
                    :prepend-icon="org.is_current ? 'mdi-star' : 'mdi-domain'"
                  >
                    {{ org.name }}
                  </v-chip>
                </div>
              </v-card>

              <!-- Asignado a (para asistentes) -->
              <v-card v-if="detail.assigned_doctor" variant="outlined" class="pa-3">
                <div class="text-overline text-medium-emphasis mb-2">Asignado a</div>
                <div class="d-flex align-center ga-2">
                  <v-icon color="primary">mdi-account-tie</v-icon>
                  <div>
                    <div class="font-weight-medium">{{ detail.assigned_doctor.name }}</div>
                    <div class="text-caption text-medium-emphasis">{{ detail.assigned_doctor.email }}</div>
                  </div>
                </div>
              </v-card>

              <!-- Customización -->
              <v-card v-if="detail.customization && (detail.customization.hidden_modules?.length || Object.keys(detail.customization.ux_overrides || {}).length)" variant="outlined" class="pa-3">
                <div class="text-overline text-medium-emphasis mb-2">Personalización</div>
                <div v-if="detail.customization.hidden_modules?.length" class="mb-2">
                  <div class="text-caption mb-1">Módulos ocultos:</div>
                  <div class="d-flex flex-wrap ga-1">
                    <v-chip v-for="m in detail.customization.hidden_modules" :key="m" size="x-small" color="warning" variant="tonal">{{ m }}</v-chip>
                  </div>
                </div>
              </v-card>
            </div>
          </v-window-item>

          <!-- TAB: ACTIVIDAD -->
          <v-window-item value="actividad">
            <div class="text-overline text-medium-emphasis mb-2">Historial de inicios de sesión (últimos 20)</div>
            <v-empty-state
              v-if="!detail.login_logs?.length"
              icon="mdi-history"
              title="Sin actividad"
              text="Aún no se han registrado eventos de sesión."
            />
            <v-table v-else density="compact">
              <thead>
                <tr>
                  <th>Evento</th>
                  <th>Cuándo</th>
                  <th>IP</th>
                  <th>Dispositivo</th>
                </tr>
              </thead>
              <tbody>
                <tr v-for="log in detail.login_logs" :key="log.id">
                  <td>
                    <v-chip :color="loginStatusColor(log.status)" size="x-small" variant="tonal">
                      {{ loginStatusLabel(log.status) }}
                    </v-chip>
                  </td>
                  <td class="text-body-2">{{ formatDateTime(log.occurred_at) }}</td>
                  <td class="text-caption">
                    <code>{{ log.ip_address || '—' }}</code>
                  </td>
                  <td>
                    <div class="d-flex align-center ga-1">
                      <v-icon :icon="deviceIcon(log.device_type)" size="small" />
                      <span class="text-caption">{{ browserFromUA(log.user_agent) }}</span>
                    </div>
                  </td>
                </tr>
              </tbody>
            </v-table>
          </v-window-item>

          <!-- TAB: PROFESIONAL -->
          <v-window-item v-if="isMedico" value="profesional">
            <div class="d-flex flex-column ga-3">
              <v-card variant="outlined" class="pa-3">
                <div class="text-overline text-medium-emphasis mb-2">Credenciales</div>
                <v-row dense>
                  <v-col cols="12" sm="6">
                    <div class="text-caption">Cédula profesional</div>
                    <div class="text-body-2 font-weight-medium">
                      {{ detail.doctor?.professional_license || detail.user.professional_license || '—' }}
                    </div>
                  </v-col>
                  <v-col cols="12" sm="6">
                    <div class="text-caption">Especialidad</div>
                    <div class="text-body-2 font-weight-medium">
                      {{ detail.doctor?.specialty || detail.user.specialty || '—' }}
                    </div>
                  </v-col>
                  <v-col cols="12">
                    <div class="text-caption">Institución</div>
                    <div class="text-body-2">{{ detail.doctor?.institution || detail.user.institution || '—' }}</div>
                  </v-col>
                </v-row>
              </v-card>

              <!-- Pacientes -->
              <v-card variant="outlined" class="pa-3">
                <div class="text-overline text-medium-emphasis mb-2">Pacientes</div>
                <v-row dense>
                  <v-col cols="4">
                    <div class="text-caption">Titular (owner)</div>
                    <div class="text-h6 font-weight-bold text-primary">{{ detail.patient_counts?.owned ?? 0 }}</div>
                  </v-col>
                  <v-col cols="4">
                    <div class="text-caption">Como invitado</div>
                    <div class="text-h6 font-weight-bold">{{ detail.patient_counts?.guest ?? 0 }}</div>
                  </v-col>
                  <v-col cols="4">
                    <div class="text-caption">Creados por él</div>
                    <div class="text-h6 font-weight-bold">{{ detail.patient_counts?.created ?? 0 }}</div>
                  </v-col>
                </v-row>
              </v-card>

              <!-- Equipo -->
              <v-card v-if="detail.team_members?.length" variant="outlined" class="pa-3">
                <div class="text-overline text-medium-emphasis mb-2">
                  Miembros de su equipo ({{ detail.team_members.length }})
                </div>
                <v-list density="compact">
                  <v-list-item v-for="m in detail.team_members" :key="m.id">
                    <template #prepend>
                      <v-avatar color="info" size="32">
                        <span class="text-caption font-weight-bold text-white">{{ getInitials(m.name) }}</span>
                      </v-avatar>
                    </template>
                    <v-list-item-title>{{ m.name }}</v-list-item-title>
                    <v-list-item-subtitle>{{ m.email }}</v-list-item-subtitle>
                  </v-list-item>
                </v-list>
              </v-card>

              <v-card v-if="detail.team_principals?.length" variant="outlined" class="pa-3">
                <div class="text-overline text-medium-emphasis mb-2">
                  Médicos titulares para los que trabaja
                </div>
                <v-list density="compact">
                  <v-list-item v-for="p in detail.team_principals" :key="p.id">
                    <template #prepend>
                      <v-avatar color="primary" size="32">
                        <span class="text-caption font-weight-bold text-white">{{ getInitials(p.name) }}</span>
                      </v-avatar>
                    </template>
                    <v-list-item-title>{{ p.name }}</v-list-item-title>
                    <v-list-item-subtitle>{{ p.email }}</v-list-item-subtitle>
                  </v-list-item>
                </v-list>
              </v-card>
            </div>
          </v-window-item>

          <!-- TAB: SUSCRIPCIÓN & CRÉDITOS -->
          <v-window-item value="suscripcion">
            <div class="d-flex flex-column ga-3">
              <!-- Suscripción Stripe -->
              <v-card variant="outlined" class="pa-3">
                <div class="text-overline text-medium-emphasis mb-2">Suscripción</div>
                <v-empty-state
                  v-if="!detail.subscription"
                  icon="mdi-credit-card-off-outline"
                  title="Sin suscripción"
                  text="Este usuario no tiene una suscripción Stripe activa."
                />
                <div v-else>
                  <v-row dense>
                    <v-col cols="6">
                      <div class="text-caption" v-contexto:estatus>Estado</div>
                      <v-chip
                        :color="detail.subscription.stripe_status === 'active' ? 'success' : 'warning'"
                        size="small"
                        variant="tonal"
                      >
                        {{ detail.subscription.stripe_status }}
                      </v-chip>
                    </v-col>
                    <v-col cols="6">
                      <div class="text-caption">Plan</div>
                      <div class="text-body-2 font-weight-medium">{{ detail.subscription.type || '—' }}</div>
                    </v-col>
                    <v-col cols="12" sm="6">
                      <div class="text-caption" v-contexto:horario>Inicio</div>
                      <div class="text-body-2">{{ formatDate(detail.subscription.created_at) }}</div>
                    </v-col>
                    <v-col cols="12" sm="6">
                      <div class="text-caption">Termina</div>
                      <div class="text-body-2">{{ formatDate(detail.subscription.ends_at) }}</div>
                    </v-col>
                  </v-row>
                </div>
              </v-card>

              <!-- Wallet IA -->
              <v-card variant="outlined" class="pa-3">
                <div class="d-flex justify-space-between align-center mb-2">
                  <div class="text-overline text-medium-emphasis">Wallet de Créditos Exclie</div>
                  <v-icon color="primary">mdi-creation</v-icon>
                </div>
                <div v-if="!detail.ai_wallet" class="d-flex flex-column align-center ga-2 pa-2">
                  <v-empty-state
                    icon="mdi-wallet-outline"
                    title="Sin wallet"
                    text="Este usuario aún no tiene una wallet creada. Al ajustar el saldo se creará automáticamente."
                  />
                  <v-btn color="primary" variant="flat" prepend-icon="mdi-plus" @click="openAdjustDialog">
                    Crear wallet y ajustar
                  </v-btn>
                </div>
                <div v-else>
                  <v-row dense>
                    <v-col cols="6">
                      <div class="text-caption">Saldo actual</div>
                      <div class="text-h5 font-weight-bold" :class="detail.ai_wallet.balance >= 0 ? 'text-primary' : 'text-error'">
                        {{ Math.round(detail.ai_wallet.balance) }} créditos
                      </div>
                    </v-col>
                    <v-col cols="6">
                      <div class="text-caption">Grace limit</div>
                      <div class="text-body-1">{{ Math.round(detail.ai_wallet.grace_limit) }} créditos</div>
                    </v-col>
                  </v-row>
                  <div class="d-flex justify-end mt-2">
                    <v-btn
                      color="primary"
                      variant="tonal"
                      size="small"
                      prepend-icon="mdi-cash-edit"
                      @click="openAdjustDialog"
                    >
                      Ajustar saldo
                    </v-btn>
                  </div>
                </div>
              </v-card>

              <!-- Historial de movimientos manuales -->
              <v-card v-if="detail.ai_recent_transactions?.length" variant="outlined" class="pa-3">
                <div class="text-overline text-medium-emphasis mb-2">
                  Movimientos del wallet (últimos 10)
                </div>
                <v-table density="compact">
                  <thead>
                    <tr>
                      <th>Tipo</th>
                      <th class="text-right">Monto</th>
                      <th class="text-right">Saldo después</th>
                      <th>Descripción</th>
                      <th>Cuándo</th>
                    </tr>
                  </thead>
                  <tbody>
                    <tr v-for="tx in detail.ai_recent_transactions" :key="tx.id">
                      <td>
                        <v-chip :color="transactionColor(tx.type)" size="x-small" variant="tonal">
                          {{ transactionLabel(tx.type) }}
                        </v-chip>
                      </td>
                      <td class="text-right font-weight-medium" :class="tx.amount >= 0 ? 'text-success' : 'text-error'">
                        {{ tx.amount >= 0 ? '+' : '' }}{{ Math.round(tx.amount) }}
                      </td>
                      <td class="text-right text-caption">{{ Math.round(tx.balance_after) }}</td>
                      <td class="text-caption" style="max-width: 220px; overflow: hidden; text-overflow: ellipsis; white-space: nowrap;" :title="tx.description">
                        {{ tx.description }}
                      </td>
                      <td class="text-caption">{{ formatDateTime(tx.created_at) }}</td>
                    </tr>
                  </tbody>
                </v-table>
              </v-card>

              <!-- Últimos usos de IA -->
              <v-card v-if="detail.ai_recent_logs?.length" variant="outlined" class="pa-3">
                <div class="text-overline text-medium-emphasis mb-2">
                  Usos recientes de IA (últimos 10)
                </div>
                <v-table density="compact">
                  <thead>
                    <tr>
                      <th>Feature</th>
                      <th>Tokens</th>
                      <th>Créditos</th>
                      <th>Cuándo</th>
                    </tr>
                  </thead>
                  <tbody>
                    <tr v-for="log in detail.ai_recent_logs" :key="log.id">
                      <td>
                        <span class="text-caption">{{ log.feature }}</span>
                        <v-icon v-if="log.is_error" color="error" size="x-small" class="ml-1">mdi-alert-circle</v-icon>
                      </td>
                      <td class="text-caption">{{ (log.input_tokens || 0) + (log.output_tokens || 0) }}</td>
                      <td class="text-caption font-weight-medium">
                        {{ Math.round((log.credits_input || 0) + (log.credits_output || 0)) }}
                      </td>
                      <td class="text-caption">{{ formatDateTime(log.created_at) }}</td>
                    </tr>
                  </tbody>
                </v-table>
              </v-card>
            </div>
          </v-window-item>

          <!-- TAB: ACCIONES ADMIN -->
          <v-window-item value="acciones">
            <v-alert
              type="warning"
              variant="tonal"
              density="comfortable"
              icon="mdi-shield-alert-outline"
              class="mb-3"
            >
              Estas acciones afectan al usuario directamente. Todas quedan registradas.
            </v-alert>

            <div class="d-flex flex-column ga-2">
              <v-card variant="outlined" class="pa-3">
                <div class="d-flex align-center justify-space-between ga-3">
                  <div>
                    <div class="font-weight-medium">Impersonar usuario</div>
                    <div class="text-caption text-medium-emphasis">
                      Inicia sesión como este usuario para ver y actuar como él.
                    </div>
                  </div>
                  <v-btn
                    color="warning"
                    variant="flat"
                    prepend-icon="mdi-account-switch"
                    :disabled="isCurrentUserSelf || detail.user.roles?.some(r => r.name === 'Super Admin')"
                    @click="doImpersonate"
                  >
                    Impersonar
                  </v-btn>
                </div>
              </v-card>

              <v-card variant="outlined" class="pa-3">
                <div class="d-flex align-center justify-space-between ga-3">
                  <div>
                    <div class="font-weight-medium">Resetear contraseña</div>
                    <div class="text-caption text-medium-emphasis">
                      Genera una contraseña temporal. La muestra una sola vez.
                    </div>
                  </div>
                  <v-btn
                    color="primary"
                    variant="tonal"
                    prepend-icon="mdi-lock-reset"
                    :disabled="isCurrentUserSelf"
                    @click="doResetPassword"
                  >
                    Generar nueva
                  </v-btn>
                </div>
              </v-card>

              <v-card variant="outlined" class="pa-3">
                <div class="d-flex align-center justify-space-between ga-3">
                  <div>
                    <div class="font-weight-medium">Cerrar todas las sesiones</div>
                    <div class="text-caption text-medium-emphasis">
                      Invalida sesiones activas. El usuario deberá volver a iniciar sesión.
                    </div>
                  </div>
                  <v-btn
                    color="error"
                    variant="tonal"
                    prepend-icon="mdi-logout-variant"
                    :disabled="isCurrentUserSelf"
                    @click="doForceLogout"
                  >
                    Cerrar sesiones
                  </v-btn>
                </div>
              </v-card>
            </div>
          </v-window-item>

        </v-window>
      </div>
    </div>
  </v-navigation-drawer>

  <!-- Diálogo de contraseña temporal -->
  <v-dialog v-model="tempPasswordDialog.open" max-width="480" persistent>
    <v-card rounded="xl">
      <v-card-title class="text-h6 pa-4">
        <v-icon color="success" class="mr-2">mdi-lock-check</v-icon>
        Contraseña temporal generada
      </v-card-title>
      <v-divider />
      <v-card-text class="pa-4">
        <p class="mb-3">
          Esta es la nueva contraseña temporal para <strong>{{ tempPasswordDialog.userName }}</strong>.
          <strong>Cópiala ahora</strong> — no la podremos volver a mostrar.
        </p>
        <v-text-field
          :model-value="tempPasswordDialog.password"
          readonly
          variant="outlined"
          density="comfortable"
          append-inner-icon="mdi-content-copy"
          @click:append-inner="copyToClipboard(tempPasswordDialog.password, tr('Contraseña copiada'))"
        />
        <v-alert type="warning" variant="tonal" density="compact" class="mt-3">
          Compártela al usuario por un canal seguro y pídele cambiarla en su primer inicio de sesión.
        </v-alert>
      </v-card-text>
      <v-divider />
      <v-card-actions class="pa-4">
        <v-spacer />
        <v-btn color="primary" variant="flat" @click="tempPasswordDialog.open = false">Entendido</v-btn>
      </v-card-actions>
    </v-card>
  </v-dialog>

  <!-- Diálogo de ajuste de créditos -->
  <v-dialog v-model="adjustDialog.open" max-width="480" persistent>
    <v-card rounded="xl">
      <v-card-title class="text-h6 pa-4">
        <v-icon color="primary" class="mr-2">mdi-cash-edit</v-icon>
        Ajustar créditos Exclie
      </v-card-title>
      <v-divider />
      <v-card-text class="pa-4">
        <p class="text-body-2 mb-3">
          Usuario: <strong>{{ detail?.user?.name }}</strong>
          <span v-if="detail?.ai_wallet">
            · Saldo actual: <strong>{{ Math.round(detail.ai_wallet.balance) }}</strong> créditos
          </span>
        </p>

        <v-text-field
          v-model.number="adjustDialog.amount"
          label="Monto (positivo agrega, negativo resta)"
          type="number"
          variant="outlined"
          density="comfortable"
          prepend-inner-icon="mdi-currency-usd"
          :error-messages="adjustDialog.errors.amount"
          hint="Ej: 500 para agregar, -100 para restar"
          persistent-hint
        />

        <div class="d-flex flex-wrap ga-1 my-3">
          <v-chip
            v-for="p in presetAmounts"
            :key="p"
            :color="p >= 0 ? 'success' : 'error'"
            size="small"
            variant="tonal"
            @click="applyPreset(p)"
            style="cursor: pointer;"
          >
            {{ p > 0 ? `+${p}` : p }}
          </v-chip>
        </div>

        <v-textarea
          v-model="adjustDialog.reason"
          label="Motivo"
          variant="outlined"
          density="comfortable"
          rows="2"
          counter="255"
          maxlength="255"
          :error-messages="adjustDialog.errors.reason"
          hint="Quedará registrado junto al admin que hizo el ajuste"
          persistent-hint
        />

        <v-alert
          v-if="adjustDialog.amount && detail?.ai_wallet"
          type="info"
          variant="tonal"
          density="compact"
          class="mt-3"
        >
          Saldo proyectado:
          <strong>{{ Math.round(detail.ai_wallet.balance + (Number(adjustDialog.amount) || 0)) }}</strong> créditos
        </v-alert>
      </v-card-text>
      <v-divider />
      <v-card-actions class="pa-4">
        <v-spacer />
        <v-btn variant="text" @click="adjustDialog.open = false" :disabled="adjustDialog.submitting">
          Cancelar
        </v-btn>
        <v-btn
          color="primary"
          variant="flat"
          :loading="adjustDialog.submitting"
          @click="submitAdjust"
        >
          Aplicar ajuste
        </v-btn>
      </v-card-actions>
    </v-card>
  </v-dialog>
</template>
