<script setup>
import { ref, computed, watch } from 'vue'
import { Head, useForm, router, usePage } from '@inertiajs/vue3'
import LayoutV2 from '@/Layouts/LayoutV2.vue'
import CrudPage from '@/Components/V2/CrudPage.vue'
import UserDetailDrawer from '@/Components/V2/Admin/UserDetailDrawer.vue'
import { useSnackbar } from '@/composables/useSnackbar'
import { useConfirmDialog } from '@/composables/useConfirmDialog'
import { useLocale } from '@/composables/useLocale'

const { tr, trEn } = useLocale()

const props = defineProps({
  users: { type: Object, required: true },
  filters: { type: Object, default: () => ({}) },
  roles: { type: Array, default: () => [] },
  doctors: { type: Array, default: () => [] },
  is_super_admin: { type: Boolean, default: false },
})

const snackbar = useSnackbar()
const { confirm } = useConfirmDialog()
const crudPage = ref(null)
const page = usePage()

const currentUserRoles = page.props.auth?.user?.roles || []
const isCurrentUserMedico = currentUserRoles.includes('Médico')
const currentUserId = page.props.auth?.user?.id || null
const canCreateUsers = computed(() => (props.roles?.length || 0) > 0)
const initialRole = props.roles?.[0]?.name || ''

const headers = computed(() => {
  const cols = [
    { title: tr('Usuario'), key: 'user_info', sortable: false, minWidth: 240 },
    { title: tr('Rol'), key: 'role', sortable: false, width: 130 },
  ]

  if (props.is_super_admin) {
    cols.push(
      { title: tr('Último login'), key: 'last_login', sortable: false, width: 160 },
      { title: tr('Actividad 30d'), key: 'activity_30d', sortable: false, width: 150, align: 'center' },
      { title: tr('Productividad'), key: 'productivity', sortable: false, width: 150, align: 'center' },
      { title: tr('Créditos'), key: 'credits', sortable: false, width: 130, align: 'center' },
    )
  }

  cols.push(
    { title: tr('Asignado a'), key: 'assigned_doctor', sortable: false, width: 180 },
    { title: tr('Suscripción'), key: 'subscription', sortable: false, width: 130 },
    { title: tr('Registrado'), key: 'created_at', width: 120 },
    { title: trEn('estatus')('Estado'), key: 'status', sortable: false, width: 90, align: 'center' },
    { title: tr('Cambiar Rol'), key: 'change_role', sortable: false, width: 170 },
  )

  return cols
})

const form = useForm({
  name: '',
  email: '',
  password: '',
  role: initialRole,
  assigned_doctor_user_id: null,
})

const normalizeRoleValue = (roleValue) => {
  if (typeof roleValue === 'string') return roleValue
  if (roleValue && typeof roleValue === 'object') return roleValue.name || ''
  return ''
}

const getCurrentRoleName = () => normalizeRoleValue(form.role)

const needsDoctorAssignment = computed(() => {
  return ['Asistente', 'Enfermería'].includes(getCurrentRoleName())
})

watch(() => form.role, (newRole) => {
  const normalized = normalizeRoleValue(newRole)
  if (!['Asistente', 'Enfermería'].includes(normalized)) {
    form.assigned_doctor_user_id = null
    return
  }
  if (isCurrentUserMedico && currentUserId) {
    form.assigned_doctor_user_id = currentUserId
  }
})

function handleCreate() {
  form.reset()
  form.clearErrors()
  form.role = initialRole
}

function createUser() {
  const currentRole = getCurrentRoleName()
  if (!currentRole) {
    snackbar.showError(tr('Tu rol actual no tiene perfiles habilitados para crear.'))
    return
  }

  if (needsDoctorAssignment.value && isCurrentUserMedico && currentUserId && !form.assigned_doctor_user_id) {
    form.assigned_doctor_user_id = currentUserId
  }

  form.post(route('admin.users.store'), {
    onSuccess: () => {
      crudPage.value?.closeDialog()
      form.reset()
      form.role = initialRole
      snackbar.showSuccess(tr('Usuario creado exitosamente'))
    },
    onError: (errors) => {
      const firstError = Object.values(errors || {})[0]
      snackbar.showError(firstError || tr('Revisa los campos e intenta de nuevo.'))
    },
  })
}

