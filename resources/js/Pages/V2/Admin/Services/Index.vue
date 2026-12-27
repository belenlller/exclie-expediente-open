<script setup>
import { ref } from 'vue'
import { Head, useForm, router } from '@inertiajs/vue3'
import LayoutV2 from '@/Layouts/LayoutV2.vue'
import CrudPage from '@/Components/V2/CrudPage.vue'
import { useSnackbar } from '@/composables/useSnackbar'
import { useLocale } from '@/composables/useLocale'

const { tr } = useLocale()

const props = defineProps({
  services: { type: Object, required: true },
  filters: { type: Object, default: () => ({}) },
})

const snackbar = useSnackbar()
const crudPage = ref(null)
const selectedType = ref(props.filters?.type || null)

const headers = [
  { title: tr('Código'), key: 'code', width: 120 },
  { title: tr('Nombre'), key: 'name' },
  { title: tr('Tipo'), key: 'type', width: 130 },
  { title: tr('Precio'), key: 'price', width: 140, align: 'end' },
]

const form = useForm({
  name: '',
  type: 'service',
  price: 0,
  code: '',
})

function handleCreate() {
  form.reset()
  form.clearErrors()
}

function handleEdit({ item }) {
  form.name = item.name || ''
  form.type = item.type || 'service'
  form.price = item.price || 0
  form.code = item.code || ''
  form.clearErrors()
}

function handleSave(editingItem) {
  const isEditing = !!editingItem
  const url = isEditing
    ? route('admin.services.update', editingItem.id)
    : route('admin.services.store')

  form[isEditing ? 'put' : 'post'](url, {
    onSuccess: () => {
      crudPage.value?.closeDialog()
      snackbar.showSuccess(isEditing ? tr('Servicio actualizado') : tr('Servicio creado'))
    },
    onError: () => {
      snackbar.showError(tr('No se pudo guardar el servicio'))
    },
  })
}

function handleDelete({ item }) {
  router.delete(route('admin.services.destroy', item.id), {
    onSuccess: () => snackbar.showSuccess(tr('Servicio eliminado')),
    onError: () => snackbar.showError(tr('No se pudo eliminar')),
  })
}

function onTypeChange(val) {
  router.get(route('v2.admin.services.index'), {
    search: crudPage.value?.search || undefined,
    type: val || undefined,
  }, { preserveState: true, preserveScroll: true })
}

function formatPrice(value) {
  return new Intl.NumberFormat('es-MX', { style: 'currency', currency: 'MXN' }).format(value)
}
</script>

<template>
  <Head title="Servicios" />
  <LayoutV2>
    <template #title>Catálogo de Servicios</template>

    <CrudPage
      ref="crudPage"
      title="Servicios"
      icon="mdi-medical-bag"
      :items="services"
      :headers="headers"
      route-name="v2.admin.services.index"
      :filters="filters"
      search-placeholder="Buscar por nombre o código..."
      create-label="Nuevo Servicio"
      :form-title="(isEditing) => isEditing ? tr('Editar Servicio') : tr('Nuevo Servicio')"
      :form-width="500"
      empty-icon="mdi-medical-bag"
      empty-text="No se encontraron servicios"
      @create="handleCreate"
      @edit="handleEdit"
      @delete="handleDelete"
    >
      <template #filters>
        <v-select
          v-model="selectedType"
          :items="[{ title: tr('Servicio'), value: 'service' }, { title: tr('Producto'), value: 'product' }]"
          label="Tipo"
          variant="outlined"
          density="compact"
          hide-details
          clearable
          rounded="lg"
          style="max-width: 200px"
          class="mb-4"
          @update:model-value="onTypeChange"
        />
      </template>

      <template #item.code="{ item }">
        <span class="text-body-2" style="font-family: monospace">{{ item.code || '—' }}</span>
      </template>

      <template #item.type="{ item }">
        <v-chip
          :color="item.type === 'service' ? 'primary' : 'success'"
          size="small"
          variant="tonal"
        >
          {{ item.type === 'service' ? 'Servicio' : 'Producto' }}
        </v-chip>
      </template>

      <template #item.price="{ item }">
        <span class="font-weight-medium">{{ formatPrice(item.price) }}</span>
      </template>

      <template #form="{ item, isEditing, close }">
        <v-form @submit.prevent="handleSave(item)">
          <div class="d-flex flex-column ga-4">
            <v-text-field
              v-model="form.name"
              label="Nombre"
              placeholder="Ej: Consulta General"
              variant="outlined"
              :error-messages="form.errors.name"
            />

            <v-select
              v-model="form.type"
              :items="[{ title: tr('Servicio'), value: 'service' }, { title: tr('Producto'), value: 'product' }]"
              label="Tipo"
              variant="outlined"
              :error-messages="form.errors.type"
            />

            <v-text-field
              v-model.number="form.price"
              label="Precio (MXN)"
              type="number"
              min="0"
              step="0.01"
              variant="outlined"
              prefix="$"
              :error-messages="form.errors.price"
            />

            <v-text-field
              v-model="form.code"
              label="Código / SKU"
              placeholder="Ej: CONS-001"
              variant="outlined"
              hint="Opcional"
              persistent-hint
              :error-messages="form.errors.code"
            />

            <div class="d-flex justify-end">
              <v-btn
                color="primary"
                variant="flat"
                type="submit"
                :loading="form.processing"
                prepend-icon="mdi-content-save"
              >
                {{ isEditing ? 'Actualizar' : 'Guardar' }}
              </v-btn>
            </div>
          </div>
        </v-form>
      </template>
    </CrudPage>
  </LayoutV2>
</template>
