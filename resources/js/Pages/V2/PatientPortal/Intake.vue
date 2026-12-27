<script setup>
// "Mi historia clínica" — cuestionario de entrada del paciente (2026-10-02).
// Asistente por pasos, móvil primero. Cada paso se guarda en el expediente real
// con procedencia "capturado por el paciente"; se puede retomar y actualizar.
import { computed, reactive, ref } from 'vue'
import { Head, Link, router } from '@inertiajs/vue3'
import LayoutV2 from '@/Layouts/LayoutV2.vue'
import AvisoSimplificado from '@/Components/V2/Privacy/AvisoSimplificado.vue'
import { useLocale } from '@/composables/useLocale'

const { tr, trEn } = useLocale()

defineOptions({ layout: LayoutV2 })

const props = defineProps({
  steps: { type: Array, required: true },
  completed_steps: { type: Array, default: () => [] },
  resume_step: { type: String, default: 'personales' },
  completed_at: { type: String, default: null },
  has_record: { type: Boolean, default: false },
  answers: { type: Object, required: true },
  catalogs: { type: Object, required: true },
  // Aviso de privacidad simplificado en el punto de captura (solo portal Cumplimiento 2026).
  aviso_simplificado: { type: String, default: null },
})

const STEP_META = {
  personales: { title: tr('Datos personales'), icon: 'mdi-account-outline', help: tr('Así te identificará tu médico.') },
  alergias: { title: tr('Alergias'), icon: 'mdi-alert-circle-outline', help: tr('A medicamentos, alimentos, látex u otras sustancias.') },
  patologicos: { title: tr('Enfermedades'), icon: 'mdi-heart-pulse', help: tr('Enfermedades que tienes o has tenido.') },
  quirurgicos: { title: tr('Cirugías'), icon: 'mdi-hospital-box-outline', help: tr('Operaciones que te han hecho.') },
  heredofamiliares: { title: trEn('antecedentes')('Familia'), icon: 'mdi-account-group-outline', help: tr('Enfermedades de tus padres, abuelos o hermanos.') },
  medicamentos: { title: trEn('paciente')('Medicamentos'), icon: 'mdi-pill', help: tr('Lo que tomas actualmente, aunque no sea con receta.') },
  habitos: { title: tr('Hábitos'), icon: 'mdi-run', help: tr('Tabaco, alcohol y actividad física.') },
  gineco: { title: tr('Gineco-obstétricos'), icon: 'mdi-human-female', help: tr('Opcional. Puedes omitir este paso.') },
}

const clone = (v) => JSON.parse(JSON.stringify(v ?? null))

// Estado local por paso (prellenado con lo que ya hay en el expediente).
const state = reactive({
  personales: clone(props.answers.personales) ?? {},
  alergias: clone(props.answers.alergias) ?? { no_known_allergies: true, items: [], clinical: [] },
  patologicos: clone(props.answers.patologicos) ?? { denied: false, items: [], clinical: [] },
  quirurgicos: clone(props.answers.quirurgicos) ?? { denied: false, items: [], clinical: [] },
  heredofamiliares: clone(props.answers.heredofamiliares) ?? { denied: false, items: [], clinical: [] },
  medicamentos: clone(props.answers.medicamentos) ?? { none: false, items: [] },
  habitos: clone(props.answers.habitos) ?? {},
  gineco: clone(props.answers.gineco) ?? {},
})

const current = ref(props.completed_at ? 'resumen' : props.resume_step)
const saving = ref(false)
const errors = ref({})
const otherCondition = ref('')

const stepIndex = computed(() => props.steps.indexOf(current.value))
const progress = computed(() => Math.round((props.completed_steps.length / Math.max(props.steps.length, 1)) * 100))
const meta = computed(() => STEP_META[current.value] ?? STEP_META.personales)

function isDone(step) {
  return props.completed_steps.includes(step)
}

function canOpen(step) {
  return step === 'personales' || props.has_record
}

function go(step) {
  if (!canOpen(step)) return
  errors.value = {}
  current.value = step
  window.scrollTo({ top: 0, behavior: 'smooth' })
}

