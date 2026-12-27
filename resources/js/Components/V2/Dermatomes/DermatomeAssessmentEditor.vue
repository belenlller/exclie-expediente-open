<script setup>
/**
 * Superficie de edición de UNA evaluación en borrador.
 *
 * En escritorio muestra las dos vistas a la vez (anterior y posterior), que es
 * como explora un neurólogo. En móvil alterna con un toggle.
 *
 * Aquí vive la nota general de la evaluación: la columna existía en la base de
 * datos, estaba validada y la Action ya la persistía, pero ninguna pantalla la
 * enviaba nunca — por eso no se podían escribir notas del mapa completo.
 */
import { ref, computed, watch } from 'vue'
import { useDisplay } from 'vuetify'
import axios from 'axios'
import DermatomeBodyMap from './DermatomeBodyMap.vue'
import DermatomeMarkList from './DermatomeMarkList.vue'
import { useSnackbar } from '@/composables/useSnackbar'
import { useLocale } from '@/composables/useLocale'

const { tr } = useLocale()

const props = defineProps({
  assessment: { type: Object, required: true },
  catalog: { type: Array, default: () => [] },
  readonly: { type: Boolean, default: false },
})

const emit = defineEmits(['zone-click', 'mark-click', 'updated'])

const { mdAndUp } = useDisplay()
const snackbar = useSnackbar()

const vistaMovil = ref('anterior')
const figura = ref(props.assessment.figure || 'male')
const nota = ref(props.assessment.notes || '')
const guardandoNota = ref(false)
const notaGuardada = ref(false)
const codigoResaltado = ref(null)

watch(() => props.assessment.figure, (v) => { figura.value = v || 'male' })
watch(() => props.assessment.notes, (v) => { nota.value = v || '' })

const marcas = computed(() => props.assessment.marks || [])

const vistasVisibles = computed(() =>
  mdAndUp.value ? ['anterior', 'posterior'] : [vistaMovil.value]
)

const etiquetaVista = (v) => (v === 'anterior' ? tr('Vista anterior') : tr('Vista posterior'))

/** Cambiar la figura NO pierde las marcas: los códigos son los mismos. */
const cambiarFigura = async (nueva) => {
  if (props.readonly || nueva === props.assessment.figure) return

  const previa = figura.value
  figura.value = nueva
  try {
    await axios.patch(`/v2/dermatome-assessments/${props.assessment.id}`, { figure: nueva })
    emit('updated', { figure: nueva })
  } catch (e) {
    figura.value = previa
    snackbar.error(tr('No se pudo cambiar la figura.'))
  }
}

let temporizador = null
const guardarNota = () => {
  if (props.readonly) return
  clearTimeout(temporizador)
  notaGuardada.value = false

  // Debounce: el médico escribe, no dispara una petición por tecla.
  temporizador = setTimeout(async () => {
    guardandoNota.value = true
    try {
      await axios.patch(`/v2/dermatome-assessments/${props.assessment.id}`, { notes: nota.value })
      notaGuardada.value = true
      emit('updated', { notes: nota.value })
      setTimeout(() => { notaGuardada.value = false }, 2500)
    } catch (e) {
      snackbar.error(tr('No se pudo guardar la nota.'))
    } finally {
      guardandoNota.value = false
    }
  }, 800)
}
</script>

<template>
  <v-row>
    <!-- Columna clínica -->
    <v-col cols="12" md="4">
      <div class="d-flex align-center ga-2 mb-3">
        <span class="text-caption text-medium-emphasis">Figura</span>
        <v-btn-toggle
          :model-value="figura"
          density="compact"
          variant="outlined"
          divided
          mandatory
          :disabled="readonly"
          @update:model-value="cambiarFigura"
        >
          <v-btn value="male" size="small" prepend-icon="mdi-human-male">Masculina</v-btn>
          <v-btn value="female" size="small" prepend-icon="mdi-human-female">Femenina</v-btn>
        </v-btn-toggle>
      </div>

      <DermatomeMarkList
        :marks="marcas"
        :readonly="readonly"
        @edit="$emit('mark-click', { mark: $event })"
        @hover="codigoResaltado = $event"
      />

      <v-textarea
        v-model="nota"
        class="mt-4"
        label="Nota general de la evaluación"
        placeholder="Impresión del mapa completo, correlación clínica, plan…"
        variant="outlined"
        density="compact"
        rows="3"
        auto-grow
        counter="5000"
        maxlength="5000"
        :readonly="readonly"
        :loading="guardandoNota"
        @update:model-value="guardarNota"
      >
        <template #append-inner>
          <v-icon v-if="notaGuardada" color="success" size="small">mdi-check</v-icon>
        </template>
      </v-textarea>

      <div class="text-caption text-medium-emphasis">
        {{ marcas.length }} {{ marcas.length === 1 ? 'zona marcada' : 'zonas marcadas' }}
      </div>
    </v-col>

    <!-- Mapas -->
    <v-col cols="12" md="8">
      <v-btn-toggle
        v-if="!mdAndUp"
        v-model="vistaMovil"
        density="compact"
        variant="outlined"
        divided
        mandatory
        class="mb-2"
      >
        <v-btn value="anterior" size="small">Anterior</v-btn>
        <v-btn value="posterior" size="small">Posterior</v-btn>
      </v-btn-toggle>

      <v-row>
        <v-col v-for="v in vistasVisibles" :key="v" cols="12" :md="mdAndUp ? 6 : 12">
          <div class="text-caption text-medium-emphasis mb-1">{{ etiquetaVista(v) }}</div>
          <DermatomeBodyMap
            :figure="figura"
            :view="v"
            :marks="marcas"
            :readonly="readonly"
            :hovered-code="codigoResaltado"
            @zone-click="$emit('zone-click', $event)"
            @mark-click="$emit('mark-click', $event)"
          />
        </v-col>
      </v-row>
    </v-col>
  </v-row>
</template>
