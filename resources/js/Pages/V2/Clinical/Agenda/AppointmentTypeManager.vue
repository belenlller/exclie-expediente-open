<script setup>
import { ref, nextTick } from 'vue'
import { useSnackbar } from '@/composables/useSnackbar'
import { useConfirmDialog } from '@/composables/useConfirmDialog'
import { useLocale } from '@/composables/useLocale'

const { tr } = useLocale()

const props = defineProps({
  modelValue: { type: Array, default: () => [] },
})

const emit = defineEmits(['update:modelValue', 'draggable-init'])

const snackbar = useSnackbar()
const confirm = useConfirmDialog()

const showDialog = ref(false)
const saving = ref(false)
const errors = ref({})
const typeForm = ref({ name: '', color: '#3788d8', duration: 30 })

function openDialog() {
  typeForm.value = { name: '', color: '#3788d8', duration: 30 }
  errors.value = {}
  showDialog.value = true
}

function closeDialog() {
  showDialog.value = false
  typeForm.value = { name: '', color: '#3788d8', duration: 30 }
  errors.value = {}
}

function saveType() {
  errors.value = {}
  saving.value = true

  axios.post(route('clinical.appointment-types.store'), typeForm.value)
    .then(response => {
      snackbar.showSuccess(response.data.message)
      const updated = [...props.modelValue, response.data.type]
      emit('update:modelValue', updated)
      closeDialog()
      nextTick(() => emit('draggable-init'))
    })
    .catch(error => {
      if (error.response?.status === 422) errors.value = error.response.data.errors || {}
      snackbar.showError(tr('Error al crear el tipo de cita'))
    })
    .finally(() => { saving.value = false })
}

async function deleteType(type) {
  const ok = await confirm.confirmDelete(type.name)
  if (!ok) return

  axios.delete(route('clinical.appointment-types.destroy', type.id))
    .then(response => {
      snackbar.showSuccess(response.data.message)
      const updated = props.modelValue.filter(t => t.id !== type.id)
      emit('update:modelValue', updated)
    })
    .catch(error => {
      snackbar.showError(error.response?.data?.message || tr('Error al eliminar el tipo'))
    })
}
</script>

<template>
  <v-card rounded="xl" elevation="0" border class="h-100 d-flex flex-column">
    <v-card-title class="d-flex align-center justify-space-between pa-4">
      <span class="text-subtitle-1 font-weight-bold">Citas</span>
      <v-btn icon="mdi-plus" size="small" color="success" variant="tonal" @click="openDialog" />
    </v-card-title>

    <v-divider />

    <slot name="mini-calendar" />

    <div class="pa-4 pt-2 flex-grow-1">
      <p class="text-caption text-medium-emphasis mb-3">
        Arrastre de la lista al calendario para planear sus proximas citas.
      </p>

      <div class="draggable-types-container d-flex flex-column ga-2">
        <div
          v-for="type in modelValue"
          :key="type.id"
          :data-type-id="type.id"
          :data-type-name="type.name"
          :data-type-color="type.color"
          :data-type-duration="type.duration"
          class="draggable-type d-flex align-center justify-space-between pa-2 rounded"
          style="cursor: move"
        >
          <div class="d-flex align-center ga-2">
            <div class="rounded-circle" :style="{ backgroundColor: type.color, width: '16px', height: '16px' }" />
            <span class="text-body-2">{{ type.name }}</span>
          </div>
          <v-btn icon="mdi-delete" size="x-small" variant="text" color="error" @click="deleteType(type)" />
        </div>
      </div>
    </div>
  </v-card>

  <!-- Type Dialog -->
  <v-dialog v-model="showDialog" max-width="400" persistent>
    <v-card rounded="xl">
      <v-card-title class="text-h6">Nueva clase de evento</v-card-title>
      <v-card-text class="pa-4">
        <v-text-field
          v-model="typeForm.name"
          label="Nombre de la clase"
          variant="outlined"
          density="compact"
          placeholder="Ej: Consulta de primera vez"
          :error-messages="errors.name"
          class="mb-3"
        />
        <div class="d-flex align-center ga-3 mb-3">
          <label class="text-body-2">Color</label>
          <input
            type="color"
            v-model="typeForm.color"
            style="width: 48px; height: 36px; border: none; cursor: pointer; border-radius: 4px"
          />
        </div>
        <v-text-field
          v-model.number="typeForm.duration"
          label="Duracion (minutos)"
          type="number"
          variant="outlined"
          density="compact"
          :min="5"
          :max="480"
          :step="5"
        />
      </v-card-text>
      <v-card-actions class="pa-4 pt-0">
        <v-spacer />
        <v-btn variant="text" @click="closeDialog">Cerrar</v-btn>
        <v-btn color="success" variant="flat" :loading="saving" @click="saveType">Guardar</v-btn>
      </v-card-actions>
    </v-card>
  </v-dialog>
</template>
