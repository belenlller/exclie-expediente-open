<script setup>
import { ref, computed } from 'vue'
import { Head, Link } from '@inertiajs/vue3'
import LayoutV2 from '@/Layouts/LayoutV2.vue'
import EmptyState from '@/Components/V2/EmptyState.vue'
import { useLocale } from '@/composables/useLocale'

const { tr } = useLocale()

defineOptions({ layout: LayoutV2 })

const props = defineProps({
  documents: { type: Array, default: () => [] },
})

const filter = ref('all')
const types = computed(() => {
  const seen = new Map()
  props.documents.forEach(d => seen.set(d.type, d.type_label))
  return [{ value: 'all', title: tr('Todos') }, ...[...seen].map(([value, title]) => ({ value, title }))]
})
const visible = computed(() => filter.value === 'all' ? props.documents : props.documents.filter(d => d.type === filter.value))

const typeIcon = (t) => ({
  prescription: 'mdi-prescription',
  study_order: 'mdi-flask-outline',
  medical_report: 'mdi-file-document-outline',
  referral: 'mdi-account-arrow-right-outline',
  medical_certificate: 'mdi-certificate-outline',
  radiology_report: 'mdi-radiology-box-outline',
  biosignal_report: 'mdi-heart-pulse',
}[t] || 'mdi-file-certificate-outline')

const fmt = (iso) => iso ? new Date(iso).toLocaleDateString('es-MX', { year: 'numeric', month: 'short', day: 'numeric' }) : '—'
</script>

<template>
  <Head title="Mis documentos firmados" />

  <v-container class="py-4 py-md-8 portal-page" style="max-width: 820px">
    <div class="d-flex align-center ga-3 mb-2">
      <Link :href="route('v2.portal.index')" class="text-decoration-none">
        <v-btn icon="mdi-arrow-left" variant="text" aria-label="Volver" />
      </Link>
      <div>
        <h1 class="text-h5 font-weight-bold">Mis documentos firmados</h1>
        <p class="text-body-2 text-medium-emphasis mb-0">Recetas, órdenes e informes que tu médico firmó con e.firma.</p>
      </div>
    </div>

    <v-alert type="info" variant="tonal" density="comfortable" rounded="lg" class="my-4" icon="mdi-qrcode">
      Cada documento trae un código QR. Quien lo reciba (farmacia, laboratorio, otro médico) puede comprobar que es auténtico y que sigue vigente.
    </v-alert>

    <v-chip-group v-if="types.length > 2" v-model="filter" mandatory selected-class="text-primary" class="mb-2">
      <v-chip v-for="t in types" :key="t.value" :value="t.value" variant="outlined" filter>{{ t.title }}</v-chip>
    </v-chip-group>

    <v-card v-if="visible.length" rounded="lg" variant="flat" class="border">
      <v-list lines="three" bg-color="transparent">
        <template v-for="(d, i) in visible" :key="d.uuid">
          <v-divider v-if="i" />
          <v-list-item>
            <template #prepend>
              <v-avatar :color="d.status === 'cancelled' ? 'error-container' : 'primary-container'">
                <v-icon :icon="typeIcon(d.type)" :color="d.status === 'cancelled' ? 'on-error-container' : 'on-primary-container'" />
              </v-avatar>
            </template>
            <v-list-item-title class="font-weight-medium">
              {{ d.type_label }}
              <v-chip size="x-small" class="ml-1" :color="d.status === 'cancelled' ? 'error' : 'success'" variant="tonal">
                {{ d.status === 'cancelled' ? 'Cancelado' : 'Vigente' }}
              </v-chip>
            </v-list-item-title>
            <v-list-item-subtitle>
              Folio {{ d.folio }} · {{ fmt(d.issued_at) }}<template v-if="d.issuer"> · {{ d.issuer }}</template>
            </v-list-item-subtitle>
            <div v-if="d.status === 'cancelled'" class="text-body-2 text-error mt-1">
              Cancelado el {{ fmt(d.cancelled_at) }}: {{ d.cancellation_reason }}
              <template v-if="d.replaced_by">
                · Lo sustituye
                <a :href="route('c26.portal.signed-documents.pdf', d.replaced_by.uuid)" class="text-primary">{{ d.replaced_by.type_label }} {{ d.replaced_by.folio }}</a>
              </template>
            </div>
            <div class="d-flex flex-wrap ga-2 mt-2">
              <v-btn size="small" color="primary" variant="tonal" prepend-icon="mdi-download" :href="d.pdf_url">Descargar PDF</v-btn>
              <v-btn size="small" variant="text" prepend-icon="mdi-check-decagram-outline" :href="d.verify_url" target="_blank" rel="noopener">Verificar</v-btn>
            </div>
          </v-list-item>
        </template>
      </v-list>
    </v-card>

    <v-card v-else rounded="lg" variant="flat" class="border">
      <EmptyState icon="mdi-file-certificate-outline" title="Aún no tienes documentos firmados"
        subtitle="Cuando tu médico firme una receta, orden o informe con e.firma, aparecerá aquí." />
    </v-card>
  </v-container>
</template>
