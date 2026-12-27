<template>
  <Head title="Admin — Usuarios IA" />

  <div>
    <!-- Flash messages -->
    <v-alert
      v-if="$page.props.flash?.success"
      type="success"
      variant="tonal"
      closable
      class="mb-4"
    >
      {{ $page.props.flash.success }}
    </v-alert>

    <v-alert
      v-if="$page.props.flash?.error"
      type="error"
      variant="tonal"
      closable
      class="mb-4"
    >
      {{ $page.props.flash.error }}
    </v-alert>

    <!-- Navigation tabs -->
    <div class="d-flex ga-2 mb-6">
      <v-btn
        v-for="tab in adminTabs"
        :key="tab.name"
        :href="tab.href"
        :variant="isCurrentPage(tab.name) ? 'flat' : 'tonal'"
        :color="isCurrentPage(tab.name) ? 'primary' : undefined"
        :prepend-icon="tab.icon"
        size="small"
        :is="Link"
      >
        {{ tab.label }}
      </v-btn>
    </div>

    <!-- Header row: title + bulk recharge -->
    <div class="d-flex align-center justify-space-between mb-4">
      <div class="d-flex align-center ga-2">
        <v-icon icon="mdi-account-group" size="28" color="primary" />
        <h2 class="text-h5 font-weight-bold">Usuarios — Creditos IA</h2>
      </div>
      <v-btn
        color="primary"
        variant="flat"
        prepend-icon="mdi-account-multiple-plus"
        @click="showBulkDialog = true"
      >
        Recarga masiva
      </v-btn>
    </div>

    <!-- Users data table -->
    <v-card variant="elevated">
      <v-card-text class="pb-0">
        <v-text-field
          v-model="search"
          prepend-inner-icon="mdi-magnify"
          label="Buscar usuario..."
          variant="outlined"
          density="compact"
          hide-details
          clearable
          class="mb-4"
          style="max-width: 400px;"
        />
      </v-card-text>

      <v-data-table
        :headers="headers"
        :items="filteredUsers"
        density="compact"
        hover
        :items-per-page="15"
      >
        <!-- Nombre -->
        <template #item.name="{ item }">
          <div>
            <div class="font-weight-medium">{{ item.name }}</div>
          </div>
        </template>

        <!-- Email -->
        <template #item.email="{ item }">
          <span class="text-body-2 text-medium-emphasis">{{ item.email }}</span>
        </template>

        <!-- Saldo -->
        <template #item.balance="{ item }">
          <span
            :class="balanceColor(item.balance)"
            class="font-weight-bold"
          >
            {{ Number(item.balance).toLocaleString('es-MX') }}
          </span>
        </template>

        <!-- Grace limit -->
        <template #item.grace_limit="{ item }">
          {{ Number(item.grace_limit).toLocaleString('es-MX') }}
        </template>

        <!-- Peticiones 30d -->
        <template #item.peticiones_30d="{ item }">
          {{ Number(item.peticiones_30d).toLocaleString('es-MX') }}
        </template>

        <!-- Creditos 30d -->
        <template #item.creditos_30d="{ item }">
          {{ Number(item.creditos_30d).toLocaleString('es-MX') }}
        </template>

        <!-- Costo USD 30d -->
        <template #item.costo_usd_30d="{ item }">
          ${{ Number(item.costo_usd_30d).toFixed(2) }}
        </template>

        <!-- Acciones -->
        <template #item.actions="{ item }">
          <div class="d-flex ga-1">
            <v-tooltip text="Recargar creditos" location="top">
              <template #activator="{ props: tp }">
                <v-btn
                  v-bind="tp"
                  icon="mdi-plus-circle"
                  color="success"
                  size="small"
                  variant="text"
                  @click="openRechargeDialog(item)"
                />
              </template>
            </v-tooltip>

            <v-tooltip text="Ajustar creditos" location="top">
              <template #activator="{ props: tp }">
                <v-btn
                  v-bind="tp"
                  icon="mdi-tune"
                  color="warning"
                  size="small"
                  variant="text"
                  @click="openAdjustDialog(item)"
                />
              </template>
            </v-tooltip>

            <v-tooltip text="Limite grace" location="top">
              <template #activator="{ props: tp }">
                <v-btn
                  v-bind="tp"
                  icon="mdi-shield-edit"
                  color="info"
                  size="small"
                  variant="text"
                  @click="openGraceDialog(item)"
                />
              </template>
            </v-tooltip>
          </div>
        </template>

        <!-- Empty state -->
        <template #no-data>
          <div class="text-center text-medium-emphasis py-8">
            <v-icon icon="mdi-account-off" size="48" class="mb-2" />
            <div>No se encontraron usuarios</div>
          </div>
        </template>
      </v-data-table>
    </v-card>

    <!-- Recharge Dialog -->
    <v-dialog v-model="showRechargeDialog" max-width="500">
      <v-card>
        <v-card-title>Recargar creditos</v-card-title>
        <v-card-subtitle>{{ selectedUser?.name }}</v-card-subtitle>
        <v-card-text>
          <v-text-field
            v-model.number="rechargeForm.credits"
            label="Creditos a recargar"
            type="number"
            :min="1"
            variant="outlined"
            :error-messages="rechargeForm.errors.credits"
          />
          <v-text-field
            v-model="rechargeForm.description"
            label="Descripcion (opcional)"
            variant="outlined"
            :error-messages="rechargeForm.errors.description"
          />
        </v-card-text>
        <v-card-actions>
          <v-spacer />
          <v-btn @click="showRechargeDialog = false">Cancelar</v-btn>
          <v-btn
            color="success"
            variant="flat"
            :loading="rechargeForm.processing"
            @click="submitRecharge"
          >
            Recargar
          </v-btn>
        </v-card-actions>
      </v-card>
    </v-dialog>

    <!-- Adjust Dialog -->
    <v-dialog v-model="showAdjustDialog" max-width="500">
      <v-card>
        <v-card-title>Ajuste de creditos (+/-)</v-card-title>
        <v-card-subtitle>{{ selectedUser?.name }}</v-card-subtitle>
        <v-card-text>
          <v-text-field
            v-model.number="adjustForm.credits"
            label="Creditos a ajustar"
            type="number"
            :min="-1000000"
            variant="outlined"
            hint="Valores positivos suman, negativos restan"
            persistent-hint
            :error-messages="adjustForm.errors.credits"
          />
          <v-text-field
            v-model="adjustForm.description"
            label="Descripcion (requerida)"
            variant="outlined"
            class="mt-4"
            :error-messages="adjustForm.errors.description"
          />
        </v-card-text>
        <v-card-actions>
          <v-spacer />
          <v-btn @click="showAdjustDialog = false">Cancelar</v-btn>
          <v-btn
            color="warning"
            variant="flat"
            :loading="adjustForm.processing"
            :disabled="!adjustForm.description"
            @click="submitAdjust"
          >
            Ajustar
          </v-btn>
        </v-card-actions>
      </v-card>
    </v-dialog>

    <!-- Grace Limit Dialog -->
    <v-dialog v-model="showGraceDialog" max-width="500">
      <v-card>
        <v-card-title>Limite grace</v-card-title>
        <v-card-subtitle>{{ selectedUser?.name }}</v-card-subtitle>
        <v-card-text>
          <v-alert
            v-if="selectedUser"
            type="info"
            variant="tonal"
            density="compact"
            class="mb-4"
          >
            Limite actual: {{ Number(selectedUser.grace_limit).toLocaleString('es-MX') }}
          </v-alert>
          <v-text-field
            v-model.number="graceForm.grace_limit"
            label="Nuevo limite grace"
            type="number"
            :max="0"
            variant="outlined"
            hint="Debe ser 0 o negativo. Ej: -500 permite usar 500 creditos de gracia"
            persistent-hint
            :error-messages="graceForm.errors.grace_limit"
          />
        </v-card-text>
        <v-card-actions>
          <v-spacer />
          <v-btn @click="showGraceDialog = false">Cancelar</v-btn>
          <v-btn
            color="info"
            variant="flat"
            :loading="graceForm.processing"
            @click="submitGrace"
          >
            Guardar
          </v-btn>
        </v-card-actions>
      </v-card>
    </v-dialog>

    <!-- Bulk Recharge Dialog -->
    <v-dialog v-model="showBulkDialog" max-width="500">
      <v-card>
        <v-card-title>Recarga masiva</v-card-title>
        <v-card-subtitle>Se aplicara a todos los usuarios</v-card-subtitle>
        <v-card-text>
          <v-alert type="warning" variant="tonal" density="compact" class="mb-4">
            Esta accion recargara creditos a <strong>todos</strong> los usuarios del sistema.
          </v-alert>
          <v-text-field
            v-model.number="bulkForm.credits"
            label="Creditos por usuario"
            type="number"
            :min="1"
            variant="outlined"
            :error-messages="bulkForm.errors.credits"
          />
          <v-text-field
            v-model="bulkForm.description"
            label="Descripcion"
            variant="outlined"
            :error-messages="bulkForm.errors.description"
          />
        </v-card-text>
        <v-card-actions>
          <v-spacer />
          <v-btn @click="showBulkDialog = false">Cancelar</v-btn>
          <v-btn
            color="primary"
            variant="flat"
            :loading="bulkForm.processing"
            @click="submitBulk"
          >
            Recargar a todos
          </v-btn>
        </v-card-actions>
      </v-card>
    </v-dialog>
  </div>
