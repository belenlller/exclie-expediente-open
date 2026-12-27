<script setup>
import { Head, useForm } from '@inertiajs/vue3'
import LayoutV2 from '@/Layouts/LayoutV2.vue'
import { useSnackbar } from '@/composables/useSnackbar'
import { useLocale } from '@/composables/useLocale'
import { computed, ref, watch } from 'vue'

const props = defineProps({
  currentLanguage: { type: String, default: 'es' },
  currentRegion: { type: String, default: 'MX' },
  currentTimezone: { type: String, default: 'America/Chihuahua' },
  // Lo calcula el servidor con el mismo criterio con que guarda (canConfigureOrganization).
  canChangeTimezone: { type: Boolean, default: false },
  languages: { type: Array, default: () => [] },
  regions: { type: Array, default: () => [] },
  timezones: { type: Array, default: () => [] },
  allRegionTimezones: { type: Object, default: () => ({}) },
})

const snackbar = useSnackbar()
const { tr } = useLocale()

// Aviso de error que devuelve el servidor (flash.error); se queda visible hasta cerrarlo o volver a guardar.
const serverError = ref(null)

const form = useForm({
  preferred_language: props.currentLanguage,
  preferred_region: props.currentRegion,
  organization_timezone: props.currentTimezone,
})

// El idioma y la región son del usuario; la zona es de toda la organización. La zona solo viaja si quien guarda puede
// cambiarla y la cambió: así guardar el idioma o la región nunca toca la zona (ni pisa la que otra persona haya puesto
// mientras esta pantalla estaba abierta).
form.transform((data) => {
  if (props.canChangeTimezone && data.organization_timezone !== props.currentTimezone) return data
  return { preferred_language: data.preferred_language, preferred_region: data.preferred_region }
})

// Filter regions based on selected language
const filteredRegions = computed(() => {
  return props.regions.filter(r => r.lang === form.preferred_language)
})

// Zonas de la región elegida
const regionTimezones = computed(() => {
  const regionTzs = props.allRegionTimezones[form.preferred_region]
  if (regionTzs && regionTzs.length > 0) return regionTzs
  // Fallback: find the default tz from regions list
  const region = props.regions.find(r => r.value === form.preferred_region)
  if (region) return [{ value: region.default_timezone, label: region.label }]
  return [{ value: 'America/Mexico_City', label: tr('Default') }]
})

// Nombre legible de cada zona conocida, de cualquier región.
const timezoneLabels = computed(() => {
  const labels = {}
  for (const list of Object.values(props.allRegionTimezones)) {
    for (const tz of list) labels[tz.value] ??= tz.label
  }
  return labels
})

// La zona guardada y la elegida siempre están en la lista, aunque la región del usuario sea otra: cambiar de región no
// cambia la zona de la organización.
const availableTimezones = computed(() => {
  const list = [...regionTimezones.value]
  for (const tz of [form.organization_timezone, props.currentTimezone]) {
    if (tz && !list.some(t => t.value === tz)) list.unshift({ value: tz, label: timezoneLabels.value[tz] ?? tz })
  }
  return list
})

// Solo cuando la zona actual es de la región elegida: a quien solo cambió su idioma no se le invita a mover la zona.
const hasMultipleTimezones = computed(() => props.canChangeTimezone
  && regionTimezones.value.length > 1
  && regionTimezones.value.some(t => t.value === form.organization_timezone))

// When language changes, auto-select first region of that language (la región es del usuario; la zona no se toca)
watch(() => form.preferred_language, (newLang) => {
  const firstRegion = props.regions.find(r => r.lang === newLang)
  if (firstRegion) {
    form.preferred_region = firstRegion.value
  }
})

function save() {
  serverError.value = null
  form.patch(route('settings.locale.update'), {
    preserveScroll: true,
    onSuccess: (page) => {
      // El servidor guarda lo personal y puede rechazar la zona (sin permiso): lo dice en flash.error.
      const error = page?.props?.flash?.error
      if (error) {
        serverError.value = error
        // La zona vuelve a la que de verdad tiene la organización; useForm toma estos datos como los guardados.
        form.organization_timezone = page.props.currentTimezone ?? props.currentTimezone
        return
      }
      snackbar.showSuccess(tr('Preferencias actualizadas correctamente.'))
      setTimeout(() => window.location.reload(), 500)
    },
  })
}
</script>

