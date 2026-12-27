<script setup>
import { ref, watch } from 'vue'
import { Head, router } from '@inertiajs/vue3'
import LayoutV2 from '@/Layouts/LayoutV2.vue'
import EmptyState from '@/Components/V2/EmptyState.vue'
import { useLocale } from '@/composables/useLocale'

const { tr, trEn } = useLocale()

const props = defineProps({
  q: { type: String, default: '' },
  results: { type: Array, default: () => [] },
})

const query = ref(props.q || '')
watch(() => props.q, (v) => (query.value = v || ''))

const headers = [
  { title: tr('CP'), key: 'postal_code', width: 100 },
  { title: tr('Colonia'), key: 'settlement' },
  { title: tr('Tipo'), key: 'settlement_type', width: 140 },
  { title: tr('Municipio'), key: 'municipality', sortable: false, width: 180 },
  { title: trEn('entidad')('Estado'), key: 'state', sortable: false, width: 180 },
]

function runSearch() {
  if (query.value.length < 3) return
  router.get(route('v2.catalogs.mx-postal-codes.index'), { q: query.value }, { preserveState: true })
}
</script>

<template>
  <Head title="Códigos Postales" />
  <LayoutV2>
    <template #title>Códigos Postales</template>

    <v-card rounded="xl" elevation="0" border>
      <v-card-title class="d-flex align-center ga-3 pa-4">
        <v-icon icon="mdi-map-marker" color="primary" />
        <span class="text-h6">Códigos Postales de México</span>
      </v-card-title>

      <v-divider />

      <v-card-text class="pa-4">
        <div class="d-flex ga-3 mb-4" style="max-width: 500px">
          <v-text-field
            v-model="query"
            placeholder="Buscar por CP o colonia (mín. 3 caracteres)..."
            prepend-inner-icon="mdi-magnify"
            variant="outlined"
            density="compact"
            hide-details
            rounded="lg"
            @keyup.enter="runSearch"
          />
          <v-btn
            color="primary"
            variant="flat"
            prepend-icon="mdi-magnify"
            @click="runSearch"
          >
            Buscar
          </v-btn>
        </div>

        <EmptyState
          v-if="!q"
          icon="mdi-map-search"
          title="Buscar códigos postales"
          subtitle="Ingresa al menos 3 caracteres para buscar"
        />

        <EmptyState
          v-else-if="results.length === 0"
          icon="mdi-map-marker-off"
          title="Sin resultados"
          subtitle="No se encontraron códigos postales para esta búsqueda"
        />

        <v-data-table
          v-else
          :headers="headers"
          :items="results"
          :items-per-page="15"
          hover
        >
          <template #item.postal_code="{ item }">
            <span class="font-weight-medium" style="font-family: monospace">{{ item.postal_code }}</span>
          </template>

          <template #item.municipality="{ item }">
            {{ item.municipality?.name }}
          </template>

          <template #item.state="{ item }">
            {{ item.state?.name }}
          </template>
        </v-data-table>
      </v-card-text>
    </v-card>
  </LayoutV2>
</template>
