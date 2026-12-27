<script setup>
import { computed } from 'vue'
import { Head, useForm, usePage } from '@inertiajs/vue3'
import LayoutV2 from '@/Layouts/LayoutV2.vue'
import { useSnackbar } from '@/composables/useSnackbar'
import { useLocale } from '@/composables/useLocale'

const { tr } = useLocale()

const props = defineProps({
  catalog: { type: Array, default: () => [] },
  activeSpecialties: { type: Array, default: () => [] },
  defaultSpecialtyCode: { type: String, default: null },
})

const snackbar = useSnackbar()

const form = useForm({
  active_specialties: [...props.activeSpecialties],
  default_specialty_code: props.defaultSpecialtyCode,
})

function toggleSpecialty(code) {
  const idx = form.active_specialties.indexOf(code)
  if (idx >= 0) {
    form.active_specialties.splice(idx, 1)
    if (form.default_specialty_code === code) {
      form.default_specialty_code = null
    }
  } else {
    form.active_specialties.push(code)
  }
}

const activeOptions = computed(() =>
  props.catalog
    .filter((s) => form.active_specialties.includes(s.code))
    .map((s) => ({ title: tr(s.name), value: s.code })),
)

function save() {
  form.put(route('settings.specialties.update'), {
    preserveScroll: true,
    onSuccess: () => snackbar.showSuccess(tr('Especialidades actualizadas')),
    onError: () => snackbar.showError(tr('No se pudo guardar')),
  })
}
</script>

<template>
  <Head title="Especialidades" />
  <LayoutV2>
    <template #title>Especialidades</template>

    <h1 class="text-h5 font-weight-bold mb-6">Configurar Especialidades</h1>

    <!-- Active specialties -->
    <v-card rounded="xl" elevation="0" border class="mb-4">
      <v-card-title class="text-subtitle-1 font-weight-bold">Especialidades activas</v-card-title>
      <v-card-subtitle>Selecciona las especialidades que utilizas en tu practica clinica.</v-card-subtitle>
      <v-card-text class="pa-4">
        <v-row>
          <v-col
            v-for="specialty in catalog"
            :key="specialty.code"
            cols="12"
            md="6"
          >
            <v-card
              rounded="lg"
              :variant="form.active_specialties.includes(specialty.code) ? 'tonal' : 'outlined'"
              :color="form.active_specialties.includes(specialty.code) ? 'primary' : undefined"
              class="cursor-pointer"
              @click="toggleSpecialty(specialty.code)"
            >
              <v-card-text class="d-flex align-center ga-3 pa-3">
                <v-checkbox
                  :model-value="form.active_specialties.includes(specialty.code)"
                  hide-details
                  density="compact"
                  color="primary"
                  @click.stop
                  @update:model-value="toggleSpecialty(specialty.code)"
                />
                <div>
                  <div class="font-weight-medium">{{ tr(specialty.name) }}</div>
                  <div v-if="specialty.has_visual_module" class="text-caption text-info">
                    Modulo visual disponible
                  </div>
                </div>
              </v-card-text>
            </v-card>
          </v-col>
        </v-row>
      </v-card-text>
    </v-card>

    <!-- Default specialty -->
    <v-card rounded="xl" elevation="0" border class="mb-4">
      <v-card-title class="text-subtitle-1 font-weight-bold">Especialidad por defecto</v-card-title>
      <v-card-subtitle>Al crear una consulta nueva, se preseleccionara esta especialidad.</v-card-subtitle>
      <v-card-text class="pa-4">
        <v-select
          v-model="form.default_specialty_code"
          :items="activeOptions"
          item-title="title"
          item-value="value"
          variant="outlined"
          placeholder="Ninguna (seleccion manual)"
          clearable
          style="max-width: 400px"
        />
      </v-card-text>
    </v-card>

    <!-- Save -->
    <div class="d-flex justify-end">
      <v-btn
        color="primary"
        variant="flat"
        prepend-icon="mdi-check"
        :loading="form.processing"
        @click="save"
      >
        Guardar
      </v-btn>
    </div>
  </LayoutV2>
</template>
