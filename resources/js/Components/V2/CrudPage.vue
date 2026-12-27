<script setup>
import { ref, computed, useSlots } from 'vue'
import { useCrudTable } from '@/composables/useCrudTable'
import { useConfirmDialog } from '@/composables/useConfirmDialog'
import EmptyState from '@/Components/V2/EmptyState.vue'
import { useLocale } from '@/composables/useLocale'

const { tr } = useLocale()

const props = defineProps({
  title: { type: String, required: true },
  items: { type: [Object, Array], required: true },
  headers: { type: Array, required: true },

  routeName: { type: String, default: '' },
  filters: { type: Object, default: () => ({}) },

  searchable: { type: Boolean, default: true },
  searchPlaceholder: { type: String, default: 'Buscar...' },
  searchFields: { type: Array, default: () => [] },

  createLabel: { type: String, default: 'Nuevo' },
  canCreate: { type: Boolean, default: true },
  canEdit: { type: Boolean, default: true },
  canDelete: { type: Boolean, default: true },

  formTitle: { type: [String, Function], default: '' },
  formWidth: { type: Number, default: 600 },

  icon: { type: String, default: 'mdi-view-list' },
  emptyIcon: { type: String, default: 'mdi-inbox' },
  emptyText: { type: String, default: 'No se encontraron registros' },

  showExpand: { type: Boolean, default: false },
  expanded: { type: Array, default: () => [] },
})

const emit = defineEmits(['create', 'edit', 'delete', 'row-click', 'update:expanded'])
const slots = useSlots()

// --- Detectar modo ---
const isServerMode = computed(() => {
  return props.items && !Array.isArray(props.items) && props.items.data !== undefined
})

// --- useCrudTable ---
const { search, loading, onUpdateOptions, localFilter } = useCrudTable({
  routeName: props.routeName,
  initialFilters: props.filters,
  mode: isServerMode.value ? 'inertia' : 'local',
})

// Filtrado local (solo si es Array)
const filteredItems = isServerMode.value
  ? computed(() => props.items.data)
  : localFilter(props.items, props.searchFields)

// Datos para v-data-table
const tableItems = computed(() => filteredItems.value || [])
const totalItems = computed(() => {
  return isServerMode.value ? props.items.total : (filteredItems.value?.length || 0)
})

// Columnas con acciones (si canEdit o canDelete y no hay slot custom)
const computedHeaders = computed(() => {
  if (!props.canEdit && !props.canDelete) return props.headers
  const hasActions = props.headers.some((h) => h.key === 'actions')
  if (hasActions) return props.headers
  return [
    ...props.headers,
    { title: tr('Acciones'), key: 'actions', sortable: false, width: 120, align: 'center' },
  ]
})

// --- Dialog ---
const dialogOpen = ref(false)
const editingItem = ref(null)

function openCreate() {
  editingItem.value = null
  if (slots.form) {
    dialogOpen.value = true
  }
  emit('create')
}

function openEdit(item) {
  editingItem.value = { ...item }
  if (slots.form) {
    dialogOpen.value = true
  }
  emit('edit', { item })
}

function closeDialog() {
  dialogOpen.value = false
  editingItem.value = null
}

// --- Delete ---
const { confirmDelete } = useConfirmDialog()

async function handleDelete(item) {
  const name = item.name || item.title || item.folio || `#${item.id}`
  const confirmed = await confirmDelete(name)
  if (confirmed) {
    emit('delete', { item })
  }
}

// --- Dialog title ---
const dialogTitle = computed(() => {
  if (typeof props.formTitle === 'function') {
    return props.formTitle(!!editingItem.value)
  }
  if (props.formTitle) return props.formTitle
  return editingItem.value ? tr`Editar ${props.title}` : tr`Nuevo ${props.title}`
})

// --- Expose ---
defineExpose({
  openCreate,
  openEdit,
  closeDialog,
  editingItem,
  search,
})
</script>