function toggleStatus(user) {
  router.patch(route('admin.users.toggle', user.id), {}, {
    preserveScroll: true,
    onSuccess: () => snackbar.showSuccess(tr('Estado actualizado')),
    onError: () => snackbar.showError(tr('No se pudo actualizar el estado')),
  })
}

async function updateRole(user, newRoleName) {
  const confirmed = await confirm({
    title: tr('Confirmar cambio de rol'),
    message: tr`¿Cambiar el rol de ${user.name} a ${newRoleName}?`,
    confirmText: tr('Cambiar'),
    confirmColor: 'primary',
  })

  if (confirmed) {
    router.put(route('admin.users.role', user.id), { role: newRoleName }, {
      preserveScroll: true,
      onSuccess: () => snackbar.showSuccess(tr('Rol actualizado')),
      onError: () => snackbar.showError(tr('No se pudo cambiar el rol')),
    })
  }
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

function getInitials(name) {
  if (!name) return '?'
  const parts = name.trim().split(/\s+/).filter(Boolean)
  if (parts.length === 0) return '?'
  if (parts.length === 1) return parts[0].slice(0, 2).toUpperCase()
  return (parts[0][0] + parts[1][0]).toUpperCase()
}

function formatDate(dateString) {
  if (!dateString) return '—'
  return new Date(dateString).toLocaleDateString('es-MX', {
    year: 'numeric', month: 'short', day: 'numeric',
  })
}

function formatLastLoginExact(iso) {
  if (!iso) return ''
  const d = new Date(iso)
  return d.toLocaleString('es-MX', {
    day: '2-digit', month: 'short', hour: '2-digit', minute: '2-digit',
  })
}

function activityColor(loginsCount) {
  if (loginsCount >= 15) return 'success'
  if (loginsCount >= 5) return 'primary'
  if (loginsCount >= 1) return 'warning'
  return 'error'
}

const detailDrawer = ref({ open: false, userId: null })

function openDetail(item) {
  if (!props.is_super_admin) return
  detailDrawer.value = { open: true, userId: item.id }
}

const interactiveColumns = new Set(['status', 'change_role'])

function handleRowClick({ item, event }) {
  if (event?.target?.closest('.v-switch, .v-select, .v-btn, a[href]')) {
    return
  }
  openDetail(item)
}
</script>

<template>
  <Head title="Usuarios" />
  <LayoutV2>
    <template #title>Gestión de Usuarios</template>

    <CrudPage
      ref="crudPage"
      title="Usuarios"
      icon="mdi-account-group"
      :items="users"
      :headers="headers"
      route-name="v2.admin.users.index"
      :filters="filters"
      search-placeholder="Buscar por nombre o email..."
      create-label="Nuevo Usuario"
      :can-create="canCreateUsers"
      :can-edit="false"
      :can-delete="false"
      form-title="Crear Nuevo Usuario"
      :form-width="560"
      empty-icon="mdi-account-off"
      empty-text="No se encontraron usuarios"
      :class="{ 'rows-clickable': is_super_admin }"
      @create="handleCreate"
      @row-click="handleRowClick"
    >
      <!-- Usuario: avatar + nombre + email + chip Custom + WhatsApp (super admin) -->
      <template #item.user_info="{ item }">
        <div class="d-flex align-center ga-3 py-2">
          <v-badge
            :icon="item.google_id ? 'mdi-google' : 'mdi-email-outline'"
            :color="item.google_id ? 'red-lighten-1' : 'grey-darken-1'"
            offset-x="4"
            offset-y="4"
            location="bottom end"
            bordered
          >
            <v-avatar :color="getRoleColor(item.roles?.[0]?.name)" size="42">
              <span class="text-body-2 font-weight-bold text-white">{{ getInitials(item.name) }}</span>
            </v-avatar>
          </v-badge>

          <div class="d-flex flex-column" style="min-width: 0;">
            <div class="d-flex align-center ga-2 flex-wrap">
              <span class="font-weight-medium">{{ item.name }}</span>
              <v-chip
                v-if="item.customization"
                size="x-small"
                color="info"
                variant="tonal"
                prepend-icon="mdi-palette-outline"
              >
                Custom
              </v-chip>
            </div>
            <div class="text-caption text-medium-emphasis">{{ item.email }}</div>
            <div
              v-if="is_super_admin && item.activity_metrics?.whatsapp_url"
              class="mt-1"
            >
              <v-btn
                :href="item.activity_metrics.whatsapp_url"
                target="_blank"
                rel="noopener"
                size="x-small"
                variant="tonal"
                color="success"
                prepend-icon="mdi-whatsapp"
                density="comfortable"
              >
                {{ item.activity_metrics.mobile_phone }}
              </v-btn>
            </div>
          </div>
        </div>
      </template>

      <!-- Rol -->
      <template #item.role="{ item }">
        <template v-if="item.roles?.length">
          <v-chip
            v-for="role in item.roles"
            :key="role.id"
            :color="getRoleColor(role.name)"
            size="small"
            variant="tonal"
            class="mr-1"
          >
            {{ role.name }}
          </v-chip>
        </template>
        <span v-else class="text-medium-emphasis font-italic">Sin rol</span>
      </template>

      <!-- Último login (super admin) -->
      <template #item.last_login="{ item }">
        <template v-if="item.activity_metrics?.last_login_human">
          <div class="d-flex flex-column">
            <span class="text-body-2 font-weight-medium">{{ item.activity_metrics.last_login_human }}</span>
            <span class="text-caption text-medium-emphasis">{{ formatLastLoginExact(item.activity_metrics.last_login_at) }}</span>
          </div>
        </template>
        <v-chip v-else size="x-small" color="error" variant="tonal" prepend-icon="mdi-account-off-outline">
          Nunca
        </v-chip>
      </template>

      <!-- Actividad 30d (super admin) -->
      <template #item.activity_30d="{ item }">
        <template v-if="item.activity_metrics">
          <div class="d-flex flex-column align-center ga-1">
            <v-chip
              :color="activityColor(item.activity_metrics.logins_30d)"
              size="small"
              variant="tonal"
              density="comfortable"
            >
              <strong>{{ item.activity_metrics.logins_30d }}</strong>&nbsp;logins
            </v-chip>
            <span class="text-caption text-medium-emphasis">
              {{ item.activity_metrics.active_days_30d }}/30 días
            </span>
          </div>
        </template>
        <span v-else class="text-disabled">—</span>
      </template>

      <!-- Productividad (super admin) -->
      <template #item.productivity="{ item }">
        <template v-if="item.activity_metrics">
          <div class="d-flex flex-column align-center ga-1">
            <span class="text-body-2 font-weight-medium">
              <v-icon size="x-small" class="mr-1" color="primary">mdi-stethoscope</v-icon>
              {{ item.activity_metrics.consultations_30d }}
              <span class="text-caption text-medium-emphasis">cons. 30d</span>
            </span>
            <span class="text-caption text-medium-emphasis">
              <v-icon size="x-small">mdi-account-multiple-outline</v-icon>
              {{ item.activity_metrics.patients_count }} pacientes
            </span>
          </div>
        </template>
        <span v-else class="text-disabled">—</span>
      </template>

      <!-- Créditos Exclie -->
      <template #item.credits="{ item }">
        <template v-if="item.ai_wallet">
          <div class="d-flex flex-column align-center ga-0">
            <v-chip
              :color="item.ai_wallet.balance > 100 ? 'success' : item.ai_wallet.balance > 0 ? 'warning' : 'error'"
              size="small"
              variant="tonal"
              density="comfortable"
              prepend-icon="mdi-creation"
            >
              <strong>{{ Math.round(item.ai_wallet.balance) }}</strong>
            </v-chip>
            <span class="text-caption text-medium-emphasis mt-1">créditos</span>
          </div>
        </template>
        <v-chip v-else size="x-small" variant="outlined" color="grey" prepend-icon="mdi-wallet-outline">
          Sin wallet
        </v-chip>
      </template>

      <!-- Asignado a -->
      <template #item.assigned_doctor="{ item }">
        <div v-if="item.assigned_doctor">
          <div class="font-weight-medium text-body-2">{{ item.assigned_doctor.name }}</div>
          <div class="text-caption text-medium-emphasis">{{ item.assigned_doctor.email }}</div>
        </div>
        <span v-else class="text-medium-emphasis">—</span>
      </template>

      <!-- Suscripción -->
      <template #item.subscription="{ item }">
        <template v-if="item.subscriptions?.length">
          <v-chip
            v-if="item.subscriptions.some(s => s.stripe_status === 'active')"
            color="success"
            size="small"
            variant="tonal"
            prepend-icon="mdi-check"
          >
            Activo
          </v-chip>
          <v-chip v-else size="small" variant="tonal" color="warning">
            {{ item.subscriptions[0].stripe_status }}
          </v-chip>
        </template>
        <span v-else class="text-medium-emphasis">—</span>
      </template>

      <!-- Registrado -->
      <template #item.created_at="{ item }">
        <span class="text-body-2">{{ formatDate(item.created_at) }}</span>
      </template>

      <!-- Estado -->
      <template #item.status="{ item }">
        <v-switch
          :model-value="Boolean(item.is_active)"
          color="primary"
          density="compact"
          hide-details
          :disabled="item.id === $page.props.auth.user.id"
          @update:model-value="toggleStatus(item)"
        />
      </template>

      <!-- Cambiar Rol -->
      <template #item.change_role="{ item }">
        <v-select
          :model-value="item.roles?.[0]?.name"
          :items="roles"
          item-title="name"
          item-value="name"
          variant="outlined"
          density="compact"
          hide-details
          placeholder="Cambiar Rol"
          :disabled="item.id === $page.props.auth.user.id || !roles?.length"
          @update:model-value="(val) => updateRole(item, val)"
        />
      </template>

      <!-- Crear usuario -->
      <template #form="{ item, isEditing, close }">
        <v-form @submit.prevent="createUser">
          <div class="d-flex flex-column ga-4">
            <v-text-field
              v-model="form.name"
              label="Nombre"
              variant="outlined"
              :error-messages="form.errors.name"
            />

            <v-text-field
              v-model="form.email"
              label="Email"
              type="email"
              variant="outlined"
              :error-messages="form.errors.email"
            />

            <v-text-field
              v-model="form.password"
              label="Contraseña"
              type="password"
              variant="outlined"
              :error-messages="form.errors.password"
            />

            <v-select
              v-model="form.role"
              :items="roles"
              item-title="name"
              item-value="name"
              label="Rol"
              variant="outlined"
              :disabled="!canCreateUsers"
              :error-messages="form.errors.role"
            />

            <v-select
              v-if="needsDoctorAssignment"
              v-model="form.assigned_doctor_user_id"
              :items="doctors"
              item-title="name"
              item-value="id"
              label="Médico responsable"
              variant="outlined"
              :disabled="isCurrentUserMedico"
              :error-messages="form.errors.assigned_doctor_user_id"
            >
              <template #message v-if="isCurrentUserMedico">
                Se asignará automáticamente a tu cuenta de médico.
              </template>
            </v-select>

            <div class="d-flex justify-end">
              <v-btn
                color="primary"
                variant="flat"
                type="submit"
                :loading="form.processing"
                :disabled="!canCreateUsers"
                prepend-icon="mdi-content-save"
              >
                Guardar
              </v-btn>
            </div>
          </div>
        </v-form>
      </template>
    </CrudPage>

    <UserDetailDrawer
      v-model="detailDrawer.open"
      :user-id="detailDrawer.userId"
    />
  </LayoutV2>
</template>

<style scoped>
:deep(.rows-clickable .v-data-table__tr) {
  cursor: pointer;
}
:deep(.rows-clickable .v-data-table__tr:hover) {
  background: rgb(var(--v-theme-primary), 0.04);
}
</style>
