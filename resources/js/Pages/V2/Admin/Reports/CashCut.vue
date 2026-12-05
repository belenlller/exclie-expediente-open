<script setup>
import { ref } from 'vue'
import { Head, router } from '@inertiajs/vue3'
import LayoutV2 from '@/Layouts/LayoutV2.vue'

const props = defineProps({
  date: { type: String, required: true },
  summary: { type: Object, default: () => ({}) },
  by_method: { type: Array, default: () => [] },
  receipts: { type: Array, default: () => [] },
  consultations: { type: Array, default: () => [] },
})

const selectedDate = ref(props.date)

function changeDate(value) {
  if (!value) return
  router.get(route('v2.admin.reports.cash-cut'), { date: value }, { preserveScroll: true })
}

function formatMoney(value) {
  return new Intl.NumberFormat('es-MX', { style: 'currency', currency: 'MXN' }).format(value || 0)
}

function formatLongDate(dateStr) {
  // dateStr es Y-m-d de calendario: formatear en UTC para no recorrer el día
  return new Date(`${dateStr}T00:00:00Z`).toLocaleDateString('es-MX', {
    weekday: 'long', year: 'numeric', month: 'long', day: 'numeric', timeZone: 'UTC',
  })
}

function printCut() {
  window.print()
}

const methodIcons = {
  'Efectivo': 'mdi-cash',
  'Transferencia': 'mdi-bank-transfer',
  'Tarjeta de Debito': 'mdi-credit-card-outline',
  'Tarjeta de credito': 'mdi-credit-card',
  'Pago Electronico': 'mdi-cellphone-nfc',
}
</script>

