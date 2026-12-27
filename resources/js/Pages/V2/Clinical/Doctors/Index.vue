<script setup>
import { ref } from 'vue'
import { Head, useForm } from '@inertiajs/vue3'
import LayoutV2 from '@/Layouts/LayoutV2.vue'
import CrudPage from '@/Components/V2/CrudPage.vue'
import { useSnackbar } from '@/composables/useSnackbar'
import { useLocale } from '@/composables/useLocale'

const { tr } = useLocale()

defineProps({
  doctors: { type: Array, default: () => [] },
})

const snackbar = useSnackbar()
const crudPage = ref(null)

const headers = [
  { title: tr('Nombre'), key: 'name', sortable: false },
  { title: tr('Cédula'), key: 'professional_license', width: 150 },
  { title: tr('Teléfono'), key: 'phone', width: 140 },
  { title: tr('Email'), key: 'email' },
]

const form = useForm({
  first_name: '',
  paternal_last_name: '',
  maternal_last_name: '',
  professional_license: '',
  specialty: '',
  phone: '',
  email: '',
})

function handleCreate() {
  form.reset()
  form.clearErrors()
}

function handleEdit({ item }) {
  form.first_name = item.first_name || ''
  form.paternal_last_name = item.paternal_last_name || ''
  form.maternal_last_name = item.maternal_last_name || ''
  form.professional_license = item.professional_license || ''
  form.specialty = item.specialty || ''
  form.phone = item.phone || ''
  form.email = item.email || ''
  form.clearErrors()
}

function handleSave(editingItem) {
  const isEditing = !!editingItem
  const url = isEditing
    ? route('clinical.doctors.update', editingItem.id)
    : route('clinical.doctors.store')

  form[isEditing ? 'put' : 'post'](url, {
    onSuccess: () => {
      crudPage.value?.closeDialog()
      snackbar.showSuccess(isEditing ? tr('Médico actualizado') : tr('Médico creado'))
    },
    onError: () => {
      snackbar.showError(tr('No se pudo guardar el médico'))
    },
  })
}

function handleDelete({ item }) {
  form.delete(route('clinical.doctors.destroy', item.id), {
    onSuccess: () => snackbar.showSuccess(tr('Médico eliminado')),
    onError: () => snackbar.showError(tr('No se pudo eliminar')),
  })
}
</script>

<template>
  <Head title="Directorio Médico" />
  <LayoutV2>
    <template #title>Médicos</template>

    <CrudPage
      ref="crudPage"
      title="Médicos"
      icon="mdi-doctor"
      :items="doctors"
      :headers="headers"
      :search-fields="['first_name', 'paternal_last_name', 'maternal_last_name', 'professional_license', 'email']"
      search-placeholder="Buscar por nombre, cédula o email..."
      create-label="Nuevo Médico"
      :form-title="(isEditing) => isEditing ? tr('Editar Médico') : tr('Nuevo Médico')"
      :form-width="600"
      empty-icon="mdi-doctor"
      empty-text="No hay médicos registrados"
      @create="handleCreate"
      @edit="handleEdit"
      @delete="handleDelete"
    >
      <template #item.name="{ item }">
        <div>
          <div class="font-weight-medium">
            {{ item.first_name }} {{ item.paternal_last_name }}
            <span v-if="item.maternal_last_name">{{ item.maternal_last_name }}</span>
          </div>
          <div v-if="item.specialty" class="text-caption text-medium-emphasis">{{ item.specialty }}</div>
        </div>
      </template>

      <template #form="{ item, isEditing, close }">
        <v-form @submit.prevent="handleSave(item)">
          <v-row dense>
            <v-col cols="12" sm="6">
              <v-text-field
                v-model="form.first_name"
                label="Nombre *"
                variant="outlined"
                :error-messages="form.errors.first_name"
              />
            </v-col>
            <v-col cols="12" sm="6">
              <v-text-field
                v-model="form.paternal_last_name"
                label="Apellido Paterno *"
                variant="outlined"
                :error-messages="form.errors.paternal_last_name"
              />
            </v-col>
            <v-col cols="12" sm="6">
              <v-text-field
                v-model="form.maternal_last_name"
                label="Apellido Materno"
                variant="outlined"
                :error-messages="form.errors.maternal_last_name"
              />
            </v-col>
            <v-col cols="12" sm="6">
              <v-text-field
                v-model="form.professional_license"
                label="Cédula Profesional"
                variant="outlined"
                :error-messages="form.errors.professional_license"
              />
            </v-col>
            <v-col cols="12" sm="6">
              <v-text-field
                v-model="form.specialty"
                label="Especialidad"
                variant="outlined"
                :error-messages="form.errors.specialty"
              />
            </v-col>
            <v-col cols="12" sm="6">
              <v-text-field
                v-model="form.phone"
                label="Teléfono"
                variant="outlined"
                :error-messages="form.errors.phone"
              />
            </v-col>
            <v-col cols="12">
              <v-text-field
                v-model="form.email"
                label="Email"
                type="email"
                variant="outlined"
                :error-messages="form.errors.email"
              />
            </v-col>
          </v-row>

          <div class="d-flex justify-end mt-2">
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
        </v-form>
      </template>
    </CrudPage>
  </LayoutV2>
</template>
