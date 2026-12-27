<template>
  <Head title="Admin — Modelos IA" />

  <div class="admin-ai-models">
    <!-- Navegacion entre paginas admin AI -->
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

    <!-- Flash message -->
    <v-alert v-if="$page.props.flash?.success" type="success" variant="tonal" closable class="mb-4">
      {{ $page.props.flash.success }}
    </v-alert>

    <!-- Summary cards -->
    <v-row class="mb-4">
      <v-col cols="12" sm="4">
        <v-card variant="elevated">
          <v-card-text class="pa-5">
            <div class="d-flex align-center justify-space-between">
              <div>
                <div class="text-overline text-medium-emphasis">TOTAL MODELOS</div>
                <div class="text-h4 font-weight-bold">{{ models.length }}</div>
              </div>
              <v-avatar color="info" size="56" variant="tonal">
                <v-icon icon="mdi-robot" size="28" />
              </v-avatar>
            </div>
          </v-card-text>
        </v-card>
      </v-col>

      <v-col cols="12" sm="4">
        <v-card variant="elevated">
          <v-card-text class="pa-5">
            <div class="d-flex align-center justify-space-between">
              <div>
                <div class="text-overline text-medium-emphasis">MODELOS ACTIVOS</div>
                <div class="text-h4 font-weight-bold">{{ activeCount }}</div>
              </div>
              <v-avatar color="success" size="56" variant="tonal">
                <v-icon icon="mdi-check-circle" size="28" />
              </v-avatar>
            </div>
          </v-card-text>
        </v-card>
      </v-col>

      <v-col cols="12" sm="4">
        <v-card variant="elevated">
          <v-card-text class="pa-5">
            <div class="d-flex align-center justify-space-between">
              <div>
                <div class="text-overline text-medium-emphasis">TOTAL USOS</div>
                <div class="text-h4 font-weight-bold">{{ totalUsage }}</div>
              </div>
              <v-avatar color="primary" size="56" variant="tonal">
                <v-icon icon="mdi-lightning-bolt" size="28" />
              </v-avatar>
            </div>
          </v-card-text>
        </v-card>
      </v-col>
    </v-row>

    <!-- Models table -->
    <v-card variant="elevated">
      <v-card-title class="d-flex align-center">
        <v-icon icon="mdi-robot" class="mr-2" />
        Modelos IA configurados
      </v-card-title>
      <v-data-table
        :headers="headers"
        :items="models"
        density="compact"
        hover
        :items-per-page="-1"
        hide-default-footer
      >
        <template #item.display_name="{ item }">
          <span class="font-weight-medium">{{ item.display_name }}</span>
        </template>
        <template #item.slug="{ item }">
          <span class="text-caption text-medium-emphasis">{{ item.slug }}</span>
        </template>
        <template #item.model_string="{ item }">
          <span class="text-caption" style="font-family: monospace;">{{ item.model_string }}</span>
        </template>
        <template #item.provider_input_price="{ item }">
          ${{ Number(item.provider_input_price).toFixed(2) }}
        </template>
        <template #item.provider_output_price="{ item }">
          ${{ Number(item.provider_output_price).toFixed(2) }}
        </template>
        <template #item.credits_per_1k_input="{ item }">
          {{ Number(item.credits_per_1k_input).toLocaleString('es-MX') }}
        </template>
        <template #item.credits_per_1k_output="{ item }">
          {{ Number(item.credits_per_1k_output).toLocaleString('es-MX') }}
        </template>
        <template #item.is_active="{ item }">
          <v-chip
            size="x-small"
            variant="tonal"
            :color="item.is_active ? 'success' : 'error'"
          >
            {{ item.is_active ? 'Activo' : 'Inactivo' }}
          </v-chip>
        </template>
        <template #item.usage_count="{ item }">
          {{ Number(item.usage_count).toLocaleString('es-MX') }}
        </template>
        <template #item.actions="{ item }">
          <v-btn
            icon="mdi-pencil"
            variant="text"
            size="small"
            color="primary"
            @click="openEditDialog(item)"
          />
        </template>
        <template #no-data>
          <div class="text-center text-medium-emphasis py-8">
            <v-icon icon="mdi-robot-off" size="48" class="mb-2" />
            <div>Sin modelos configurados</div>
          </div>
        </template>
      </v-data-table>
    </v-card>

    <!-- Edit dialog -->
    <v-dialog v-model="showEditDialog" max-width="480" persistent>
      <v-card>
        <v-card-title class="d-flex align-center">
          <v-icon icon="mdi-pencil" class="mr-2" />
          Editar modelo
        </v-card-title>
        <v-card-subtitle v-if="selectedModel">
          {{ selectedModel.display_name }}
        </v-card-subtitle>
        <v-card-text>
          <v-text-field
            v-model.number="editForm.credits_per_1k_input"
            label="Creditos por 1K tokens input"
            type="number"
            variant="outlined"
            density="comfortable"
            :error-messages="editForm.errors.credits_per_1k_input"
            class="mb-2"
          />
          <v-text-field
            v-model.number="editForm.credits_per_1k_output"
            label="Creditos por 1K tokens output"
            type="number"
            variant="outlined"
            density="comfortable"
            :error-messages="editForm.errors.credits_per_1k_output"
            class="mb-2"
          />
          <v-switch
            v-model="editForm.is_active"
            label="Modelo activo"
            color="primary"
            :error-messages="editForm.errors.is_active"
            hide-details
          />
        </v-card-text>
        <v-card-actions>
          <v-spacer />
          <v-btn
            variant="text"
            @click="showEditDialog = false"
            :disabled="editForm.processing"
          >
            Cancelar
          </v-btn>
          <v-btn
            color="primary"
            variant="flat"
            @click="submitEdit"
            :loading="editForm.processing"
          >
            Guardar
          </v-btn>
        </v-card-actions>
      </v-card>
    </v-dialog>
  </div>
