<script setup>
import { Head, router } from '@inertiajs/vue3'
import LayoutV2 from '@/Layouts/LayoutV2.vue'
import { useSnackbar } from '@/composables/useSnackbar'
import { useConfirmDialog } from '@/composables/useConfirmDialog'
import { useLocale } from '@/composables/useLocale'

const { tr } = useLocale()

const props = defineProps({
  receipt: { type: Object, required: true },
})

const snackbar = useSnackbar()
const { confirmDelete } = useConfirmDialog()

const itemHeaders = [
  { title: tr('Descripción'), key: 'description' },
  { title: tr('Cantidad'), key: 'quantity', width: 100, align: 'center' },
  { title: tr('Precio Unit.'), key: 'unit_price', width: 140, align: 'end' },
  { title: tr('Subtotal'), key: 'subtotal', width: 140, align: 'end' },
]

function goBack() {
  router.visit(route('v2.admin.receipts.index'))
}

function downloadPDF() {
  window.open(route('admin.receipts.pdf', props.receipt.id), '_blank')
}

async function deleteReceipt() {
  const confirmed = await confirmDelete(`Recibo ${props.receipt.folio}`)
  if (confirmed) {
    router.delete(route('admin.receipts.destroy', props.receipt.id), {
      onSuccess: () => {
        snackbar.showSuccess(tr('Recibo eliminado'))
        goBack()
      },
      onError: () => snackbar.showError(tr('No se pudo eliminar')),
    })
  }
}

function formatPrice(value) {
  return new Intl.NumberFormat('es-MX', { style: 'currency', currency: 'MXN' }).format(value)
}

function formatDate(date) {
  // issued_at es una fecha de calendario (medianoche UTC): formatear en UTC
  // para no mostrar el día anterior en zonas horarias negativas (MX).
  return new Date(date).toLocaleDateString('es-MX', {
    year: 'numeric', month: 'long', day: 'numeric', timeZone: 'UTC',
  })
}

function getPatientName() {
  const p = props.receipt.patient
  if (!p) return '—'
  return `${p.first_name} ${p.paternal_last_name} ${p.maternal_last_name || ''}`.trim()
}
</script>

<template>
  <Head title="Detalle de Recibo" />
  <LayoutV2>
    <template #title>Recibo {{ receipt.folio }}</template>

    <!-- Header -->
    <div class="d-flex justify-space-between align-center mb-6">
      <div>
        <h1 class="text-h5 font-weight-bold">Recibo de Honorarios</h1>
        <p class="text-body-2 text-medium-emphasis mt-1">
          Folio: <span class="font-weight-bold text-primary" style="font-family: monospace">{{ receipt.folio }}</span>
        </p>
      </div>
      <div class="d-flex ga-2">
        <v-btn variant="outlined" prepend-icon="mdi-arrow-left" @click="goBack">Volver</v-btn>
        <v-btn color="error" variant="tonal" prepend-icon="mdi-file-pdf-box" @click="downloadPDF">PDF</v-btn>
        <v-btn color="error" variant="outlined" prepend-icon="mdi-delete" @click="deleteReceipt">Eliminar</v-btn>
      </div>
    </div>

    <!-- Patient Info -->
    <v-card rounded="xl" elevation="0" border class="mb-4">
      <v-card-title class="text-subtitle-1 font-weight-bold">Información del Paciente</v-card-title>
      <v-card-text>
        <v-row>
          <v-col cols="12" md="4">
            <div class="text-caption text-medium-emphasis">Nombre</div>
            <div class="text-body-1 font-weight-medium">{{ getPatientName() }}</div>
          </v-col>
          <v-col cols="12" md="4">
            <div class="text-caption text-medium-emphasis">Fecha de Emisión</div>
            <div class="text-body-1">{{ formatDate(receipt.issued_at) }}</div>
          </v-col>
          <v-col cols="12" md="4">
            <div class="text-caption text-medium-emphasis">Forma de Pago</div>
            <div class="text-body-1">{{ receipt.payment_method || 'No especificado' }}</div>
          </v-col>
        </v-row>
      </v-card-text>
    </v-card>

    <!-- Items -->
    <v-card rounded="xl" elevation="0" border class="mb-4">
      <v-card-title class="text-subtitle-1 font-weight-bold">Conceptos</v-card-title>
      <v-card-text>
        <v-data-table
          :headers="itemHeaders"
          :items="receipt.items"
          :items-per-page="-1"
          hide-default-footer
        >
          <template #item.unit_price="{ item }">
            {{ formatPrice(item.unit_price) }}
          </template>
          <template #item.subtotal="{ item }">
            <span class="font-weight-medium">{{ formatPrice(item.subtotal) }}</span>
          </template>
        </v-data-table>

        <v-divider class="my-4" color="success" thickness="2" />

        <div class="d-flex justify-end align-center">
          <span class="text-h6 mr-4">Total:</span>
          <span class="text-h4 font-weight-bold text-success">{{ formatPrice(receipt.total_amount) }}</span>
        </div>
      </v-card-text>
    </v-card>

    <!-- Notes -->
    <v-card v-if="receipt.notes" rounded="xl" elevation="0" border>
      <v-card-title class="text-subtitle-1 font-weight-bold">Notas</v-card-title>
      <v-card-text>
        <p class="text-body-1" style="white-space: pre-wrap">{{ receipt.notes }}</p>
      </v-card-text>
    </v-card>
  </LayoutV2>
</template>