</template>

<script setup>
import { computed, ref } from 'vue'
import { matchesSearch } from '@/Utils/searchText'
import { Head, Link, useForm } from '@inertiajs/vue3'
import { useLocale } from '@/composables/useLocale'

const { tr } = useLocale()

const props = defineProps({
  users: Array,
})

// --- Navigation tabs ---
const adminTabs = [
  { name: 'dashboard', label: tr('Dashboard'), icon: 'mdi-view-dashboard', href: route('v2.admin.ai-credits.dashboard') },
  { name: 'users', label: tr('Usuarios'), icon: 'mdi-account-group', href: route('v2.admin.ai-credits.users') },
  { name: 'models', label: tr('Modelos'), icon: 'mdi-robot', href: route('v2.admin.ai-credits.models') },
  { name: 'profitability', label: tr('Rentabilidad'), icon: 'mdi-chart-areaspline', href: route('v2.admin.ai-credits.profitability') },
]

function isCurrentPage(name) {
  return route().current(`v2.admin.ai-credits.${name}`)
}

// --- Search ---
const search = ref('')

// --- Table headers ---
const headers = [
  { title: tr('Nombre'), key: 'name' },
  { title: tr('Email'), key: 'email' },
  { title: tr('Saldo'), key: 'balance', align: 'end' },
  { title: 'Grace limit', key: 'grace_limit', align: 'end' },
  { title: tr('Peticiones 30d'), key: 'peticiones_30d', align: 'end' },
  { title: tr('Creditos 30d'), key: 'creditos_30d', align: 'end' },
  { title: tr('Costo USD 30d'), key: 'costo_usd_30d', align: 'end' },
  { title: tr('Acciones'), key: 'actions', sortable: false },
]

