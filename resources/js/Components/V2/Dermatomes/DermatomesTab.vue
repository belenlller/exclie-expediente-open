<script setup>
/**
 * Tab de dermatomas: historial de evaluaciones del paciente.
 *
 * Cada evolución o hallazgo nuevo es una evaluación independiente, así que el
 * expediente acumula la secuencia completa. La edición vive en
 * DermatomeAssessmentEditor; aquí solo el historial, crear, firmar, borrar y
 * el resumen IA.
 */
import { ref, reactive, computed, onMounted } from 'vue'
import axios from 'axios'
import { marked } from 'marked'
import DOMPurify from 'dompurify'
import DermatomeAssessmentEditor from './DermatomeAssessmentEditor.vue'
import DermatomeMarkEditor from './DermatomeMarkEditor.vue'
import DermatomeMarkList from './DermatomeMarkList.vue'
import { useSnackbar } from '@/composables/useSnackbar'
import { useLocale } from '@/composables/useLocale'

const { tr } = useLocale()

marked.setOptions({ breaks: true })

const props = defineProps({
  // Modo CONSULTA (tab embebido en la consulta).
  consultationId: { type: [Number, String], default: null },
  // Modo PACIENTE (tab del expediente): la evaluación vive en el paciente y la
  // consulta es opcional.
  patientId: { type: [Number, String], default: null },
  consultationOptions: { type: Array, default: () => [] },
  patientGender: { type: String, default: null },
  canEdit: { type: Boolean, default: true },
})

const snackbar = useSnackbar()

const modoPaciente = computed(() => !!props.patientId)
const urlLista = computed(() =>
  modoPaciente.value
    ? `/v2/patients/${props.patientId}/dermatome-assessments`
    : `/v2/consultations/${props.consultationId}/dermatome-assessments`
)

const evaluaciones = ref([])
const catalogo = ref([])
const cargando = ref(false)
const panelAbierto = ref([])
const firmando = reactive({})

// Diálogo de nueva evaluación
const dialogoNueva = ref(false)
const nuevoMotivo = ref('')
const nuevaConsulta = ref(null)
const creando = ref(false)
const errorNueva = ref(null)

// Editor de marca
const editorAbierto = ref(false)
const marcaEditando = ref(null)
const clicPendiente = ref(null)
const evaluacionActiva = ref(null)

// Resumen IA
const dialogoIa = ref(false)
const iaCargando = ref(false)
const iaTexto = ref('')
const iaError = ref(null)
const iaModelo = ref('Gemini')
const iaCache = ref(false)
const iaTitulo = ref('')

/**
 * Numeración estable: #1 es siempre la evaluación más antigua, venga la lista
 * ascendente (consulta) o descendente (expediente). Antes el índice del array
 * significaba lo contrario según desde dónde se abriera el mismo módulo.
 */
const secuencia = computed(() => {
  const orden = [...evaluaciones.value].sort(
    (a, b) => new Date(a.created_at) - new Date(b.created_at)
  )
  return new Map(orden.map((a, i) => [a.id, i + 1]))
})

const figuraSugerida = computed(() =>
  ['f', 'female', 'femenino'].includes(String(props.patientGender || '').toLowerCase())
    ? 'female'
    : 'male'
)

const formatearFecha = (s) =>
  s ? new Date(s).toLocaleString('es-MX', { dateStyle: 'short', timeStyle: 'short' }) : '—'

const rutaSnapshot = (p) => {
  if (!p) return null
  return p.startsWith('http') || p.startsWith('data:') ? p : `/storage/${p}`
}

const cargarCatalogo = async () => {
  try {
    const { data } = await axios.get('/v2/dermatomes/catalog')
    catalogo.value = data?.data || []
  } catch (e) {
    snackbar.error(tr('No se pudo cargar el catálogo de dermatomas.'))
  }
}

const cargarEvaluaciones = async () => {
  cargando.value = true
  try {
    const { data } = await axios.get(urlLista.value)
    evaluaciones.value = data?.data || []
    const borrador = evaluaciones.value.find((a) => !a.immutable)
    if (borrador) panelAbierto.value = [borrador.id]
  } catch (e) {
    snackbar.error(tr('No se pudieron cargar las evaluaciones.'))
  } finally {
    cargando.value = false
  }
}

const abrirDialogoNueva = () => {
  errorNueva.value = null
  nuevoMotivo.value = ''
  nuevaConsulta.value = null
  dialogoNueva.value = true
}