function nextStep() {
  const steps = props.steps
  const i = steps.indexOf(current.value)
  const pending = steps.slice(i + 1).find((s) => !props.completed_steps.includes(s))
  return pending ?? steps[i + 1] ?? 'resumen'
}

function payloadFor(step) {
  const s = state[step]
  switch (step) {
    case 'alergias':
      return { no_known_allergies: !!s.no_known_allergies, items: s.no_known_allergies ? [] : s.items }
    case 'patologicos':
    case 'quirurgicos':
      return { denied: !!s.denied, items: s.denied ? [] : s.items.filter((i) => (i.description || '').trim()) }
    case 'heredofamiliares':
      return { denied: !!s.denied, items: s.denied ? [] : s.items.filter((i) => (i.condition || '').trim()) }
    case 'medicamentos':
      return { none: !!s.none, items: s.none ? [] : s.items.filter((i) => (i.name || '').trim()) }
    default:
      return { ...s }
  }
}

function save(step = current.value, extra = {}) {
  saving.value = true
  errors.value = {}
  router.post(route('v2.portal.intake.save', step), { ...payloadFor(step), ...extra }, {
    preserveScroll: true,
    preserveState: true,
    onSuccess: () => go(nextStep()),
    onError: (e) => { errors.value = e },
    onFinish: () => { saving.value = false },
  })
}

const fieldErr = (key) => errors.value[key] || null

// ── Alergias ──
const ALLERGY_TYPES = [
  { title: trEn('paciente')('Medicamento'), value: 'MEDICAMENTO' },
  { title: tr('Alimento'), value: 'ALIMENTO' },
  { title: tr('Ambiental (polen, polvo, animales)'), value: 'AMBIENTAL' },
  { title: tr('Látex'), value: 'LATEX' },
  { title: tr('Otro'), value: 'OTRO' },
]
const SEVERITIES = [
  { title: tr('Leve (comezón, ronchas)'), value: 'LEVE' },
  { title: tr('Moderada'), value: 'MODERADA' },
  { title: tr('Grave (hinchazón, falta de aire)'), value: 'GRAVE' },
  { title: tr('Anafilaxia (choque, urgencias)'), value: 'ANAFILAXIA' },
]
function addAllergy() {
  state.alergias.no_known_allergies = false
  state.alergias.items.push({ allergen: '', allergy_type: 'MEDICAMENTO', severity: null, reaction_description: '' })
}
function onNoAllergies(value) {
  if (value) state.alergias.items = []
  else if (!state.alergias.items.length) addAllergy()
}

// ── Enfermedades ──
function hasCondition(name) {
  return state.patologicos.items.some((i) => i.description === name)
}
function toggleCondition(name) {
  state.patologicos.denied = false
  const idx = state.patologicos.items.findIndex((i) => i.description === name)
  if (idx >= 0) state.patologicos.items.splice(idx, 1)
  else state.patologicos.items.push({ description: name, since_text: '' })
}
function addOtherCondition() {
  const name = otherCondition.value.trim()
  if (!name || hasCondition(name)) return
  toggleCondition(name)
  otherCondition.value = ''
}

// ── Listas genéricas ──
function addItem(step, item) {
  if ('denied' in state[step]) state[step].denied = false
  if ('none' in state[step]) state[step].none = false
  state[step].items.push(item)
}
function removeItem(step, index) {
  state[step].items.splice(index, 1)
}

const BLOOD_TYPES = computed(() => [{ title: tr('No lo sé'), value: null }, ...props.catalogs.blood_types.map((b) => ({ title: b, value: b }))])
</script>

