<template>
  <v-dialog v-model="dialogOpen" max-width="520" persistent>
    <v-card>
      <v-card-title class="d-flex align-center">
        <v-icon class="mr-2" :color="markColor">mdi-circle-medium</v-icon>
        <span v-if="isEdit">Editar marca dermatomal</span>
        <span v-else>Nueva marca dermatomal</span>
        <v-spacer />
        <v-btn icon="mdi-close" variant="text" size="small" @click="onCancel" />
      </v-card-title>

      <v-card-text>
        <!-- Dermatoma -->
        <div class="mb-3">
          <div class="text-caption text-grey">Dermatoma</div>
          <div class="d-flex align-center mt-1">
            <span v-if="form.dermatomeCode" class="text-h6 font-weight-bold mr-2">
              {{ form.dermatomeCode }}
            </span>
            <v-chip v-if="form.dermatomeRegion" size="small" :color="regionColor(form.dermatomeRegion)" variant="tonal">
              {{ form.dermatomeRegion }}
            </v-chip>
          </div>
          <!-- El selector manual SIEMPRE está disponible mientras no haya
               dermatoma asignado. Antes dependía de que el clic devolviera un
               color (`form.fillHex`): si tocabas una zona sin color detectable
               no había forma de asignar dermatoma y Guardar quedaba muerto. -->
          <div v-if="!form.dermatomeId" class="mt-2">
            <div class="text-caption text-medium-emphasis mb-1">
              Selecciona el dermatoma correspondiente al punto marcado:
            </div>
            <v-autocomplete
              v-model="form.dermatomeId"
              :items="catalogOptions"
              item-title="label"
              item-value="id"
              label="Dermatoma"
              density="compact"
              variant="outlined"
              hide-details
              autofocus
              no-data-text="Catálogo no disponible"
            />
          </div>
        </div>

        <!-- Side -->
        <div class="mb-3">
          <div class="text-caption text-grey mb-1">Lado</div>
          <v-select
            v-model="form.side"
            :items="OPCIONES_LADO"
            item-title="label"
            item-value="value"
            density="compact"
            variant="outlined"
            hide-details
          />
        </div>

        <!-- Pain level -->
        <div class="mb-3">
          <div class="d-flex align-center justify-space-between mb-1">
            <span class="text-caption text-grey">Nivel de dolor (0–10)</span>
            <v-chip :color="painLevelColor" size="small">{{ form.painLevel }}/10</v-chip>
          </div>
          <v-slider
            v-model="form.painLevel"
            :min="0"
            :max="10"
            :step="1"
            :color="painLevelColor"
            thumb-label="always"
            hide-details
          />
        </div>

        <!-- Pain type -->
        <div class="mb-3">
          <v-select
            v-model="form.painType"
            :items="painTypes"
            item-title="label"
            item-value="value"
            label="Tipo de dolor"
            density="compact"
            variant="outlined"
            hide-details
          />
        </div>

        <!-- Notes -->
        <v-textarea
          v-model="form.notes"
          label="Notas (opcional)"
          density="compact"
          variant="outlined"
          rows="2"
          auto-grow
          counter="500"
          maxlength="500"
          hide-details="auto"
        />
      </v-card-text>

      <v-card-actions>
        <v-btn
          v-if="isEdit"
          variant="text"
          color="error"
          prepend-icon="mdi-delete-outline"
          @click="emit('remove', props.initial)"
        >Quitar zona</v-btn>
        <v-spacer />
        <v-btn variant="text" @click="onCancel">Cancelar</v-btn>
        <v-btn
          color="primary"
          variant="flat"
          :disabled="!canSave"
          @click="onSave"
        >Guardar</v-btn>
      </v-card-actions>
    </v-card>
  </v-dialog>
</template>

<script setup>
import { computed, ref, watch } from 'vue'
import { useLocale } from '@/composables/useLocale'

const { tr, trEn } = useLocale()

const props = defineProps({
  modelValue: { type: Boolean, default: false },
  initial: { type: Object, default: null },   // when editing existing mark
  click: { type: Object, default: null },     // info from anatomy click
  catalog: { type: Array, default: () => [] },
  defaultColor: { type: String, default: '#f44336' },
})

const emit = defineEmits(['update:modelValue', 'save', 'cancel', 'remove'])

const dialogOpen = computed({
  get: () => props.modelValue,
  set: (v) => emit('update:modelValue', v),
})

const isEdit = computed(() => !!props.initial?.id)

