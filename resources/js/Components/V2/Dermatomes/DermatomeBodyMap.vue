<script setup>
/**
 * Mapa corporal de dermatomas: dos capas superpuestas.
 *
 *   Capa 1 — la figura anatómica (WebP generado con Nano Banana). Es
 *            decoración: NO recibe eventos.
 *   Capa 2 — el overlay vectorial con una zona por metámera. Transparente en
 *            reposo pero clickeable, y es quien recibe todos los clics.
 *
 * Esto es lo contrario exacto del diseño anterior, donde un canvas de dibujo
 * cubría la figura con `pointer-events:auto` y se comía cada clic: el médico
 * creía que las zonas eran "finísimas" cuando en realidad solo respondía el
 * margen de unos píxeles fuera del canvas.
 *
 * Ambas capas comparten el mismo viewBox y aspect-ratio, así que encajan a
 * cualquier ancho sin recalcular nada.
 */
import { ref, computed, watch, onMounted } from 'vue'
import { usePage } from '@inertiajs/vue3'
import { useLocale } from '@/composables/useLocale'

const { tr } = useLocale()

const props = defineProps({
  figure: { type: String, required: true },        // 'male' | 'female'
  view: { type: String, required: true },          // 'anterior' | 'posterior'
  marks: { type: Array, default: () => [] },
  readonly: { type: Boolean, default: false },
  hoveredCode: { type: String, default: null },    // resaltado cruzado desde la lista
  debugOutlines: { type: Boolean, default: false },
})

const emit = defineEmits(['zone-click', 'mark-click', 'hover'])

// Caché a nivel de módulo: con varias evaluaciones abiertas, cada combinación
// figura/vista se descarga UNA vez por sesión.
const cacheGeometria = new Map()

const geometria = ref(null)
const cargando = ref(false)
const error = ref(null)
const zonaHover = ref(null)

const anatomyVersion = computed(() => usePage().props.anatomy_version || 'dev')
const figuraUrl = computed(
  () => `/anatomy/figures/${props.figure}-${props.view}.webp?v=${anatomyVersion.value}`
)

const viewBox = computed(() => {
  const vb = geometria.value?.viewBox || [0, 0, 420, 980]
  return vb.join(' ')
})

const proporcion = computed(() => {
  const vb = geometria.value?.viewBox || [0, 0, 420, 980]
  return `${vb[2]} / ${vb[3]}`
})

/** Marca (si la hay) que cubre un código de dermatoma. */
const marcaPorCodigo = computed(() => {
  const m = new Map()
  for (const marca of props.marks) {
    const code = marca.dermatome_code || marca.dermatome?.code
    if (code) m.set(code, marca)
  }
  return m
})

/**
 * ¿La marca cubre este lado del cuerpo? El `side` guardado puede ser bilateral
 * (`both`, `anterior`, `posterior`) o lateralizado (`left_anterior`…).
 */
const marcaCubreLado = (marca, bodySide) => {
  const side = marca?.side || 'both'

  if (side === 'both') return true
  if (side === 'left' || side === 'right') {
    return bodySide === 'center' || bodySide === side
  }

  // El resto nombra una cara del cuerpo: debe coincidir con la vista mostrada,
  // o una marca anterior se pintaría también en la espalda.
  const [lateral, cara] = side.includes('_') ? side.split('_') : [null, side]
  if (cara !== props.view) return false

  return lateral === null || bodySide === 'center' || bodySide === lateral
}

const zonas = computed(() => {
  if (!geometria.value) return []

  return geometria.value.regions.map((r) => {
    const marca = marcaPorCodigo.value.get(r.code)
    const seleccionada = !!marca && marcaCubreLado(marca, r.bodySide)

    return {
      ...r,
      marca: seleccionada ? marca : null,
      seleccionada,
      colorBase: geometria.value.colors?.[r.region] || '#90a4ae',
      colorMarca: marca?.color || null,
    }
  })
})

/** Etiquetas: una por código marcado, en el centroide de su zona más grande. */
const etiquetas = computed(() =>
  Object.values(
    zonas.value
      .filter((z) => z.seleccionada)
      .reduce((acc, z) => {
        const previa = acc[z.code]
        if (!previa || z.area > previa.area) acc[z.code] = z
        return acc
      }, {})
  )
)

