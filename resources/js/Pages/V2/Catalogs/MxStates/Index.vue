<script setup>
import { Head } from '@inertiajs/vue3'
import LayoutV2 from '@/Layouts/LayoutV2.vue'
import CrudPage from '@/Components/V2/CrudPage.vue'
import { useLocale } from '@/composables/useLocale'

const { tr } = useLocale()

defineProps({
  states: { type: Array, default: () => [] },
})

const headers = [
  { title: 'INEGI', key: 'inegi_code', width: 100 },
  { title: 'CURP', key: 'curp_code', width: 100 },
  { title: tr('Nombre'), key: 'name' },
]
</script>

<template>
  <Head title="Catálogo de Estados" />
  <LayoutV2>
    <template #title>Estados de México</template>

    <CrudPage
      title="Estados"
      icon="mdi-map"
      :items="states"
      :headers="headers"
      :search-fields="['name', 'inegi_code', 'curp_code']"
      search-placeholder="Buscar estado..."
      :can-create="false"
      :can-edit="false"
      :can-delete="false"
      empty-icon="mdi-map-marker-off"
      empty-text="No hay estados registrados"
    />
  </LayoutV2>
</template>
