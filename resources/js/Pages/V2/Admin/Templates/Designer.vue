<script setup>
import { ref, reactive, computed } from 'vue'
import { Head, router, useForm } from '@inertiajs/vue3'
import LayoutV2 from '@/Layouts/LayoutV2.vue'
import { useLocale } from '@/composables/useLocale'

const { tr } = useLocale()

const props = defineProps({
  template: { type: Object, default: null },
  availableFields: { type: Array, required: true },
  defaultType: { type: String, default: 'prescription' },
  paperPresets: { type: Array, default: () => [] },
})

const SCALE = 0.8

const form = useForm({
  name: props.template?.name ?? 'Nueva Plantilla',
  type: props.template?.type ?? props.defaultType,
  layout_data: props.template?.layout_data ?? {},
  background_image: null,
  remove_background: false,
  is_active: props.template?.is_active ?? true,
  // Hoja pre-impresa (solo texto, coordenadas en puntos). '' = plantilla clásica carta con fondo.
  paper_preset: props.template?.paper_preset ?? '',
  offset_x_pt: props.template?.offset_x_pt ?? 0,
  offset_y_pt: props.template?.offset_y_pt ?? 0,
  print_rotation: props.template?.print_rotation ?? 0,
})

// Impresoras que meten la media carta de pie: el PDF sale de pie con el texto ya girado y el
// navegador ya no decide la orientación (una médica usuaria, 2026-10-20: la receta salía girada).
const rotationOptions = [
  { value: 0, title: tr('No girar') },
  { value: 270, title: tr('A la izquierda') },
  { value: 90, title: tr('A la derecha') },
]

const isOverlay = computed(() => !!form.paper_preset)
const currentPaper = computed(() => props.paperPresets.find((p) => p.value === form.paper_preset))
const CANVAS_WIDTH = computed(() => currentPaper.value?.width ?? 612)
const CANVAS_HEIGHT = computed(() => currentPaper.value?.height ?? 792)
const paperOptions = computed(() => [{ value: '', title: tr('Carta con fondo (clásica)') }, ...props.paperPresets])
const unit = computed(() => (isOverlay.value ? 'pt' : 'px'))
const calibrationUrl = computed(() =>
  props.template?.id && props.template?.paper_preset ? route('v2.admin.templates.calibration', props.template.id) : null,
)

function addStaticText() {
  const n = Object.keys(form.layout_data).filter((k) => k.startsWith('static_')).length + 1
  const key = `static_${n}`
  form.layout_data[key] = { x: 50, y: 50, width: 200, fontSize: 10, text: 'Texto fijo' }
  selectedElement.value = key
}

const backgroundPreview = ref(
  props.template?.background_image_path ? `/storage/${props.template.background_image_path}` : null,
)

const selectedElement = ref(null)
const isDragging = ref(false)
const dragOffset = reactive({ x: 0, y: 0 })

const canvasElements = computed(() =>
  Object.entries(form.layout_data).map(([key, data]) => ({
    key,
    ...data,
    field: props.availableFields.find((f) => f.key === key),
  })),
)

function addElement(field) {
  const existingKeys = Object.keys(form.layout_data)
  if (existingKeys.includes(field.key)) { selectedElement.value = field.key; return }
  const defaultY = 100 + existingKeys.length * 40
  form.layout_data[field.key] = {
    x: 50, y: Math.min(defaultY, CANVAS_HEIGHT.value - 100),
    fontSize: field.type === 'block' ? 11 : 12, fontWeight: 'normal', color: '#000000',
    width: field.type === 'block' ? 400 : 200, height: field.type === 'block' ? 200 : 30,
  }
  selectedElement.value = field.key
}

function removeElement(key) {
  const newLayout = { ...form.layout_data }; delete newLayout[key]
  form.layout_data = newLayout
  if (selectedElement.value === key) selectedElement.value = null
}

function handleBackgroundUpload(event) {
  const file = event.target.files[0]
  if (file) { form.background_image = file; backgroundPreview.value = URL.createObjectURL(file); form.remove_background = false }
}
function removeBackground() { form.background_image = null; backgroundPreview.value = null; form.remove_background = true }