<template>
  <Head title="Corte de Caja" />
  <LayoutV2>
    <template #title>Corte de Caja</template>

    <!-- Header -->
    <div class="d-flex flex-wrap justify-space-between align-center mb-6 ga-3 no-print">
      <div>
        <h1 class="text-h5 font-weight-bold">Corte de Caja</h1>
        <p class="text-body-2 text-medium-emphasis text-capitalize">{{ formatLongDate(date) }}</p>
      </div>
      <div class="d-flex ga-2 align-center">
        <v-text-field
          v-model="selectedDate"
          type="date"
          variant="outlined"
          density="compact"
          hide-details
          style="min-width: 180px"
          @update:model-value="changeDate"
        />
        <v-btn variant="outlined" prepend-icon="mdi-printer" @click="printCut">Imprimir</v-btn>
        <v-btn color="primary" variant="flat" prepend-icon="mdi-chart-box-outline" @click="router.visit(route('v2.admin.reports.index'))">
          Reportes
        </v-btn>
      </div>
    </div>

    <!-- Título solo impresión -->
    <div class="print-only mb-4">
      <h1 class="text-h6 font-weight-bold">Corte de Caja — {{ formatLongDate(date) }}</h1>
    </div>

    <!-- KPIs -->
    <v-row class="mb-6">
      <v-col cols="12" sm="6" md="3">
        <v-card rounded="xl" elevation="0" border>
          <v-card-text>
            <div class="text-body-2 text-medium-emphasis">Total cobrado</div>
            <div class="text-h4 font-weight-bold text-success">{{ formatMoney(summary.total_collected) }}</div>
          </v-card-text>
        </v-card>
      </v-col>
      <v-col cols="12" sm="6" md="3">
        <v-card rounded="xl" elevation="0" border>
          <v-card-text>
            <div class="text-body-2 text-medium-emphasis">Recibos emitidos</div>
            <div class="text-h4 font-weight-bold">{{ summary.receipts_count }}</div>
          </v-card-text>
        </v-card>
      </v-col>
      <v-col cols="12" sm="6" md="3">
        <v-card rounded="xl" elevation="0" border>
          <v-card-text>
            <div class="text-body-2 text-medium-emphasis">Consultas del día</div>
            <div class="text-h4 font-weight-bold">{{ summary.consultations_count }}</div>
          </v-card-text>
        </v-card>
      </v-col>
      <v-col cols="12" sm="6" md="3">
        <v-card rounded="xl" elevation="0" border :color="summary.uncollected_count ? 'warning' : undefined" :variant="summary.uncollected_count ? 'tonal' : 'elevated'">
          <v-card-text>
            <div class="text-body-2 text-medium-emphasis">Por cobrar</div>
            <div class="text-h4 font-weight-bold">{{ formatMoney(summary.uncollected_total) }}</div>
            <div v-if="summary.uncollected_count" class="text-caption">{{ summary.uncollected_count }} consulta(s) sin recibo</div>
          </v-card-text>
        </v-card>
      </v-col>
    </v-row>

    <v-row>
      <!-- Desglose por forma de pago -->
      <v-col cols="12" md="5">
        <v-card rounded="xl" elevation="0" border class="mb-6">
          <v-card-title class="text-subtitle-1 font-weight-bold">Por forma de pago</v-card-title>
          <v-card-text v-if="by_method.length">
            <v-list density="compact" class="pa-0">
              <v-list-item v-for="m in by_method" :key="m.method" class="px-0">
                <template #prepend>
                  <v-icon size="20" class="mr-2">{{ methodIcons[m.method] || 'mdi-cash-multiple' }}</v-icon>
                </template>
                <v-list-item-title>{{ m.method }}</v-list-item-title>
                <v-list-item-subtitle>{{ m.count }} recibo(s)</v-list-item-subtitle>
                <template #append>
                  <span class="font-weight-bold">{{ formatMoney(m.total) }}</span>
                </template>
              </v-list-item>
            </v-list>
            <v-divider class="my-2" />
            <div class="d-flex justify-space-between">
              <span class="font-weight-bold">Total</span>
              <span class="font-weight-bold text-success">{{ formatMoney(summary.total_collected) }}</span>
            </div>
          </v-card-text>
          <v-card-text v-else class="text-center text-medium-emphasis py-8">
            <v-icon size="40" class="mb-2">mdi-cash-off</v-icon>
            <div>Sin cobros registrados este día</div>
          </v-card-text>
        </v-card>

        <!-- Recibos del día -->
        <v-card rounded="xl" elevation="0" border>
          <v-card-title class="text-subtitle-1 font-weight-bold">Recibos del día</v-card-title>
          <v-table v-if="receipts.length" density="compact">
            <thead>
              <tr>
                <th>Folio</th>
                <th>Paciente</th>
                <th>Pago</th>
                <th class="text-end">Monto</th>
              </tr>
            </thead>
            <tbody>
              <tr v-for="r in receipts" :key="r.id" class="cursor-pointer" @click="router.visit(route('v2.admin.receipts.show', r.id))">
                <td class="font-weight-medium">{{ r.folio }}</td>
                <td>{{ r.patient_name }}</td>
                <td>{{ r.payment_method }}</td>
                <td class="text-end">{{ formatMoney(r.total_amount) }}</td>
              </tr>
            </tbody>
          </v-table>
          <v-card-text v-else class="text-center text-medium-emphasis py-6">
            Sin recibos este día
          </v-card-text>
        </v-card>
      </v-col>

      <!-- Consultas del día -->
      <v-col cols="12" md="7">
        <v-card rounded="xl" elevation="0" border>
          <v-card-title class="text-subtitle-1 font-weight-bold">
            Consultas del día
            <span class="text-body-2 text-medium-emphasis font-weight-regular">— control de cobro</span>
          </v-card-title>
          <v-table v-if="consultations.length" density="compact">
            <thead>
              <tr>
                <th>Hora</th>
                <th>Paciente</th>
                <th>Servicio</th>
                <th class="text-end">Costo</th>
                <th class="text-center">Cobro</th>
              </tr>
            </thead>
            <tbody>
              <tr v-for="c in consultations" :key="c.id">
                <td>{{ c.time }}</td>
                <td>{{ c.patient_name }}</td>
                <td>{{ c.service || '—' }}</td>
                <td class="text-end">{{ c.charge ? formatMoney(c.charge) : '—' }}</td>
                <td class="text-center">
                  <v-chip
                    v-if="c.receipt_folio"
                    color="success"
                    size="small"
                    variant="tonal"
                    class="cursor-pointer"
                    @click="router.visit(route('v2.admin.receipts.show', c.receipt_id))"
                  >
                    {{ c.receipt_folio }}
                  </v-chip>
                  <v-btn
                    v-else-if="c.charge > 0"
                    size="small"
                    color="warning"
                    variant="tonal"
                    class="no-print"
                    @click="router.visit(route('v2.admin.receipts.create', { consultation_id: c.id }))"
                  >
                    Generar recibo
                  </v-btn>
                  <span v-else class="text-medium-emphasis">—</span>
                </td>
              </tr>
            </tbody>
          </v-table>
          <v-card-text v-else class="text-center text-medium-emphasis py-8">
            <v-icon size="40" class="mb-2">mdi-stethoscope</v-icon>
            <div>Sin consultas registradas este día</div>
          </v-card-text>
        </v-card>
      </v-col>
    </v-row>
  </LayoutV2>
</template>

<style scoped>
.cursor-pointer {
  cursor: pointer;
}

.print-only {
  display: none;
}

@media print {
  .no-print {
    display: none !important;
  }

  .print-only {
    display: block;
  }
}
</style>