const crearEvaluacion = async () => {
  creando.value = true
  errorNueva.value = null
  try {
    const { data } = await axios.post(urlLista.value, {
      event_label: nuevoMotivo.value.trim(),
      figure: figuraSugerida.value,
      ...(modoPaciente.value && nuevaConsulta.value
        ? { consultation_id: nuevaConsulta.value }
        : {}),
    })
    const creada = data?.data
    if (creada) {
      evaluaciones.value.unshift(creada)
      panelAbierto.value = [creada.id]
      dialogoNueva.value = false
    }
  } catch (e) {
    errorNueva.value = e.response?.data?.message || tr('No se pudo crear la evaluación.')
  } finally {
    creando.value = false
  }
}

const alClicarZona = (info, evaluacion) => {
  evaluacionActiva.value = evaluacion
  marcaEditando.value = null
  // El lado se prellena con la mitad del cuerpo donde se hizo clic.
  clicPendiente.value = {
    code: info.code,
    region: info.region,
    side: info.bodySide === 'center' ? 'both' : `${info.bodySide}_${info.view}`,
  }
  editorAbierto.value = true
}

const alClicarMarca = ({ mark }, evaluacion) => {
  evaluacionActiva.value = evaluacion
  clicPendiente.value = null
  marcaEditando.value = mark
  editorAbierto.value = true
}

const guardarMarca = async (payload) => {
  const a = evaluacionActiva.value
  if (!a) return

  try {
    if (payload.id) {
      const { data } = await axios.patch(`/v2/dermatome-assessment-marks/${payload.id}`, payload)
      const i = a.marks.findIndex((m) => m.id === payload.id)
      if (i >= 0) a.marks.splice(i, 1, data.data)
    } else {
      const { data } = await axios.post(`/v2/dermatome-assessments/${a.id}/marks`, payload)
      a.marks = [...(a.marks || []), data.data]
    }
    editorAbierto.value = false
  } catch (e) {
    snackbar.error(e.response?.data?.message || tr('No se pudo guardar la zona.'))
  }
}

const quitarMarca = async (marca, evaluacion) => {
  try {
    await axios.delete(`/v2/dermatome-assessment-marks/${marca.id}`)
    evaluacion.marks = evaluacion.marks.filter((m) => m.id !== marca.id)
    editorAbierto.value = false
    snackbar.success(tr('Zona eliminada.'))
  } catch (e) {
    snackbar.error(tr('No se pudo eliminar la zona.'))
  }
}

const firmar = async (a) => {
  firmando[a.id] = true
  try {
    // El snapshot lo genera el servidor: el cliente no manda imagen.
    const { data } = await axios.post(`/v2/dermatome-assessments/${a.id}/sign`)
    const i = evaluaciones.value.findIndex((x) => x.id === a.id)
    if (i >= 0 && data.data) evaluaciones.value.splice(i, 1, data.data)
    snackbar.success('Evaluación firmada. Queda inmutable (NOM-004).')
  } catch (e) {
    snackbar.error(e.response?.data?.message || tr('No se pudo firmar la evaluación.'))
  } finally {
    firmando[a.id] = false
  }
}

const eliminarBorrador = async (a) => {
  if (!window.confirm(tr`¿Eliminar el borrador "${a.event_label}"?`)) return
  try {
    await axios.delete(`/v2/dermatome-assessments/${a.id}`)
    evaluaciones.value = evaluaciones.value.filter((x) => x.id !== a.id)
    snackbar.success(tr('Borrador eliminado.'))
  } catch (e) {
    snackbar.error(tr('No se pudo eliminar el borrador.'))
  }
}

const abrirResumenIa = async (a) => {
  dialogoIa.value = true
  iaCargando.value = true
  iaError.value = null
  iaTexto.value = ''
  iaCache.value = false
  iaTitulo.value = a.event_label || tr('Evaluación')

  try {
    const { data } = await axios.post(`/v2/dermatome-assessments/${a.id}/ai-summary`)
    if (data?.success) {
      iaTexto.value = data.summary
      iaModelo.value = data.model || 'Gemini'
      iaCache.value = !!data.cached
    } else {
      iaError.value = data?.error || tr('La IA no pudo generar el resumen.')
    }
  } catch (e) {
    iaError.value = e.response?.data?.error || tr('No se pudo generar el resumen IA.')
  } finally {
    iaCargando.value = false
  }
}