<template>
  <v-card rounded="xl" elevation="0" border>
    <!-- Header -->
    <v-card-title class="d-flex align-center ga-3 pa-4">
      <v-icon :icon="icon" color="primary" />
      <span class="text-h6">{{ title }}</span>
      <v-spacer />
      <slot name="header-actions" />
      <v-btn
        v-if="canCreate"
        color="primary"
        variant="flat"
        prepend-icon="mdi-plus"
        rounded="lg"
        @click="openCreate"
      >
        {{ tr(createLabel) }}
      </v-btn>
    </v-card-title>

    <v-divider />

    <v-card-text class="pa-4">
      <!-- Search -->
      <v-text-field
        v-if="searchable"
        v-model="search"
        :placeholder="tr(searchPlaceholder)"
        prepend-inner-icon="mdi-magnify"
        variant="outlined"
        density="compact"
        hide-details
        clearable
        rounded="lg"
        class="mb-4"
        style="max-width: 400px"
      />

      <!-- Filtros custom -->
      <slot name="filters" />

      <!-- Top slot (KPIs, stats) -->
      <slot name="top" />

      <!-- Data Table (server-side) -->
      <v-data-table-server
        v-if="isServerMode"
        :headers="computedHeaders"
        :items="tableItems"
        :items-length="totalItems"
        :items-per-page="items.per_page"
        :page="items.current_page"
        :loading="loading"
        :show-expand="showExpand"
        :expanded="expanded"
        hover
        @update:options="onUpdateOptions"
        @update:expanded="(val) => emit('update:expanded', val)"
        @click:row="(event, { item }) => emit('row-click', { item, event })"
      >
        <!-- Passthrough de slots de columna -->
        <template v-for="header in headers" :key="header.key" #[`item.${header.key}`]="slotProps">
          <slot :name="`item.${header.key}`" v-bind="slotProps">
            {{ slotProps.item[header.key] }}
          </slot>
        </template>

        <!-- Acciones -->
        <template v-if="canEdit || canDelete" #item.actions="{ item }">
          <slot name="item.actions" :item="item">
            <div class="d-flex justify-center ga-1">
              <v-btn
                v-if="canEdit"
                icon="mdi-pencil-outline"
                variant="text"
                size="small"
                color="primary"
                @click.stop="openEdit(item)"
              />
              <v-btn
                v-if="canDelete"
                icon="mdi-delete-outline"
                variant="text"
                size="small"
                color="error"
                @click.stop="handleDelete(item)"
              />
            </div>
          </slot>
        </template>

        <!-- Expanded row passthrough -->
        <template v-if="showExpand" #expanded-row="slotProps">
          <slot name="expanded-row" v-bind="slotProps" />
        </template>

        <!-- Empty state -->
        <template #no-data>
          <slot name="empty">
            <EmptyState :icon="emptyIcon" :title="tr(emptyText)" class="py-8" />
          </slot>
        </template>
      </v-data-table-server>

      <!-- Data Table (client-side / local) -->
      <v-data-table
        v-else
        :headers="computedHeaders"
        :items="tableItems"
        :items-per-page="15"
        hover
        @click:row="(event, { item }) => emit('row-click', { item, event })"
      >
        <!-- Passthrough de slots de columna -->
        <template v-for="header in headers" :key="header.key" #[`item.${header.key}`]="slotProps">
          <slot :name="`item.${header.key}`" v-bind="slotProps">
            {{ slotProps.item[header.key] }}
          </slot>
        </template>

        <!-- Acciones -->
        <template v-if="canEdit || canDelete" #item.actions="{ item }">
          <slot name="item.actions" :item="item">
            <div class="d-flex justify-center ga-1">
              <v-btn
                v-if="canEdit"
                icon="mdi-pencil-outline"
                variant="text"
                size="small"
                color="primary"
                @click.stop="openEdit(item)"
              />
              <v-btn
                v-if="canDelete"
                icon="mdi-delete-outline"
                variant="text"
                size="small"
                color="error"
                @click.stop="handleDelete(item)"
              />
            </div>
          </slot>
        </template>

        <!-- Empty state -->
        <template #no-data>
          <slot name="empty">
            <EmptyState :icon="emptyIcon" :title="tr(emptyText)" class="py-8" />
          </slot>
        </template>
      </v-data-table>
    </v-card-text>
  </v-card>

  <!-- Form Dialog -->
  <v-dialog v-model="dialogOpen" :max-width="formWidth" persistent>
    <v-card rounded="xl">
      <v-card-title class="text-h6 pa-4">
        {{ dialogTitle }}
      </v-card-title>

      <v-divider />

      <v-card-text class="pa-4">
        <slot name="form" :item="editingItem" :is-editing="!!editingItem" :close="closeDialog" />
      </v-card-text>

      <v-divider />

      <v-card-actions class="pa-4">
        <v-spacer />
        <v-btn variant="text" @click="closeDialog">Cancelar</v-btn>
        <!-- El botón Guardar lo maneja el slot #form con su propio useForm -->
      </v-card-actions>
    </v-card>
  </v-dialog>
</template>
