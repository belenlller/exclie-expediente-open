<script setup>
import { Head, router } from '@inertiajs/vue3'
import LayoutV2 from '@/Layouts/LayoutV2.vue'
import CrudPage from '@/Components/V2/CrudPage.vue'
import { useSnackbar } from '@/composables/useSnackbar'
import { useConfirmDialog } from '@/composables/useConfirmDialog'
import { useLocale } from '@/composables/useLocale'

const { tr } = useLocale()

const props = defineProps({
  receipts: { type: Object, required: true },
})

const snackbar = useSnackbar()
const { confirmDelete } = useConfirmDialog()

const headers = [
  { title: tr('Folio'), key: 'folio', width: 140 },
  { title: tr('Paciente'), key: 'patient', sortable: false },
  { title: tr('Fecha'), key: 'issued_at', width: 180 },
  { title: tr('Total'), key: 'total_amount', width: 150, align: 'end' },
]

function handleCreate() {
  router.visit(route('v2.admin.receipts.create'))
}

function viewReceipt(receipt) {
  router.visit(route('v2.admin.receipts.show', receipt.id))
}

function downloadPDF(receipt) {
  window.open(route('admin.receipts.pdf', receipt.id), '_blank')
}

async function handleDelete({ item }) {
  const confirmed = await confirmDelete(`Recibo ${item.folio}`)
  if (confirmed) {
    router.delete(route('admin.receipts.destroy', item.id), {
      onSuccess: () => snackbar.showSuccess(tr('Recibo eliminado')),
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

function getPatientName(patient) {
  if (!patient) return '—'
  return `${patient.first_name} ${patient.paternal_last_name} ${patient.maternal_last_name || ''}`.trim()
}
</script>

<template>
  <LayoutV2>
    <Head title="Recibos" />
    <template #title>Recibos de Honorarios</template>

    <CrudPage
      title="Recibos"
      icon="mdi-receipt-text"
      :items="receipts"
      :headers="headers"
      route-name="v2.admin.receipts.index"
      :searchable="false"
      create-label="Nuevo Recibo"
      :can-edit="false"
      empty-icon="mdi-receipt-text-outline"
      empty-text="No se encontraron recibos"
      @create="handleCreate"
      @row-click="({ item }) => viewReceipt(item)"
    >
      <template #item.folio="{ item }">
        <span class="font-weight-bold text-primary" style="font-family: monospace">{{ item.folio }}</span>
      </template>

      <template #item.patient="{ item }">
        {{ getPatientName(item.patient) }}
      </template>

      <template #item.issued_at="{ item }">
        {{ formatDate(item.issued_at) }}
      </template>

      <template #item.total_amount="{ item }">
        <span class="font-weight-bold text-success">{{ formatPrice(item.total_amount) }}</span>
      </template>

      <!-- Custom actions (view, PDF, delete) instead of default edit/delete -->
      <template #item.actions="{ item }">
        <div class="d-flex justify-center ga-1">
          <v-btn
            icon="mdi-eye"
            variant="text"
            size="small"
            color="primary"
            @click.stop="viewReceipt(item)"
          />
          <v-btn
            icon="mdi-file-pdf-box"
            variant="text"
            size="small"
            color="error"
            @click.stop="downloadPDF(item)"
          />
          <v-btn
            icon="mdi-delete-outline"
            variant="text"
            size="small"
            color="error"
            @click.stop="handleDelete({ item })"
          />
        </div>
      </template>
    </CrudPage>
  </LayoutV2>
</template>
