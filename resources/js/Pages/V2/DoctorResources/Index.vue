<script setup>
import { ref, computed } from 'vue'
import { Head, router } from '@inertiajs/vue3'
import LayoutV2 from '@/Layouts/LayoutV2.vue'
import CrudPage from '@/Components/V2/CrudPage.vue'
import { useSnackbar } from '@/composables/useSnackbar'
import { useConfirmDialog } from '@/composables/useConfirmDialog'
import { useLocale } from '@/composables/useLocale'

const { tr } = useLocale()

defineOptions({ layout: LayoutV2 })

const props = defineProps({
  resources: Object,
  categories: Object,
  filters: Object,
})

const { showSuccess, showError } = useSnackbar()
const { confirmDelete } = useConfirmDialog()
const crudPage = ref(null)

// Opciones de categoría para el filtro
const selectedCategory = ref(props.filters?.category || 'all')
const categoryOptions = computed(() => [
  { title: tr('Todas las categorías'), value: 'all' },
  ...Object.entries(props.categories).map(([key, label]) => ({
    title: label,
    value: key,
  })),
])

// Mapeo de categorías a colores Vuetify
const categoryColorMap = {
  diet: 'success',
  recommendation: 'info',
  format: 'warning',
  template: 'secondary',
  indication: 'primary',
  letter: 'primary',
  other: 'default',
}

const getCategoryLabel = (category) => props.categories[category] || category
const getCategoryColor = (category) => categoryColorMap[category] || 'default'

// Headers de la tabla
const headers = [
  { title: tr('Nombre'), key: 'name', sortable: true },
  { title: tr('Categoría'), key: 'category', sortable: true, width: 160 },
  { title: tr('Creado por'), key: 'user.name', sortable: true, width: 160 },
  { title: tr('Usos'), key: 'usage_count', sortable: true, width: 80, align: 'center' },
  { title: tr('Tipo'), key: 'file_id', sortable: false, width: 80, align: 'center' },
  { title: tr('Acciones'), key: 'actions', sortable: false, width: 180, align: 'center' },
]

// Filtro por categoría
function onCategoryChange(value) {
  selectedCategory.value = value
  router.get(route('v2.clinical.doctor-resources.index'), {
    search: crudPage.value?.search || '',
    category: value === 'all' ? undefined : value,
  }, { preserveState: true, preserveScroll: true })
}

// Acciones
function viewResource(resource) {
  router.visit(route('v2.clinical.doctor-resources.show', resource.id))
}

function editResource(resource) {
  router.visit(route('v2.clinical.doctor-resources.edit', resource.id))
}

function downloadResource(resource) {
  if (resource.file_id) {
    window.open(route('files.download', resource.file_id), '_blank')
  }
}

async function deleteResource(resource) {
  const confirmed = await confirmDelete(resource.name)
  if (!confirmed) return

  router.delete(route('clinical.doctor-resources.destroy', resource.id), {
    onSuccess: () => showSuccess(tr('Recurso eliminado')),
    onError: () => showError(tr('No se pudo eliminar el recurso')),
  })
}
</script>

<template>
  <Head title="Archivos Médico" />

  <CrudPage
    ref="crudPage"
    title="Archivos Médico"
    :items="resources"
    :headers="headers"
    :filters="filters"
    route-name="v2.clinical.doctor-resources.index"
    create-label="Nuevo Recurso"
    icon="mdi-folder-heart"
    empty-text="No se encontraron recursos médicos"
    empty-icon="mdi-folder-open"
    search-placeholder="Buscar por nombre..."
    :can-create="true"
    :can-edit="false"
    :can-delete="false"
    @create="router.visit(route('v2.clinical.doctor-resources.create'))"
  >
    <!-- Filtro de categoría -->
    <template #filters>
      <v-select
        v-model="selectedCategory"
        :items="categoryOptions"
        item-title="title"
        item-value="value"
        variant="outlined"
        density="compact"
        hide-details
        rounded="lg"
        class="mb-4"
        style="max-width: 260px"
        @update:model-value="onCategoryChange"
      />
    </template>

    <!-- Columna: Nombre + descripción -->
    <template #item.name="{ item }">
      <div>
        <span class="font-weight-medium">{{ item.name }}</span>
        <div v-if="item.description" class="text-caption text-medium-emphasis text-truncate" style="max-width: 300px">
          {{ item.description }}
        </div>
      </div>
    </template>

    <!-- Columna: Categoría con chip clickeable -->
    <template #item.category="{ item }">
      <v-chip
        size="small"
        :color="getCategoryColor(item.category)"
        variant="tonal"
        class="cursor-pointer"
        @click.stop="onCategoryChange(item.category)"
      >
        {{ getCategoryLabel(item.category) }}
      </v-chip>
    </template>

    <!-- Columna: Tipo (archivo/texto) -->
    <template #item.file_id="{ item }">
      <v-icon
        :icon="item.file_id ? 'mdi-file-pdf-box' : 'mdi-file-edit'"
        :color="item.file_id ? 'error' : 'info'"
        size="24"
      />
    </template>

    <!-- Columna: Usos -->
    <template #item.usage_count="{ item }">
      <span class="font-weight-bold">{{ item.usage_count }}</span>
    </template>

    <!-- Columna: Acciones custom -->
    <template #item.actions="{ item }">
      <div class="d-flex justify-center ga-1">
        <v-btn
          icon="mdi-eye-outline"
          variant="text"
          size="small"
          color="info"
          @click.stop="viewResource(item)"
        >
          <v-icon>mdi-eye-outline</v-icon>
          <v-tooltip activator="parent" location="top">Ver detalle</v-tooltip>
        </v-btn>
        <v-btn
          icon="mdi-download"
          variant="text"
          size="small"
          :disabled="!item.file_id"
          @click.stop="downloadResource(item)"
        >
          <v-icon>mdi-download</v-icon>
          <v-tooltip activator="parent" location="top">Descargar</v-tooltip>
        </v-btn>
        <v-btn
          icon="mdi-pencil-outline"
          variant="text"
          size="small"
          color="warning"
          @click.stop="editResource(item)"
        >
          <v-icon>mdi-pencil-outline</v-icon>
          <v-tooltip activator="parent" location="top">Editar</v-tooltip>
        </v-btn>
        <v-btn
          icon="mdi-delete-outline"
          variant="text"
          size="small"
          color="error"
          @click.stop="deleteResource(item)"
        >
          <v-icon>mdi-delete-outline</v-icon>
          <v-tooltip activator="parent" location="top">Eliminar</v-tooltip>
        </v-btn>
      </div>
    </template>
  </CrudPage>

  <!-- Leyenda -->
  <div class="d-flex ga-4 mt-4 text-caption text-medium-emphasis">
    <div class="d-flex align-center ga-2">
      <v-icon icon="mdi-file-pdf-box" color="error" size="18" />
      <span>Archivo PDF</span>
    </div>
    <div class="d-flex align-center ga-2">
      <v-icon icon="mdi-file-edit" color="info" size="18" />
      <span>Texto editable</span>
    </div>
  </div>
</template>