<template>
  <Head title="Mi historia clínica" />

  <v-container class="intake py-4 py-md-8" style="max-width: 760px">
    <!-- Encabezado -->
    <div class="d-flex align-center ga-3 mb-4">
      <v-avatar color="primary-container" size="48">
        <v-icon icon="mdi-clipboard-text-outline" color="on-primary-container" />
      </v-avatar>
      <div class="flex-grow-1">
        <h1 class="text-h5 font-weight-bold">Mi historia clínica</h1>
        <p class="text-body-2 text-medium-emphasis mb-0">
          Tu médico verá estos datos marcados como "reportados por ti".
        </p>
      </div>
    </div>

    <AvisoSimplificado v-if="aviso_simplificado" :html="aviso_simplificado" class="mb-4" />

    <v-progress-linear :model-value="progress" color="primary" rounded height="8" class="mb-2" />
    <p class="text-caption text-medium-emphasis mb-3">{{ completed_steps.length }} de {{ steps.length }} pasos completados</p>

    <!-- Pasos (scroll horizontal en móvil) -->
    <v-slide-group show-arrows class="mb-4" :model-value="current">
      <v-slide-group-item v-for="step in steps" :key="step" :value="step">
        <v-chip
          class="ma-1"
          :color="current === step ? 'primary' : undefined"
          :variant="current === step ? 'flat' : 'tonal'"
          :disabled="!canOpen(step)"
          :prepend-icon="isDone(step) ? 'mdi-check-circle' : STEP_META[step].icon"
          @click="go(step)"
        >
          {{ STEP_META[step].title }}
        </v-chip>
      </v-slide-group-item>
    </v-slide-group>

    <!-- Resumen final -->
    <v-card v-if="current === 'resumen'" rounded="xl" variant="flat" color="surface-variant" class="pa-6 text-center">
      <v-icon icon="mdi-check-decagram" color="success" size="56" class="mb-2" />
      <h2 class="text-h6 font-weight-bold">¡Listo! Tu historia clínica está al día</h2>
      <p class="text-body-2 text-medium-emphasis mt-2">
        Puedes volver a cualquier paso para actualizarla cuando algo cambie.
      </p>
      <div class="d-flex flex-wrap justify-center ga-2 mt-4">
        <v-btn color="primary" variant="flat" class="text-none" @click="go(steps[0])">Revisar mis datos</v-btn>
        <Link :href="route('v2.portal.index')">
          <v-btn variant="tonal" color="primary" class="text-none">Ir a mi expediente</v-btn>
        </Link>
      </div>
    </v-card>

    <v-card v-else rounded="xl" border elevation="0" class="pa-4 pa-sm-6">
      <div class="d-flex align-center ga-3 mb-1">
        <v-icon :icon="meta.icon" color="primary" />
        <h2 class="text-h6 font-weight-bold">{{ meta.title }}</h2>
        <v-spacer />
        <span class="text-caption text-medium-emphasis">Paso {{ stepIndex + 1 }} de {{ steps.length }}</span>
      </div>
      <p class="text-body-2 text-medium-emphasis mb-5">{{ meta.help }}</p>

      <v-alert v-if="errors.step" type="warning" variant="tonal" density="compact" class="mb-4">{{ errors.step }}</v-alert>

      <!-- ── Datos personales ── -->
      <div v-if="current === 'personales'">
        <v-row dense>
          <v-col cols="12" sm="4">
            <v-text-field v-model="state.personales.first_name" label="Nombre(s) *" variant="outlined" density="comfortable" autocomplete="given-name" :error-messages="fieldErr('first_name')" />
          </v-col>
          <v-col cols="12" sm="4">
            <v-text-field v-model="state.personales.paternal_last_name" label="Primer apellido *" variant="outlined" density="comfortable" autocomplete="family-name" :error-messages="fieldErr('paternal_last_name')" />
          </v-col>
          <v-col cols="12" sm="4">
            <v-text-field v-model="state.personales.maternal_last_name" label="Segundo apellido" variant="outlined" density="comfortable" :error-messages="fieldErr('maternal_last_name')" />
          </v-col>
          <v-col cols="12" sm="6">
            <v-text-field v-model="state.personales.birth_date" label="Fecha de nacimiento *" type="date" variant="outlined" density="comfortable" autocomplete="bday" :error-messages="fieldErr('birth_date')" />
          </v-col>
          <v-col cols="12" sm="6">
            <div class="text-caption text-medium-emphasis mb-1">Sexo *</div>
            <v-btn-toggle v-model="state.personales.sex" color="primary" variant="outlined" divided rounded="lg" density="comfortable" class="w-100">
              <v-btn value="F" class="flex-grow-1 text-none">Mujer</v-btn>
              <v-btn value="M" class="flex-grow-1 text-none">Hombre</v-btn>
            </v-btn-toggle>
            <div v-if="fieldErr('sex')" class="text-caption text-error mt-1">{{ fieldErr('sex') }}</div>
          </v-col>
          <v-col cols="12" sm="6">
            <v-text-field
              v-model="state.personales.curp"
              label="CURP (opcional)"
              variant="outlined"
              density="comfortable"
              maxlength="18"
              counter="18"
              :error-messages="fieldErr('curp')"
              @update:model-value="(v) => (state.personales.curp = (v || '').toUpperCase())"
            />
          </v-col>
          <v-col cols="12" sm="6">
            <v-text-field v-model="state.personales.mobile_phone" label="Teléfono celular *" type="tel" variant="outlined" density="comfortable" autocomplete="tel" :error-messages="fieldErr('mobile_phone')" />
          </v-col>
          <v-col cols="12" sm="6">
            <v-select v-model="state.personales.blood_type" :items="BLOOD_TYPES" label="Tipo de sangre" variant="outlined" density="comfortable" :error-messages="fieldErr('blood_type')" />
          </v-col>
        </v-row>

        <p class="text-subtitle-2 font-weight-bold mt-4 mb-2">Domicilio</p>
        <v-row dense>
          <v-col cols="12" sm="8">
            <v-text-field v-model="state.personales.address_street" label="Calle" variant="outlined" density="comfortable" autocomplete="address-line1" />
          </v-col>
          <v-col cols="6" sm="2">
            <v-text-field v-model="state.personales.address_ext_number" label="Núm. ext." variant="outlined" density="comfortable" />
          </v-col>
          <v-col cols="6" sm="2">
            <v-text-field v-model="state.personales.address_int_number" label="Núm. int." variant="outlined" density="comfortable" />
          </v-col>
          <v-col cols="12" sm="8">
            <v-text-field v-model="state.personales.address_neighborhood" label="Colonia" variant="outlined" density="comfortable" />
          </v-col>
          <v-col cols="12" sm="4">
            <v-text-field v-model="state.personales.address_postal_code" label="Código postal" inputmode="numeric" maxlength="5" variant="outlined" density="comfortable" autocomplete="postal-code" :error-messages="fieldErr('address_postal_code')" />
          </v-col>
        </v-row>

        <p class="text-subtitle-2 font-weight-bold mt-4 mb-2">Contacto de emergencia</p>
        <v-row dense>
          <v-col cols="12" sm="5">
            <v-text-field v-model="state.personales.emergency_contact_name" label="Nombre" variant="outlined" density="comfortable" />
          </v-col>
          <v-col cols="12" sm="4">
            <v-text-field v-model="state.personales.emergency_phone" label="Teléfono" type="tel" variant="outlined" density="comfortable" />
          </v-col>
          <v-col cols="12" sm="3">
            <v-text-field v-model="state.personales.emergency_contact_relationship" label="Parentesco" variant="outlined" density="comfortable" />
          </v-col>
        </v-row>
      </div>

      <!-- ── Alergias ── -->
      <div v-else-if="current === 'alergias'">
        <v-alert v-if="state.alergias.clinical?.length" type="info" variant="tonal" density="compact" class="mb-4">
          Registradas por tu médico:
          <strong>{{ state.alergias.clinical.map((a) => a.allergen).join(', ') }}</strong>.
          Si algo no es correcto, coméntaselo en tu próxima consulta.
        </v-alert>

        <v-checkbox
          v-model="state.alergias.no_known_allergies"
          color="primary"
          label="No tengo alergias conocidas"
          hide-details
          class="mb-3"
          @update:model-value="onNoAllergies"
        />

        <template v-if="!state.alergias.no_known_allergies">
          <v-card v-for="(a, i) in state.alergias.items" :key="i" variant="tonal" rounded="lg" class="pa-3 mb-3">
            <v-row dense>
              <v-col cols="12" sm="6">
                <v-text-field v-model="a.allergen" label="¿A qué eres alérgico? *" placeholder="Ej. Penicilina" variant="outlined" density="comfortable" :error-messages="fieldErr(`items.${i}.allergen`)" />
              </v-col>
              <v-col cols="12" sm="6">
                <v-select v-model="a.allergy_type" :items="ALLERGY_TYPES" label="Tipo" variant="outlined" density="comfortable" />
              </v-col>
              <v-col cols="12" sm="6">
                <v-select v-model="a.severity" :items="SEVERITIES" label="¿Qué tan fuerte fue la reacción? *" variant="outlined" density="comfortable" :error-messages="fieldErr(`items.${i}.severity`)" />
              </v-col>
              <v-col cols="12" sm="6">
                <v-text-field v-model="a.reaction_description" label="¿Qué te pasó?" variant="outlined" density="comfortable" />
              </v-col>
            </v-row>
            <div class="d-flex justify-end">
              <v-btn variant="text" color="error" size="small" prepend-icon="mdi-delete-outline" class="text-none" @click="removeItem('alergias', i)">Quitar</v-btn>
            </div>
          </v-card>
          <v-btn variant="tonal" color="primary" prepend-icon="mdi-plus" class="text-none" @click="addAllergy">Agregar alergia</v-btn>
        </template>
        <div v-if="errors.items" class="text-caption text-error mt-2">{{ errors.items }}</div>
      </div>

      <!-- ── Enfermedades (patológicos) ── -->
      <div v-else-if="current === 'patologicos'">
        <v-alert v-if="state.patologicos.clinical?.length" type="info" variant="tonal" density="compact" class="mb-4">
          Registradas por tu médico: <strong>{{ state.patologicos.clinical.join(', ') }}</strong>.
        </v-alert>

        <v-checkbox v-model="state.patologicos.denied" color="primary" label="No tengo ni he tenido enfermedades importantes" hide-details class="mb-2" @update:model-value="(v) => v && (state.patologicos.items = [])" />

        <template v-if="!state.patologicos.denied">
          <p class="text-body-2 text-medium-emphasis mb-2">Toca las que tengas o hayas tenido:</p>
          <div class="d-flex flex-wrap ga-2 mb-4">
            <v-chip
              v-for="c in catalogs.conditions"
              :key="c"
              :color="hasCondition(c) ? 'primary' : undefined"
              :variant="hasCondition(c) ? 'flat' : 'outlined'"
              :prepend-icon="hasCondition(c) ? 'mdi-check' : undefined"
              @click="toggleCondition(c)"
            >
              {{ c }}
            </v-chip>
          </div>
          <div class="d-flex ga-2 mb-4">
            <v-text-field v-model="otherCondition" label="Otra enfermedad" variant="outlined" density="comfortable" hide-details @keyup.enter="addOtherCondition" />
            <v-btn color="primary" variant="tonal" icon="mdi-plus" aria-label="Agregar" @click="addOtherCondition" />
          </div>

          <div v-for="(item, i) in state.patologicos.items" :key="item.description" class="d-flex align-center ga-2 mb-2">
            <span class="text-body-1 flex-grow-1">{{ item.description }}</span>
            <v-text-field v-model="item.since_text" label="¿Desde cuándo?" placeholder="Ej. 2015" variant="outlined" density="compact" hide-details style="max-width: 160px" />
            <v-btn icon="mdi-close" variant="text" size="small" aria-label="Quitar" @click="removeItem('patologicos', i)" />
          </div>
        </template>
      </div>

      <!-- ── Cirugías ── -->
      <div v-else-if="current === 'quirurgicos'">
        <v-alert v-if="state.quirurgicos.clinical?.length" type="info" variant="tonal" density="compact" class="mb-4">
          Registradas por tu médico: <strong>{{ state.quirurgicos.clinical.join(', ') }}</strong>.
        </v-alert>
        <v-checkbox v-model="state.quirurgicos.denied" color="primary" label="Nunca me han operado" hide-details class="mb-2" @update:model-value="(v) => v && (state.quirurgicos.items = [])" />
        <template v-if="!state.quirurgicos.denied">
          <div v-for="(item, i) in state.quirurgicos.items" :key="i" class="d-flex flex-wrap align-center ga-2 mb-2">
            <v-text-field v-model="item.description" label="Cirugía *" placeholder="Ej. Apendicectomía" variant="outlined" density="comfortable" hide-details="auto" class="flex-grow-1" :error-messages="fieldErr(`items.${i}.description`)" />
            <v-text-field v-model="item.since_text" label="Año" variant="outlined" density="comfortable" hide-details style="max-width: 120px" />
            <v-btn icon="mdi-close" variant="text" size="small" aria-label="Quitar" @click="removeItem('quirurgicos', i)" />
          </div>
          <v-btn variant="tonal" color="primary" prepend-icon="mdi-plus" class="text-none mt-2" @click="addItem('quirurgicos', { description: '', since_text: '' })">Agregar cirugía</v-btn>
        </template>
      </div>

      <!-- ── Familia (heredofamiliares) ── -->
      <div v-else-if="current === 'heredofamiliares'">
        <v-alert v-if="state.heredofamiliares.clinical?.length" type="info" variant="tonal" density="compact" class="mb-4">
          Registrados por tu médico: <strong>{{ state.heredofamiliares.clinical.join(', ') }}</strong>.
        </v-alert>
        <v-checkbox v-model="state.heredofamiliares.denied" color="primary" label="No hay enfermedades importantes en mi familia (o no lo sé)" hide-details class="mb-2" @update:model-value="(v) => v && (state.heredofamiliares.items = [])" />
        <template v-if="!state.heredofamiliares.denied">
          <div v-for="(item, i) in state.heredofamiliares.items" :key="i" class="d-flex flex-wrap align-center ga-2 mb-2">
            <v-combobox v-model="item.condition" :items="catalogs.family_conditions" label="Enfermedad *" variant="outlined" density="comfortable" hide-details="auto" class="flex-grow-1" style="min-width: 200px" :error-messages="fieldErr(`items.${i}.condition`)" />
            <v-combobox v-model="item.relative" :items="catalogs.relatives" label="¿Quién?" variant="outlined" density="comfortable" hide-details style="max-width: 170px" />
            <v-btn icon="mdi-close" variant="text" size="small" aria-label="Quitar" @click="removeItem('heredofamiliares', i)" />
          </div>
          <v-btn variant="tonal" color="primary" prepend-icon="mdi-plus" class="text-none mt-2" @click="addItem('heredofamiliares', { condition: '', relative: null })">Agregar</v-btn>
        </template>
      </div>

      <!-- ── Medicamentos ── -->
      <div v-else-if="current === 'medicamentos'">
        <v-checkbox v-model="state.medicamentos.none" color="primary" label="No tomo medicamentos" hide-details class="mb-2" />
        <template v-if="!state.medicamentos.none">
          <v-card v-for="(m, i) in state.medicamentos.items" :key="m.id ?? `new-${i}`" variant="tonal" rounded="lg" class="pa-3 mb-3">
            <v-row dense>
              <v-col cols="12" sm="5">
                <v-text-field v-model="m.name" label="Medicamento *" placeholder="Ej. Metformina" variant="outlined" density="comfortable" hide-details="auto" :error-messages="fieldErr(`items.${i}.name`)" />
              </v-col>
              <v-col cols="6" sm="3">
                <v-text-field v-model="m.strength" label="Dosis" placeholder="850 mg" variant="outlined" density="comfortable" hide-details />
              </v-col>
              <v-col cols="6" sm="4">
                <v-text-field v-model="m.frequency" label="¿Cada cuándo?" placeholder="Cada 12 horas" variant="outlined" density="comfortable" hide-details />
              </v-col>
            </v-row>
            <div class="d-flex justify-end mt-1">
              <v-btn variant="text" color="error" size="small" prepend-icon="mdi-delete-outline" class="text-none" @click="removeItem('medicamentos', i)">Ya no lo tomo</v-btn>
            </div>
          </v-card>
          <v-btn variant="tonal" color="primary" prepend-icon="mdi-plus" class="text-none" @click="addItem('medicamentos', { id: null, name: '', strength: '', frequency: '' })">Agregar medicamento</v-btn>
        </template>
      </div>

      <!-- ── Hábitos ── -->
      <div v-else-if="current === 'habitos'">
        <p class="text-subtitle-2 font-weight-bold mb-1">¿Fumas?</p>
        <v-radio-group v-model="state.habitos.tabaco" inline hide-details="auto" :error-messages="fieldErr('tabaco')">
          <v-radio label="Nunca" value="nunca" />
          <v-radio label="Lo dejé" value="exfumador" />
          <v-radio label="Sí, actualmente" value="actual" />
        </v-radio-group>
        <v-text-field
          v-if="state.habitos.tabaco === 'actual'"
          v-model.number="state.habitos.cigarros_dia"
          label="¿Cuántos cigarros al día?"
          type="number"
          min="1"
          variant="outlined"
          density="comfortable"
          class="mt-2"
          style="max-width: 260px"
          :error-messages="fieldErr('cigarros_dia')"
        />

        <p class="text-subtitle-2 font-weight-bold mt-4 mb-1">¿Tomas bebidas alcohólicas?</p>
        <v-radio-group v-model="state.habitos.alcohol" inline hide-details="auto" :error-messages="fieldErr('alcohol')">
          <v-radio label="No" value="no" />
          <v-radio label="Ocasionalmente" value="ocasional" />
          <v-radio label="Frecuentemente" value="frecuente" />
        </v-radio-group>

        <p class="text-subtitle-2 font-weight-bold mt-4 mb-1">¿Cuántos días a la semana haces ejercicio?</p>
        <v-radio-group v-model="state.habitos.actividad_fisica" inline hide-details>
          <v-radio label="Ninguno" value="sedentario" />
          <v-radio label="1 a 2" value="1-2" />
          <v-radio label="3 a 4" value="3-4" />
          <v-radio label="5 o más" value="5+" />
        </v-radio-group>
      </div>

      <!-- ── Gineco-obstétricos (opcional) ── -->
      <div v-else-if="current === 'gineco'">
        <v-row dense>
          <v-col cols="6" sm="4">
            <v-text-field v-model.number="state.gineco.menarca" label="Edad de tu primera regla" type="number" variant="outlined" density="comfortable" :error-messages="fieldErr('menarca')" />
          </v-col>
          <v-col cols="6" sm="4">
            <v-text-field v-model="state.gineco.fur" label="Última regla" type="date" variant="outlined" density="comfortable" :error-messages="fieldErr('fur')" />
          </v-col>
          <v-col cols="12" sm="4">
            <v-text-field v-model="state.gineco.mpf" label="Método anticonceptivo" variant="outlined" density="comfortable" />
          </v-col>
          <v-col cols="6" sm="3">
            <v-text-field v-model.number="state.gineco.gestas" label="Embarazos" type="number" min="0" variant="outlined" density="comfortable" />
          </v-col>
          <v-col cols="6" sm="3">
            <v-text-field v-model.number="state.gineco.partos" label="Partos" type="number" min="0" variant="outlined" density="comfortable" />
          </v-col>
          <v-col cols="6" sm="3">
            <v-text-field v-model.number="state.gineco.cesareas" label="Cesáreas" type="number" min="0" variant="outlined" density="comfortable" />
          </v-col>
          <v-col cols="6" sm="3">
            <v-text-field v-model.number="state.gineco.abortos" label="Abortos" type="number" min="0" variant="outlined" density="comfortable" />
          </v-col>
        </v-row>
      </div>

      <!-- Navegación -->
      <v-divider class="my-5" />
      <div class="d-flex flex-wrap align-center ga-2">
        <v-btn
          v-if="stepIndex > 0"
          variant="text"
          prepend-icon="mdi-arrow-left"
          class="text-none"
          @click="go(steps[stepIndex - 1])"
        >
          Atrás
        </v-btn>
        <v-spacer />
        <v-btn
          v-if="current === 'gineco'"
          variant="text"
          class="text-none"
          :disabled="saving"
          @click="save('gineco', { skip: true })"
        >
          Omitir
        </v-btn>
        <v-btn
          color="primary"
          variant="flat"
          size="large"
          class="text-none font-weight-bold"
          append-icon="mdi-arrow-right"
          :loading="saving"
          @click="save()"
        >
          Guardar y continuar
        </v-btn>
      </div>
    </v-card>
  </v-container>
</template>