function startDrag(event, key) {
  event.preventDefault(); selectedElement.value = key; isDragging.value = true
  const rect = event.currentTarget.getBoundingClientRect()
  dragOffset.x = event.clientX - rect.left; dragOffset.y = event.clientY - rect.top
}
function onDrag(event) {
  if (!isDragging.value || !selectedElement.value) return
  const canvas = document.getElementById('designer-canvas')
  const canvasRect = canvas.getBoundingClientRect()
  const scaleFactor = 1 / SCALE
  let newX = (event.clientX - canvasRect.left - dragOffset.x) * scaleFactor
  let newY = (event.clientY - canvasRect.top - dragOffset.y) * scaleFactor
  const element = form.layout_data[selectedElement.value]
  newX = Math.max(0, Math.min(newX, CANVAS_WIDTH.value - (element.width || 100)))
  newY = Math.max(0, Math.min(newY, CANVAS_HEIGHT.value - (element.height || 30)))
  form.layout_data[selectedElement.value].x = Math.round(newX)
  form.layout_data[selectedElement.value].y = Math.round(newY)
}
function endDrag() { isDragging.value = false }

function updateElementStyle(key, property, value) { if (form.layout_data[key]) form.layout_data[key][property] = value }

function saveTemplate() {
  if (props.template) {
    form.transform((data) => ({ ...data, _method: 'PUT' }))
      .post(route('v2.admin.templates.update', props.template.id), { preserveScroll: true, onSuccess: () => { form.remove_background = false } })
  } else {
    form.post(route('v2.admin.templates.store'), { preserveScroll: true })
  }
}

function getElementLabel(key) {
  if (key.startsWith('static_')) return tr`Texto fijo: ${form.layout_data[key]?.text ?? ''}`
  return props.availableFields.find((f) => f.key === key)?.label || key
}
function getElementDimensions(key) {
  const data = form.layout_data[key]
  return { width: `${(data.width || 200) * SCALE}px`, height: `${(data.height || 30) * SCALE}px` }
}
</script>