const painTypes = [
  { value: 'urente', label: tr('Urente (ardoroso)') },
  { value: 'punzante', label: tr('Punzante') },
  { value: 'electrico', label: tr('Eléctrico (parestésico)') },
  { value: 'sordo', label: tr('Sordo') },
  { value: 'opresivo', label: tr('Opresivo') },
  { value: 'tirante', label: tr('Tirante') },
  { value: 'pulsante', label: tr('Pulsante') },
  { value: 'lacerante', label: tr('Lacerante') },
  { value: 'frio', label: tr('Frío') },
  { value: 'hormigueo', label: tr('Hormigueo') },
  { value: 'otro', label: tr('Otro (describe en notas)') },
]

// Los 9 valores del enum `side`. Los cuatro lateralizados (left_anterior…)
// eran inalcanzables desde la UI anterior porque no se guardaba lateralidad;
// ahora el overlay la aporta y se prellenan solos.
const OPCIONES_LADO = [
  { value: 'left_anterior', label: tr('Izquierdo · anterior') },
  { value: 'right_anterior', label: tr('Derecho · anterior') },
  { value: 'left_posterior', label: tr('Izquierdo · posterior') },
  { value: 'right_posterior', label: tr('Derecho · posterior') },
  { value: 'left', label: tr('Izquierdo') },
  { value: 'right', label: tr('Derecho') },
  { value: 'anterior', label: trEn('anatomia')('Anterior') },
  { value: 'posterior', label: trEn('anatomia')('Posterior') },
  { value: 'both', label: tr('Bilateral') },
]

const catalogOptions = computed(() =>
  props.catalog.map(d => ({ id: d.id, label: `${d.code} — ${d.description || d.region}` }))
)

const form = ref({
  dermatomeId: null,
  dermatomeCode: null,
  dermatomeRegion: null,
  fillHex: null,
  side: 'both',
  color: props.defaultColor,
  painLevel: 5,
  painType: 'sordo',
  notes: '',
})

watch(() => [props.modelValue, props.initial, props.click, props.catalog], () => {
  if (!props.modelValue) return
  if (props.initial) {
    form.value = {
      dermatomeId: props.initial.dermatome_id,
      dermatomeCode: props.initial.dermatome?.code || null,
      dermatomeRegion: props.initial.dermatome?.region || null,
      fillHex: null,
      side: props.initial.side || 'both',
      color: props.initial.color || props.defaultColor,
      painLevel: props.initial.pain_level ?? 5,
      painType: props.initial.pain_type || 'sordo',
      notes: props.initial.notes || '',
    }
  } else if (props.click) {
    // Resolve dermatome from click info
    let dermId = null
    let code = props.click.code || null
    let region = props.click.region || null
    if (code) {
      const found = props.catalog.find(d => d.code === code)
      if (found) dermId = found.id
    }
    form.value = {
      dermatomeId: dermId,
      dermatomeCode: code,
      dermatomeRegion: region,
      fillHex: props.click.fill || null,
      side: props.click.side || 'both',
      color: props.defaultColor,
      painLevel: 5,
      painType: 'sordo',
      notes: '',
    }
  }
}, { immediate: true })

const canSave = computed(() => !!form.value.dermatomeId && form.value.painLevel != null && !!form.value.painType)
const markColor = computed(() => form.value.color || props.defaultColor)

const painLevelColor = computed(() => {
  const p = form.value.painLevel
  if (p <= 2) return 'success'
  if (p <= 4) return 'info'
  if (p <= 6) return 'warning'
  if (p <= 8) return 'orange-darken-2'
  return 'error'
})

const regionColor = (r) => ({
  trigeminal: 'pink-lighten-1',
  cervical: 'red-lighten-1',
  toracic: 'green-lighten-1',
  lumbar: 'cyan',
  sacro: 'deep-purple-lighten-1',
}[r] || 'grey')

const onSave = () => {
  if (!canSave.value) return
  emit('save', {
    id: props.initial?.id || null,
    dermatome_id: form.value.dermatomeId,
    side: form.value.side,
    color: form.value.color,
    pain_level: form.value.painLevel,
    pain_type: form.value.painType,
    notes: form.value.notes || null,
    // UI helpers
    dermatome_code: form.value.dermatomeCode,
    dermatome_region: form.value.dermatomeRegion,
  })
  emit('update:modelValue', false)
}

const onCancel = () => {
  emit('cancel')
  emit('update:modelValue', false)
}
</script>
