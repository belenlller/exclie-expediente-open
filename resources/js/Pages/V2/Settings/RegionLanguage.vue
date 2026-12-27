<script setup>
import { computed } from 'vue'
import { Head, useForm } from '@inertiajs/vue3'
import LayoutV2 from '@/Layouts/LayoutV2.vue'
import { useSnackbar } from '@/composables/useSnackbar'
import { useLocale } from '@/composables/useLocale'

const { tr } = useLocale()

const props = defineProps({
  preferences: { type: Object, required: true },
  options: { type: Object, required: true },
})

const snackbar = useSnackbar()

const form = useForm({
  preferred_language: props.preferences.preferred_language || 'es',
  preferred_region: props.preferences.preferred_region || 'MX',
})

const languageItems = computed(() => props.options.languages || [])
const regionItems = computed(() => props.options.regions || [])

function save() {
  form.patch(route('settings.region-language.update'), {
    preserveScroll: true,
    onSuccess: () => snackbar.showSuccess(tr('Preferencias actualizadas')),
  })
}
</script>

<template>
  <Head title="Región e Idioma" />
  <LayoutV2>
    <template #title>Region e idioma</template>

    <div class="mb-6">
      <h1 class="text-h5 font-weight-bold">Region e idioma</h1>
      <p class="text-body-2 text-medium-emphasis mt-1">
        Administra el idioma de la interfaz y define tu region.
      </p>
    </div>

    <v-card rounded="xl" elevation="0" border class="mb-4">
      <v-card-text class="pa-6">
        <v-form @submit.prevent="save">
          <div class="d-flex flex-column ga-5">
            <v-select
              v-model="form.preferred_language"
              :items="languageItems"
              item-title="label"
              item-value="value"
              label="Idioma"
              variant="outlined"
              hint="El sistema cambiara la interfaz visual al idioma seleccionado."
              persistent-hint
            />

            <v-select
              v-model="form.preferred_region"
              :items="regionItems"
              item-title="label"
              item-value="value"
              label="Region"
              variant="outlined"
              disabled
              hint="Proximamente activaremos ajustes por region para expediente y normativas."
              persistent-hint
            />

            <v-alert type="warning" variant="tonal" density="compact" rounded="lg">
              La region permanece inactiva por ahora; solo se guardara el idioma.
            </v-alert>

            <div class="d-flex justify-end">
              <v-btn
                color="primary"
                variant="flat"
                type="submit"
                :loading="form.processing"
              >
                Guardar preferencias
              </v-btn>
            </div>
          </div>
        </v-form>
      </v-card-text>
    </v-card>
  </LayoutV2>
</template>