</template>

<script setup>
import { ref, computed } from 'vue'
import { Head, Link, useForm } from '@inertiajs/vue3'
import { useLocale } from '@/composables/useLocale'

const { tr, trEn } = useLocale()

const props = defineProps({
  models: Array,
})

// --- Navegacion admin tabs ---
const adminTabs = [
  { name: 'dashboard', label: tr('Dashboard'), icon: 'mdi-view-dashboard', href: route('v2.admin.ai-credits.dashboard') },
  { name: 'users', label: tr('Usuarios'), icon: 'mdi-account-group', href: route('v2.admin.ai-credits.users') },
  { name: 'models', label: tr('Modelos'), icon: 'mdi-robot', href: route('v2.admin.ai-credits.models') },
  { name: 'profitability', label: tr('Rentabilidad'), icon: 'mdi-chart-areaspline', href: route('v2.admin.ai-credits.profitability') },
]

function isCurrentPage(name) {
  return route().current(`v2.admin.ai-credits.${name}`)
}

// --- Summary stats ---
const activeCount = computed(() => props.models.filter(m => m.is_active).length)
const totalUsage = computed(() => props.models.reduce((sum, m) => sum + m.usage_count, 0).toLocaleString('es-MX'))

// --- Table headers ---
const headers = [
  { title: tr('Modelo'), key: 'display_name' },
  { title: tr('Slug'), key: 'slug' },
  { title: tr('Proveedor'), key: 'provider_name' },
  { title: tr('Model String'), key: 'model_string' },
  { title: tr('Precio Input USD/1M'), key: 'provider_input_price', align: 'end' },
  { title: tr('Precio Output USD/1M'), key: 'provider_output_price', align: 'end' },
  { title: tr('Cr/1K Input'), key: 'credits_per_1k_input', align: 'end' },
  { title: tr('Cr/1K Output'), key: 'credits_per_1k_output', align: 'end' },
  { title: trEn('estatus')('Estado'), key: 'is_active', align: 'center' },
  { title: tr('Usos'), key: 'usage_count', align: 'end' },
  { title: tr('Acciones'), key: 'actions', sortable: false, align: 'center' },
]

// --- Edit dialog ---
const showEditDialog = ref(false)
const selectedModel = ref(null)

const editForm = useForm({
  credits_per_1k_input: 0,
  credits_per_1k_output: 0,
  is_active: true,
})

function openEditDialog(model) {
  selectedModel.value = model
  editForm.credits_per_1k_input = model.credits_per_1k_input
  editForm.credits_per_1k_output = model.credits_per_1k_output
  editForm.is_active = model.is_active
  showEditDialog.value = true
}

function submitEdit() {
  editForm.put(route('v2.admin.ai-credits.models.update', selectedModel.value.id), {
    onSuccess: () => { showEditDialog.value = false },
    preserveScroll: true,
  })
}
</script>