<template>
  <Head title="Idioma y Región" />
  <LayoutV2>
    <template #title>{{ tr('Idioma y Región') }}</template>

    <div class="mb-6">
      <h1 class="text-h5 font-weight-bold">{{ tr('Idioma y Región') }}</h1>
      <p class="text-body-2 text-medium-emphasis mt-1">
        {{ tr('Configura el idioma, región y zona horaria de tu consultorio.') }}
      </p>
    </div>

    <!-- Idioma -->
    <v-card rounded="xl" elevation="0" border class="mb-4">
      <v-card-title class="text-subtitle-1 font-weight-bold">
        <v-icon start>mdi-translate</v-icon>
        {{ tr('Idioma de la Interfaz') }}
      </v-card-title>
      <v-card-text class="pa-4">
        <v-select
          v-model="form.preferred_language"
          :items="languages"
          item-title="label"
          item-value="value"
          :label="tr('Idioma')"
          variant="outlined"
          style="max-width: 400px"
          :hint="tr('Define el idioma de la interfaz del sistema.')"
          persistent-hint
          :error-messages="form.errors.preferred_language"
        />
      </v-card-text>
    </v-card>

    <!-- Región -->
    <v-card rounded="xl" elevation="0" border class="mb-4">
      <v-card-title class="text-subtitle-1 font-weight-bold">
        <v-icon start>mdi-earth</v-icon>
        {{ tr('Región') }}
      </v-card-title>
      <v-card-text class="pa-4">
        <v-autocomplete
          v-model="form.preferred_region"
          :items="filteredRegions"
          item-title="label"
          item-value="value"
          :label="tr('País o Región')"
          variant="outlined"
          style="max-width: 400px"
          :hint="tr('Define formatos de fecha, moneda y unidades.')"
          persistent-hint
          :error-messages="form.errors.preferred_region"
        />
      </v-card-text>
    </v-card>

    <!-- Zona Horaria -->
    <v-card rounded="xl" elevation="0" border class="mb-4">
      <v-card-title class="text-subtitle-1 font-weight-bold">
        <v-icon start>mdi-clock-outline</v-icon>
        {{ tr('Zona Horaria del Consultorio') }}
      </v-card-title>
      <v-card-text class="pa-4">
        <v-select
          v-model="form.organization_timezone"
          :items="availableTimezones"
          item-title="label"
          item-value="value"
          :label="tr('Zona Horaria')"
          variant="outlined"
          style="max-width: 400px"
          :disabled="!canChangeTimezone"
          :hint="canChangeTimezone
            ? tr('Horario que usa tu agenda, citas y reportes. Aplica a todo tu equipo.')
            : tr('Aplica a todo tu equipo. Solo la cambia el personal clínico de tu organización o quien la administra.')"
          persistent-hint
          :error-messages="form.errors.organization_timezone"
        />

        <v-alert
          v-if="hasMultipleTimezones"
          type="info"
          variant="tonal"
          density="compact"
          class="mt-4"
          style="max-width: 400px"
        >
          {{ tr('Este país tiene múltiples zonas horarias. Selecciona la de tu consultorio.') }}
        </v-alert>
      </v-card-text>
    </v-card>

    <!-- Error del servidor (p. ej. zona horaria sin permiso): lo personal sí se guardó y el aviso lo dice -->
    <v-alert
      v-if="serverError"
      type="error"
      variant="tonal"
      rounded="xl"
      class="mb-4"
      closable
      @click:close="serverError = null"
    >
      {{ serverError }}
    </v-alert>

    <!-- Guardar -->
    <div class="d-flex justify-end mb-4">
      <v-btn
        color="primary"
        variant="flat"
        size="large"
        prepend-icon="mdi-check"
        :loading="form.processing"
        :disabled="!form.isDirty"
        @click="save"
      >
        {{ tr('Guardar Preferencias') }}
      </v-btn>
    </div>

    <!-- Nota -->
    <v-alert type="info" variant="tonal" rounded="xl">
      <v-alert-title class="text-subtitle-2 font-weight-bold">{{ tr('Nota sobre la localizacion') }}</v-alert-title>
      {{ tr('La localizacion afecta la interfaz del sistema. Los documentos medicos y reportes siempre se generan en espanol (es) como idioma base del expediente clinico.') }}
    </v-alert>
  </LayoutV2>
</template>