// Filtro local sin distinguir acentos (el de Vuetify sí los distingue), sobre las mismas columnas
// que buscaba el `:search` de Vuetify: todas las de la tabla.
const searchKeys = headers.map(h => h.key).filter(k => k !== 'actions')
const filteredUsers = computed(() => (props.users || []).filter(u => matchesSearch(search.value, searchKeys.map(k => u[k]))))

// --- Balance color helper ---
function balanceColor(balance) {
  const val = Number(balance)
  if (val > 100) return 'text-success'
  if (val > 0) return 'text-warning'
  return 'text-error'
}

// --- Selected user for dialogs ---
const selectedUser = ref(null)

// --- Recharge Dialog ---
const showRechargeDialog = ref(false)
const rechargeForm = useForm({
  user_id: null,
  credits: 100,
  description: '',
})

function openRechargeDialog(user) {
  selectedUser.value = user
  rechargeForm.user_id = user.user_id
  rechargeForm.credits = 100
  rechargeForm.description = ''
  rechargeForm.clearErrors()
  showRechargeDialog.value = true
}

function submitRecharge() {
  rechargeForm.post(route('v2.admin.ai-credits.recharge'), {
    onSuccess: () => { showRechargeDialog.value = false },
    preserveScroll: true,
  })
}

// --- Adjust Dialog ---
const showAdjustDialog = ref(false)
const adjustForm = useForm({
  user_id: null,
  credits: 0,
  description: '',
})

function openAdjustDialog(user) {
  selectedUser.value = user
  adjustForm.user_id = user.user_id
  adjustForm.credits = 0
  adjustForm.description = ''
  adjustForm.clearErrors()
  showAdjustDialog.value = true
}

function submitAdjust() {
  adjustForm.post(route('v2.admin.ai-credits.adjust'), {
    onSuccess: () => { showAdjustDialog.value = false },
    preserveScroll: true,
  })
}

// --- Grace Limit Dialog ---
const showGraceDialog = ref(false)
const graceForm = useForm({
  user_id: null,
  grace_limit: -500,
})

function openGraceDialog(user) {
  selectedUser.value = user
  graceForm.user_id = user.user_id
  graceForm.grace_limit = user.grace_limit ?? -500
  graceForm.clearErrors()
  showGraceDialog.value = true
}

function submitGrace() {
  graceForm.post(route('v2.admin.ai-credits.adjust-grace'), {
    onSuccess: () => { showGraceDialog.value = false },
    preserveScroll: true,
  })
}

// --- Bulk Recharge Dialog ---
const showBulkDialog = ref(false)
const bulkForm = useForm({
  credits: 100,
  description: 'Recarga masiva',
})

function submitBulk() {
  bulkForm.post(route('v2.admin.ai-credits.bulk-recharge'), {
    onSuccess: () => { showBulkDialog.value = false },
    preserveScroll: true,
  })
}
</script>