// La salida del modelo SIEMPRE se sanitiza: se pinta con v-html.
const iaHtml = computed(() => DOMPurify.sanitize(marked.parse(iaTexto.value || '')))

const actualizarEvaluacion = (a, cambios) => Object.assign(a, cambios)

onMounted(async () => {
  await cargarCatalogo()
  await cargarEvaluaciones()
})
</script>

<template>
  <div>
    <div class="d-flex align-center mb-3 flex-wrap ga-2">
      <h2 class="text-h6 d-flex align-center ga-2">
        <v-icon>mdi-human-handsup</v-icon>
        Dermatomas
      </h2>
      <v-chip size="small" color="teal" variant="tonal">
        {{ evaluaciones.length }} {{ evaluaciones.length === 1 ? 'evaluación' : 'evaluaciones' }}
      </v-chip>
      <v-spacer />
      <v-btn
        v-if="canEdit"
        size="small"
        color="teal"
        variant="flat"
        prepend-icon="mdi-plus"
        @click="abrirDialogoNueva"
      >Nueva evaluación</v-btn>
    </div>

    <v-progress-linear v-if="cargando" indeterminate color="teal" class="mb-3" />

    <v-alert
      v-else-if="!evaluaciones.length"
      type="info"
      variant="tonal"
      density="compact"
      class="mb-3"
    >
      {{ modoPaciente
        ? 'Este paciente aún no tiene evaluaciones de dermatomas. Cada evolución o hallazgo nuevo se registra como una evaluación independiente.'
        : 'Esta consulta aún no tiene evaluaciones de dermatomas.' }}
    </v-alert>

    <v-expansion-panels v-if="evaluaciones.length" v-model="panelAbierto" multiple>
      <v-expansion-panel v-for="a in evaluaciones" :key="a.id" :value="a.id">
        <v-expansion-panel-title>
          <div class="d-flex align-center ga-2 flex-wrap" style="width: 100%">
            <v-icon size="small" :color="a.immutable ? 'success' : 'orange'">
              {{ a.immutable ? 'mdi-lock-check' : 'mdi-pencil' }}
            </v-icon>
            <strong>#{{ secuencia.get(a.id) }} — {{ a.event_label }}</strong>
            <v-chip size="x-small" :color="a.immutable ? 'success' : 'orange'" variant="flat">
              {{ a.immutable ? 'Firmada' : 'Borrador' }}
            </v-chip>
            <v-chip v-if="a.marks?.length" size="x-small" variant="outlined">
              {{ a.marks.length }} {{ a.marks.length === 1 ? 'zona' : 'zonas' }}
            </v-chip>
            <v-chip
              v-if="a.consultation"
              size="x-small"
              variant="tonal"
              color="teal"
              prepend-icon="mdi-stethoscope"
            >Consulta {{ formatearFecha(a.consultation.consulted_at) }}</v-chip>
            <v-spacer />
            <v-btn
              v-if="a.marks?.length"
              size="x-small"
              color="deep-purple"
              variant="tonal"
              prepend-icon="mdi-auto-fix"
              class="mr-2"
              @click.stop="abrirResumenIa(a)"
            >Resumen IA</v-btn>
            <span class="text-caption">{{ formatearFecha(a.created_at) }}</span>
          </div>
        </v-expansion-panel-title>

        <v-expansion-panel-text>
          <!-- Firmada: solo lectura -->
          <div v-if="a.immutable">
            <v-alert type="success" density="compact" variant="tonal" class="mb-3">
              <strong>Firmada</strong> el {{ formatearFecha(a.signed_at) }} · Inmutable (NOM-004)
            </v-alert>

            <v-row>
              <v-col cols="12" md="5">
                <img
                  v-if="a.snapshot_url"
                  :src="rutaSnapshot(a.snapshot_url)"
                  class="snapshot"
                  alt="Mapa de dermatomas firmado"
                />
                <v-alert v-else type="info" variant="tonal" density="compact" class="text-caption">
                  Sin imagen del mapa. El registro clínico son las zonas y la nota.
                </v-alert>
              </v-col>
              <v-col cols="12" md="7">
                <DermatomeMarkList :marks="a.marks || []" :readonly="true" />
                <div v-if="a.notes" class="mt-3">
                  <div class="text-caption text-medium-emphasis mb-1">Nota general</div>
                  <div class="text-body-2">{{ a.notes }}</div>
                </div>
              </v-col>
            </v-row>
          </div>

          <!-- Borrador: editable -->
          <div v-else>
            <div class="d-flex align-center ga-2 mb-3 flex-wrap">
              <v-btn
                v-if="canEdit"
                size="small"
                variant="flat"
                color="success"
                prepend-icon="mdi-content-save-check"
                :loading="firmando[a.id]"
                :disabled="!a.marks?.length"
                @click="firmar(a)"
              >Firmar y bloquear</v-btn>
              <v-btn
                v-if="canEdit"
                size="small"
                variant="text"
                color="error"
                prepend-icon="mdi-delete"
                @click="eliminarBorrador(a)"
              >Eliminar borrador</v-btn>
              <span v-if="!a.marks?.length" class="text-caption text-medium-emphasis">
                Marca al menos una zona para poder firmar.
              </span>
            </div>

            <DermatomeAssessmentEditor
              :assessment="a"
              :catalog="catalogo"
              :readonly="!canEdit"
              @zone-click="alClicarZona($event, a)"
              @mark-click="alClicarMarca($event, a)"
              @updated="actualizarEvaluacion(a, $event)"
            />
          </div>
        </v-expansion-panel-text>
      </v-expansion-panel>
    </v-expansion-panels>

    <!-- Nueva evaluación -->
    <v-dialog v-model="dialogoNueva" max-width="480" persistent>
      <v-card>
        <v-card-title>Nueva evaluación de dermatomas</v-card-title>
        <v-card-text>
          <v-alert v-if="errorNueva" type="error" density="compact" variant="tonal" class="mb-3">
            {{ errorNueva }}
          </v-alert>
          <v-text-field
            v-model="nuevoMotivo"
            label="Motivo / evento clínico"
            placeholder="Ej. Exploración inicial, Post-RM lumbar, Control 3 semanas"
            variant="outlined"
            density="compact"
            counter="255"
            maxlength="255"
            autofocus
          />
          <v-autocomplete
            v-if="modoPaciente"
            v-model="nuevaConsulta"
            :items="consultationOptions"
            label="Consulta (opcional)"
            variant="outlined"
            density="compact"
            hide-details
            clearable
            prepend-inner-icon="mdi-stethoscope"
            no-data-text="Sin consultas"
          />
        </v-card-text>
        <v-card-actions>
          <v-spacer />
          <v-btn variant="text" @click="dialogoNueva = false">Cancelar</v-btn>
          <v-btn
            color="teal"
            variant="flat"
            :loading="creando"
            :disabled="nuevoMotivo.trim().length < 3"
            @click="crearEvaluacion"
          >Crear</v-btn>
        </v-card-actions>
      </v-card>
    </v-dialog>

    <DermatomeMarkEditor
      v-model="editorAbierto"
      :initial="marcaEditando"
      :click="clicPendiente"
      :catalog="catalogo"
      @save="guardarMarca"
      @remove="quitarMarca($event, evaluacionActiva)"
    />

    <!-- Resumen IA -->
    <v-dialog v-model="dialogoIa" max-width="672" scrollable>
      <v-card>
        <v-card-title class="d-flex align-center ga-2">
          <v-icon color="deep-purple">mdi-auto-fix</v-icon>
          Resumen IA — {{ iaTitulo }}
          <v-chip v-if="iaCache && !iaCargando" size="x-small" color="teal" variant="tonal">
            En caché
          </v-chip>
          <v-spacer />
          <v-btn icon="mdi-close" variant="text" size="small" @click="dialogoIa = false" />
        </v-card-title>
        <v-divider />
        <v-card-text>
          <div v-if="iaCargando" class="py-8 text-center text-medium-emphasis">
            <v-progress-circular indeterminate color="deep-purple" size="48" class="mb-4" />
            <p class="text-body-2">Interpretando el mapa…</p>
          </div>
          <v-alert v-else-if="iaError" type="error" variant="tonal">{{ iaError }}</v-alert>
          <div v-else class="text-body-2" v-html="iaHtml" />
          <v-divider class="my-3" />
          <div class="text-caption text-medium-emphasis">
            Generado con {{ iaModelo }}. Es apoyo de interpretación: no reemplaza el
            juicio del médico tratante ni constituye un diagnóstico.
          </div>
        </v-card-text>
      </v-card>
    </v-dialog>
  </div>
</template>

<style scoped>
.snapshot {
  max-width: 100%;
  border: 1px solid rgba(var(--v-theme-on-surface), .15);
  border-radius: 8px;
}
</style>