const cargarGeometria = async () => {
  const clave = `${props.figure}-${props.view}`

  if (cacheGeometria.has(clave)) {
    geometria.value = cacheGeometria.get(clave)
    return
  }

  cargando.value = true
  error.value = null
  try {
    const res = await fetch(`/anatomy/regions/${clave}.json?v=${anatomyVersion.value}`)
    if (!res.ok) throw new Error(`HTTP ${res.status}`)
    const data = await res.json()
    cacheGeometria.set(clave, data)
    geometria.value = data
  } catch (e) {
    error.value = tr('No se pudo cargar el mapa anatómico.')
    console.error('DermatomeBodyMap:', e)
  } finally {
    cargando.value = false
  }
}

onMounted(cargarGeometria)
watch(() => [props.figure, props.view], cargarGeometria)

const alEntrar = (z) => {
  if (props.readonly) return
  zonaHover.value = z.uid
  emit('hover', { code: z.code, region: z.region })
}

const alSalir = () => {
  zonaHover.value = null
  emit('hover', null)
}

const alClickear = (z) => {
  if (props.readonly) return
  if (z.marca) {
    emit('mark-click', { mark: z.marca, code: z.code })
  } else {
    emit('zone-click', {
      code: z.code,
      region: z.region,
      bodySide: z.bodySide,
      view: props.view,
    })
  }
}

const clasesDe = (z) => ({
  'is-selected': z.seleccionada,
  'is-hover': zonaHover.value === z.uid,
  'is-cross': props.hoveredCode === z.code,
  'is-readonly': props.readonly,
  'is-debug': props.debugOutlines,
})

const rellenoDe = (z) => (z.seleccionada ? z.colorMarca || z.colorBase : z.colorBase)
</script>

<template>
  <div class="mapa-corporal" :style="{ aspectRatio: proporcion }">
    <v-progress-circular v-if="cargando" indeterminate color="teal" class="cargando" />

    <v-alert v-else-if="error" type="warning" variant="tonal" density="compact">
      {{ error }}
    </v-alert>

    <template v-else-if="geometria">
      <!-- Capa 1: la figura. Sin eventos: solo decora. -->
      <img class="figura" :src="figuraUrl" alt="" draggable="false" />

      <!-- Capa 2: las zonas clickeables. -->
      <svg class="overlay" :viewBox="viewBox" preserveAspectRatio="xMidYMid meet">
        <path
          v-for="z in zonas"
          :key="z.uid"
          :d="z.d"
          class="zona"
          :class="clasesDe(z)"
          :fill="rellenoDe(z)"
          @mouseenter="alEntrar(z)"
          @mouseleave="alSalir"
          @click="alClickear(z)"
        >
          <title>{{ z.code }} — {{ z.region }}</title>
        </path>

        <text
          v-for="e in etiquetas"
          :key="`lbl-${e.code}`"
          class="etiqueta"
          :x="e.centroid[0]"
          :y="e.centroid[1]"
          text-anchor="middle"
          dominant-baseline="middle"
        >{{ e.code }}</text>
      </svg>
    </template>
  </div>
</template>

<style scoped>
.mapa-corporal {
  position: relative;
  width: 100%;
  max-width: 420px;
  margin-inline: auto;
}

.cargando {
  position: absolute;
  inset: 0;
  margin: auto;
}

.figura,
.overlay {
  position: absolute;
  inset: 0;
  width: 100%;
  height: 100%;
}

.figura {
  object-fit: contain;
  pointer-events: none;   /* la figura NUNCA intercepta clics */
  user-select: none;
}

.zona {
  fill-opacity: 0;
  stroke: transparent;
  stroke-width: 1;
  cursor: pointer;
  pointer-events: all;    /* invisible, pero clickeable */
  transition: fill-opacity .12s ease, stroke .12s ease;
}

.zona.is-hover {
  fill-opacity: .28;
  stroke: rgb(var(--v-theme-on-surface));
  stroke-width: 1.2;
}

.zona.is-selected {
  fill-opacity: .55;
  stroke: rgb(var(--v-theme-on-surface));
  stroke-width: 1.6;
}

.zona.is-selected.is-hover {
  fill-opacity: .7;
}

.zona.is-cross {
  fill-opacity: .4;
  stroke: rgb(var(--v-theme-primary));
  stroke-width: 2.4;
}

.zona.is-readonly {
  cursor: default;
}

.zona.is-debug {
  stroke: magenta;
  stroke-width: .7;
}

.etiqueta {
  font: 600 13px system-ui, sans-serif;
  fill: rgb(var(--v-theme-on-surface));
  paint-order: stroke;
  stroke: rgb(var(--v-theme-surface));
  stroke-width: 3px;
  pointer-events: none;
}
</style>
