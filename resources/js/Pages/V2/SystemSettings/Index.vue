<script setup>
import { ref } from 'vue'
import { Head, useForm } from '@inertiajs/vue3'
import LayoutV2 from '@/Layouts/LayoutV2.vue'
import CrudPage from '@/Components/V2/CrudPage.vue'
import { useSnackbar } from '@/composables/useSnackbar'
import { useLocale } from '@/composables/useLocale'

const { tr } = useLocale()

const props = defineProps({
  settings: { type: Object, required: true },
  filters: { type: Object, default: () => ({}) },
})

const snackbar = useSnackbar()
const crudPage = ref(null)

const headers = [
  { title: tr('Clave'), key: 'key' },
  { title: tr('Valor'), key: 'value', width: 300 },
  { title: tr('Categoría'), key: 'category', width: 140 },
]

const form = useForm({
  key: '',
  value: '',
  type: 'string',
  description: '',
  category: 'general',
  is_encrypted: false,
})

function handleEdit({ item }) {
  form.key = item.key
  form.value = item.raw_value ?? item.value
  form.type = item.type
  form.description = item.description
  form.category = item.category
  form.is_encrypted = !!item.is_encrypted
  form.clearErrors()
}

function handleSave(editingItem) {
  form.put(route('admin.settings.update', form.key), {
    onSuccess: () => {
      crudPage.value?.closeDialog()
      snackbar.showSuccess(tr('Configuración actualizada'))
    },
    onError: () => {
      snackbar.showError(tr('No se pudo guardar'))
    },
  })
}

function getValueDisplay(item) {
  if (item.is_encrypted) return '••••••••'
  if (item.type === 'boolean') return item.value === '1' || item.value === true ? tr('Verdadero') : tr('Falso')
  return item.value
}
</script>

<template>
  <Head title="Configuración del Sistema" />
  <LayoutV2>
    <template #title>Configuración del Sistema</template>

    <CrudPage
      ref="crudPage"
      title="Configuración"
      icon="mdi-cog"
      :items="settings"
      :headers="headers"
      route-name="v2.admin.settings.index"
      :filters="filters"
      search-placeholder="Buscar configuración..."
      :can-create="false"
      :can-delete="false"
      form-title="Editar Configuración"
      :form-width="560"
      empty-icon="mdi-cog-off"
      empty-text="No se encontraron configuraciones"
      @edit="handleEdit"
    >
      <template #item.key="{ item }">
        <div>
          <span class="font-weight-bold" style="font-family: monospace; font-size: 0.875rem">{{ item.key }}</span>
          <div v-if="item.description" class="text-caption text-medium-emphasis mt-1">{{ item.description }}</div>
        </div>
      </template>

      <template #item.value="{ item }">
        <span class="text-body-2" style="word-break: break-all">{{ getValueDisplay(item) }}</span>
      </template>

      <template #item.category="{ item }">
        <v-chip size="small" variant="tonal" color="info">{{ item.category }}</v-chip>
      </template>

      <template #form="{ item, isEditing, close }">
        <v-form @submit.prevent="handleSave(item)">
          <div class="d-flex flex-column ga-4">
            <v-text-field
              v-model="form.key"
              label="Clave"
              variant="outlined"
              disabled
              bg-color="grey-lighten-4"
            />

            <template v-if="form.type === 'boolean'">
              <v-radio-group v-model="form.value" label="Valor" inline>
                <v-radio label="Verdadero" :value="true" />
                <v-radio label="Falso" :value="false" />
              </v-radio-group>
            </template>

            <v-textarea
              v-else-if="form.type === 'json' || form.type === 'string'"
              v-model="form.value"
              label="Valor"
              variant="outlined"
              rows="5"
              :error-messages="form.errors.value"
            />

            <v-text-field
              v-else
              v-model="form.value"
              label="Valor"
              variant="outlined"
              :error-messages="form.errors.value"
            />

            <v-textarea
              v-model="form.description"
              label="Descripción"
              variant="outlined"
              rows="2"
              :error-messages="form.errors.description"
            />

            <div class="d-flex justify-end">
              <v-btn
                color="primary"
                variant="flat"
                type="submit"
                :loading="form.processing"
                prepend-icon="mdi-content-save"
              >
                Guardar
              </v-btn>
            </div>
          </div>
        </v-form>
      </template>
    </CrudPage>
  </LayoutV2>
</template>
