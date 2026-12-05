<script setup>
import { computed } from 'vue'
import { Head, useForm, usePage, router } from '@inertiajs/vue3'
import LayoutV2 from '@/Layouts/LayoutV2.vue'
import { useSnackbar } from '@/composables/useSnackbar'

const props = defineProps({
  currentUiVersion: { type: String, default: 'classic' },
})

const page = usePage()
const snackbar = useSnackbar()
const activeUi = computed(() => page.props.ui?.version || props.currentUiVersion || 'classic')

const form = useForm({
  ui_version: props.currentUiVersion || 'classic',
})

function setUi(version) {
  form.ui_version = version
  form.post(route('settings.ui.update'), {
    preserveScroll: true,
    onSuccess: () => snackbar.showSuccess(`Interfaz cambiada a ${version === 'v2' ? 'Nueva' : 'Clasica'}`),
  })
}

const safeClassicUrl = computed(() => `${page.url}?ui=classic`)
const tryV2Url = computed(() => `${page.url}?ui=v2`)
const clearUrl = computed(() => `${page.url}?ui=clear`)
</script>

<template>
  <Head title="Apariencia" />
  <LayoutV2>
    <template #title>Interfaz</template>

    <div class="d-flex justify-space-between align-center mb-6">
      <div>
        <h1 class="text-h5 font-weight-bold">Interfaz</h1>
        <p class="text-body-2 text-medium-emphasis mt-1">
          Cambia entre interfaz clasica y nueva. Siempre podras volver en modo seguro.
        </p>
      </div>
      <v-btn variant="text" prepend-icon="mdi-arrow-left" @click="router.visit(route('v2.settings.index'))">
        Volver a Configuracion
      </v-btn>
    </div>

    <!-- Current version -->
    <v-card rounded="xl" elevation="0" border class="mb-4">
      <v-card-title class="text-subtitle-1 font-weight-bold">Version activa</v-card-title>
      <v-card-text class="pa-4">
        <div class="d-flex align-center ga-3 mb-4">
          <v-chip
            :color="activeUi === 'v2' ? 'success' : 'default'"
            variant="tonal"
          >
            {{ activeUi === 'v2' ? 'Nueva (v2)' : 'Clasica' }}
          </v-chip>
          <span class="text-body-2 text-medium-emphasis">
            (Esto controla colores, animaciones y layout)
          </span>
        </div>

        <div class="d-flex ga-2">
          <v-btn
            color="success"
            variant="flat"
            prepend-icon="mdi-sparkles"
            :loading="form.processing"
            @click="setUi('v2')"
          >
            Activar interfaz nueva
          </v-btn>
          <v-btn
            variant="outlined"
            prepend-icon="mdi-refresh"
            :loading="form.processing"
            @click="setUi('classic')"
          >
            Volver a interfaz clasica
          </v-btn>
        </div>
      </v-card-text>
    </v-card>

    <!-- Safe mode -->
    <v-card rounded="xl" elevation="0" border>
      <v-card-title class="text-subtitle-1 font-weight-bold">Modo seguro (si algo se rompe)</v-card-title>
      <v-card-text class="pa-4">
        <p class="text-body-2 mb-4">
          Si el diseno nuevo falla, puedes forzar la interfaz clasica agregando
          <code class="bg-surface-variant px-1 rounded">?ui=classic</code>
          al final del URL. Esto se guarda en una cookie por 30 dias.
        </p>

        <div class="d-flex flex-wrap ga-2">
          <v-btn variant="outlined" size="small" prepend-icon="mdi-shield-outline" :href="safeClassicUrl" tag="a">
            Abrir clasica (modo seguro)
          </v-btn>
          <v-btn variant="outlined" size="small" prepend-icon="mdi-lightning-bolt" :href="tryV2Url" tag="a">
            Forzar v2 por URL
          </v-btn>
          <v-btn variant="outlined" size="small" prepend-icon="mdi-close" :href="clearUrl" tag="a">
            Limpiar override
          </v-btn>
        </div>
      </v-card-text>
    </v-card>
  </LayoutV2>
</template>