<template>
  <Head title="Diseñador de Plantillas" />
  <LayoutV2>
    <template #title>{{ { prescription: tr('Diseñador de Recetas'), insurance_report: tr('Diseñador de Informes'), study_order: tr('Diseñador de Órdenes'), receipt: tr('Diseñador de Recibos') }[form.type] || tr('Diseñador de Plantillas') }}</template>

    <!-- Header -->
    <div class="d-flex justify-space-between align-center mb-4">
      <div>
        <h1 class="text-h5 font-weight-bold">{{ { prescription: tr('Diseñador de Recetas'), insurance_report: tr('Diseñador de Informes'), study_order: tr('Diseñador de Órdenes'), receipt: tr('Diseñador de Recibos') }[form.type] || tr('Diseñador de Plantillas') }}</h1>
        <p class="text-body-2 text-medium-emphasis mt-1">
          Arrastra los elementos para posicionarlos en el lienzo
        </p>
      </div>
      <div class="d-flex ga-2">
        <v-btn variant="outlined" @click="router.visit(route('v2.admin.templates.index'))">Cancelar</v-btn>
        <v-btn color="primary" variant="flat" :loading="form.processing" @click="saveTemplate">Guardar Plantilla</v-btn>
      </div>
    </div>

    <div class="d-flex ga-4">
      <!-- Sidebar -->
      <div style="width: 300px; flex-shrink: 0" class="d-flex flex-column ga-4">
        <!-- Template Info -->
        <v-card rounded="xl" elevation="0" border>
          <v-card-title class="text-subtitle-1 font-weight-bold">Informacion</v-card-title>
          <v-card-text class="pa-4">
            <v-text-field v-model="form.name" label="Nombre" variant="outlined" density="compact" class="mb-3" :error-messages="form.errors.name" />
            <v-select v-model="form.type" :items="[{title:tr('Receta Médica'),value:'prescription'},{title:tr('Informe Aseguradora'),value:'insurance_report'},{title:tr('Orden de Estudios'),value:'study_order'},{title:tr('Recibo de Honorarios'),value:'receipt'}]" label="Tipo" variant="outlined" density="compact" :disabled="!!props.template" class="mb-3" />
            <v-checkbox v-model="form.is_active" label="Plantilla predeterminada" hide-details density="compact" />
          </v-card-text>
        </v-card>

        <!-- Paper -->
        <v-card rounded="xl" elevation="0" border>
          <v-card-title class="text-subtitle-1 font-weight-bold">Hoja</v-card-title>
          <v-card-text class="pa-4">
            <v-select v-model="form.paper_preset" :items="paperOptions" label="Tamaño de hoja" variant="outlined" density="compact" class="mb-2" />
            <template v-if="isOverlay">
              <p class="text-caption text-medium-emphasis mb-3">
                Hoja pre-impresa: Exclie imprime solo el texto, en puntos (72 = 1 pulgada) desde la esquina superior izquierda.
              </p>
              <div class="d-flex ga-2">
                <v-text-field v-model.number="form.offset_x_pt" label="Ajuste X (pt)" type="number" step="0.5" variant="outlined" density="compact" hint="+ mueve a la derecha" persistent-hint />
                <v-text-field v-model.number="form.offset_y_pt" label="Ajuste Y (pt)" type="number" step="0.5" variant="outlined" density="compact" hint="+ mueve hacia abajo" persistent-hint />
              </div>
              <v-select
                v-model="form.print_rotation"
                :items="rotationOptions"
                label="Girar para la impresora"
                variant="outlined"
                density="compact"
                class="mt-4"
                hint="Si la hoja entra de pie y el texto sale atravesado. «A la izquierda» gira como Vista Previa; si sale de cabeza, elige el otro lado."
                persistent-hint
                data-test="print-rotation"
              />
              <v-btn v-if="calibrationUrl" :href="calibrationUrl" target="_blank" prepend-icon="mdi-printer-check" variant="tonal" color="primary" size="small" block class="mt-4">
                Imprimir hoja de calibración
              </v-btn>
              <p v-else class="text-caption text-medium-emphasis mt-3">Guarda la plantilla para imprimir la hoja de calibración.</p>
            </template>
          </v-card-text>
        </v-card>

        <!-- Background -->
        <v-card rounded="xl" elevation="0" border>
          <v-card-title class="text-subtitle-1 font-weight-bold">Imagen de Fondo</v-card-title>
          <v-card-text class="pa-4">
            <v-file-input accept="image/*" label="Subir imagen" variant="outlined" density="compact" @change="handleBackgroundUpload" />
            <div v-if="backgroundPreview" class="position-relative mt-2">
              <v-img :src="backgroundPreview" height="120" cover rounded="lg" />
              <v-btn size="x-small" icon="mdi-close" color="error" class="position-absolute" style="top: 4px; right: 4px" @click="removeBackground" />
            </div>
            <p class="text-caption text-medium-emphasis mt-2">
              {{ isOverlay ? 'Solo guía en pantalla: en hoja pre-impresa el fondo NO se imprime.' : 'Suba una hoja membretada o deje vacio para fondo blanco.' }}
            </p>
          </v-card-text>
        </v-card>

        <!-- Available Fields -->
        <v-card rounded="xl" elevation="0" border>
          <v-card-title class="text-subtitle-1 font-weight-bold">Campos Disponibles</v-card-title>
          <v-card-text class="pa-4">
            <v-chip :color="{ prescription: 'info', insurance_report: 'purple', study_order: 'warning', receipt: 'success' }[form.type] || 'info'" variant="tonal" size="small" class="mb-3">
              {{ { prescription: tr('Modo: Receta'), insurance_report: tr('Modo: Informe'), study_order: tr('Modo: Orden'), receipt: tr('Modo: Recibo') }[form.type] || tr('Modo') }}
            </v-chip>
            <p class="text-caption text-medium-emphasis mb-3">Haz clic para agregar al lienzo</p>
            <div class="d-flex flex-column ga-1">
              <v-btn
                v-for="field in availableFields" :key="field.key"
                variant="outlined" size="small" block class="justify-start"
                :disabled="Object.keys(form.layout_data).includes(field.key)"
                :color="Object.keys(form.layout_data).includes(field.key) ? 'primary' : undefined"
                @click="addElement(field)"
              >
                {{ field.label }} <span class="text-caption text-medium-emphasis ml-1">({{ field.type }})</span>
              </v-btn>
              <v-btn variant="outlined" size="small" block class="justify-start" prepend-icon="mdi-format-text" @click="addStaticText">
                Texto fijo
              </v-btn>
            </div>
          </v-card-text>
        </v-card>

        <!-- Element Properties -->
        <v-card v-if="selectedElement" rounded="xl" elevation="0" border>
          <v-card-title class="text-subtitle-1 font-weight-bold">{{ getElementLabel(selectedElement) }}</v-card-title>
          <v-card-text class="pa-4">
            <v-text-field
              :model-value="form.layout_data[selectedElement]?.fontSize"
              :label="`Tamaño de fuente (${unit})`" type="number" variant="outlined" density="compact"
              @update:model-value="v => updateElementStyle(selectedElement, 'fontSize', parseFloat(v))"
              class="mb-3"
            />
            <v-text-field
              v-if="selectedElement.startsWith('static_')"
              :model-value="form.layout_data[selectedElement]?.text"
              label="Texto" variant="outlined" density="compact" class="mb-3"
              @update:model-value="v => updateElementStyle(selectedElement, 'text', v)"
            />
            <div class="d-flex ga-2 mb-3">
              <v-text-field :model-value="form.layout_data[selectedElement]?.x" :label="`X (${unit})`" type="number" variant="outlined" density="compact" hide-details @update:model-value="v => updateElementStyle(selectedElement, 'x', parseFloat(v))" />
              <v-text-field :model-value="form.layout_data[selectedElement]?.y" :label="`Y (${unit})`" type="number" variant="outlined" density="compact" hide-details @update:model-value="v => updateElementStyle(selectedElement, 'y', parseFloat(v))" />
            </div>
            <div class="d-flex ga-2 mb-3">
              <v-text-field :model-value="form.layout_data[selectedElement]?.width" :label="`Ancho (${unit})`" type="number" variant="outlined" density="compact" hide-details @update:model-value="v => updateElementStyle(selectedElement, 'width', parseFloat(v))" />
              <v-text-field :model-value="form.layout_data[selectedElement]?.height" :label="`Alto (${unit})`" type="number" variant="outlined" density="compact" hide-details @update:model-value="v => updateElementStyle(selectedElement, 'height', parseFloat(v))" />
            </div>
            <v-btn-toggle
              v-if="isOverlay"
              :model-value="form.layout_data[selectedElement]?.align || 'left'"
              mandatory density="compact" variant="outlined" divided class="mb-3"
              @update:model-value="v => updateElementStyle(selectedElement, 'align', v)"
            >
              <v-btn value="left" icon="mdi-format-align-left" />
              <v-btn value="center" icon="mdi-format-align-center" />
              <v-btn value="right" icon="mdi-format-align-right" />
            </v-btn-toggle>
            <div class="d-flex align-center ga-3 mb-3">
              <label class="text-caption">Color</label>
              <input type="color" :value="form.layout_data[selectedElement]?.color || '#000000'" @input="updateElementStyle(selectedElement, 'color', $event.target.value)" style="width: 40px; height: 32px; border: none; cursor: pointer" />
            </div>
            <v-checkbox
              :model-value="form.layout_data[selectedElement]?.fontWeight === 'bold' || form.layout_data[selectedElement]?.bold === true"
              label="Negrita" hide-details density="compact"
              @update:model-value="v => { updateElementStyle(selectedElement, 'fontWeight', v ? 'bold' : 'normal'); updateElementStyle(selectedElement, 'bold', v) }"
              class="mb-3"
            />
            <v-btn variant="text" color="error" size="small" @click="removeElement(selectedElement)">Eliminar elemento</v-btn>
          </v-card-text>
        </v-card>
      </div>

      <!-- Canvas -->
      <div class="flex-grow-1">
        <div
          id="designer-canvas"
          class="position-relative bg-white mx-auto"
          :style="{ width: `${CANVAS_WIDTH * SCALE}px`, height: `${CANVAS_HEIGHT * SCALE}px`, backgroundImage: backgroundPreview ? `url(${backgroundPreview})` : 'none', backgroundSize: isOverlay ? '100% 100%' : 'cover', backgroundPosition: 'center', boxShadow: '0 2px 12px rgba(0,0,0,0.12)' }"
          @mousemove="onDrag" @mouseup="endDrag" @mouseleave="endDrag"
        >
          <!-- Grid -->
          <div class="position-absolute w-100 h-100" style="pointer-events: none; opacity: 0.08; background-image: linear-gradient(#000 1px, transparent 1px), linear-gradient(90deg, #000 1px, transparent 1px); background-size: 20px 20px" />

          <!-- Elements -->
          <div
            v-for="element in canvasElements" :key="element.key"
            class="position-absolute" style="cursor: move; user-select: none"
            :style="{ left: `${element.x * SCALE}px`, top: `${element.y * SCALE}px`, width: getElementDimensions(element.key).width, height: getElementDimensions(element.key).height, fontSize: `${element.fontSize * SCALE}px`, fontWeight: element.fontWeight, color: element.color, border: selectedElement === element.key ? '2px solid rgb(var(--v-theme-primary))' : '2px solid transparent', backgroundColor: selectedElement === element.key ? 'rgba(var(--v-theme-primary), 0.05)' : 'transparent' }"
            @mousedown="startDrag($event, element.key)" @click="selectedElement = element.key"
          >
            <div class="text-truncate px-1">{{ element.key.startsWith('static_') ? element.text : `[${element.field?.label || element.key}]` }}</div>
          </div>

          <!-- Empty -->
          <div v-if="canvasElements.length === 0" class="position-absolute w-100 h-100 d-flex align-center justify-center text-medium-emphasis">
            <div class="text-center">
              <p class="text-h6">Lienzo vacio</p>
              <p class="text-body-2">Haz clic en los campos del panel izquierdo</p>
            </div>
          </div>
        </div>
        <div class="text-center text-caption text-medium-emphasis mt-3">
          Tamaño: {{ currentPaper?.title ?? 'Carta (8.5" x 11")' }} | Escala: {{ Math.round(SCALE * 100) }}%
        </div>
      </div>
    </div>
  </LayoutV2>
</template>
