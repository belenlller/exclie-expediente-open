<script setup>
/**
 * Herramienta de verificación visual del encaje entre las dos capas.
 *
 * Muestra las cuatro combinaciones figura×vista con los contornos del overlay
 * dibujados sobre la figura generada. Si los contornos no caen sobre hombros,
 * codos, caderas y rodillas, el médico marcaría metámeras equivocadas — y esto
 * lo hace evidente de un vistazo.
 *
 * Solo Super Admin.
 */
import { ref } from 'vue'
import LayoutV2 from '@/Layouts/LayoutV2.vue'
import { Head } from '@inertiajs/vue3'
import DermatomeBodyMap from '@/Components/V2/Dermatomes/DermatomeBodyMap.vue'
import { useLocale } from '@/composables/useLocale'

const { tr } = useLocale()

defineProps({
  manifest: { type: Object, default: null },
})

const contornos = ref(true)

const VISTAS = [
  { figure: 'male', view: 'anterior' },
  { figure: 'male', view: 'posterior' },
  { figure: 'female', view: 'anterior' },
  { figure: 'female', view: 'posterior' },
]

const etiqueta = (v) =>
  `${v.figure === 'male' ? tr('Masculina') : tr('Femenina')} · ${v.view === 'anterior' ? 'anterior' : 'posterior'}`

const colorIou = (iou) => (iou >= 0.9 ? 'success' : iou >= 0.85 ? 'warning' : 'error')
</script>

<template>
  <Head title="Alineación de dermatomas" />

  <LayoutV2>
    <div class="pa-4">
      <div class="d-flex align-center ga-3 mb-4 flex-wrap">
        <h1 class="text-h6">Alineación de los mapas de dermatomas</h1>
        <v-chip v-if="manifest?.version" size="small" variant="tonal">
          v{{ manifest.version }}
        </v-chip>
        <v-spacer />
        <v-switch
          v-model="contornos"
          label="Mostrar contornos"
          color="teal"
          density="compact"
          hide-details
          inset
        />
      </div>

      <v-alert type="info" variant="tonal" density="compact" class="mb-4">
        Los contornos deben caer sobre hombros, codos, muñecas, cadera, rodillas y
        tobillos. Cambia el ancho de la ventana: el encaje no debe desplazarse,
        porque ambas capas comparten el mismo <code>viewBox</code>.
      </v-alert>

      <v-row>
        <v-col v-for="v in VISTAS" :key="`${v.figure}-${v.view}`" cols="12" sm="6" md="3">
          <v-card variant="outlined" class="pa-3">
            <div class="d-flex align-center ga-2 mb-2">
              <span class="text-caption font-weight-medium">{{ etiqueta(v) }}</span>
              <v-spacer />
              <v-chip
                v-if="manifest?.figures?.[`${v.figure}-${v.view}`]"
                :color="colorIou(manifest.figures[`${v.figure}-${v.view}`].iou)"
                size="x-small"
                variant="tonal"
              >
                IoU {{ manifest.figures[`${v.figure}-${v.view}`].iou }}
              </v-chip>
            </div>

            <DermatomeBodyMap
              :figure="v.figure"
              :view="v.view"
              :readonly="true"
              :debug-outlines="contornos"
            />
          </v-card>
        </v-col>
      </v-row>
    </div>
  </LayoutV2>
</template>
