<script setup>
import { computed } from 'vue'
import { Head, router } from '@inertiajs/vue3'
import LayoutV2 from '@/Layouts/LayoutV2.vue'
import EmptyState from '@/Components/V2/EmptyState.vue'
import { useChartConfig } from '@/composables/useChartConfig'
import { Line } from 'vue-chartjs'
import {
  Chart as ChartJS,
  CategoryScale,
  LinearScale,
  PointElement,
  LineElement,
  Title,
  Tooltip,
  Filler,
} from 'chart.js'
import { useLocale } from '@/composables/useLocale'

const { tr } = useLocale()

ChartJS.register(CategoryScale, LinearScale, PointElement, LineElement, Title, Tooltip, Filler)

const props = defineProps({
  stats: { type: Object, default: () => ({}) },
  monthly_chart: { type: Object, default: () => ({ labels: [], data: [] }) },
  top_services: { type: Array, default: () => [] },
  recent_receipts: { type: Array, default: () => [] },
})

const { lineConfig, currencyFormatter } = useChartConfig()

const chartConfig = computed(() =>
  lineConfig({
    labels: props.monthly_chart.labels,
    data: props.monthly_chart.data,
    label: tr('Ingresos'),
    colorKey: 'primary',
    fill: true,
    optionOverrides: {
      tooltip: {
        callbacks: {
          label: (ctx) => tr`Ingresos: ${currencyFormatter(ctx.parsed.y)}`,
        },
      },
      yAxis: {
        ticks: { callback: (v) => currencyFormatter(v) },
      },
    },
  }),
)

function formatPrice(value) {
  return new Intl.NumberFormat('es-MX', { style: 'currency', currency: 'MXN' }).format(value)
}

const kpis = computed(() => [
  { label: tr('Ingresos Totales'), value: formatPrice(props.stats.income_total || 0), icon: 'mdi-cash-multiple', color: 'success' },
  { label: tr('Ingresos este Mes'), value: formatPrice(props.stats.income_month || 0), icon: 'mdi-calendar-month', color: 'primary' },
  { label: tr('Recibos este Mes'), value: props.stats.receipts_count || 0, icon: 'mdi-receipt-text', color: 'warning' },
])

const serviceHeaders = [
  { title: tr('Servicio'), key: 'description' },
  { title: tr('Cantidad'), key: 'quantity', width: 100, align: 'center' },
  { title: tr('Ingresos'), key: 'revenue', width: 150, align: 'end' },
]

const receiptHeaders = [
  { title: tr('Folio'), key: 'folio', width: 120 },
  { title: tr('Paciente'), key: 'patient_name' },
  { title: tr('Fecha'), key: 'issued_at', width: 120 },
  { title: tr('Total'), key: 'total_amount', width: 140, align: 'end' },
  { title: '', key: 'actions', sortable: false, width: 60 },
]

function viewReceipt(id) {
  router.visit(route('v2.admin.receipts.show', id))
}
</script>

<template>
  <Head title="Reportes" />
  <LayoutV2>
    <template #title>Reportes Financieros</template>

    <!-- Header -->
    <div class="d-flex justify-space-between align-center mb-6">
      <h1 class="text-h5 font-weight-bold">Reportes Financieros</h1>
      <div class="d-flex ga-2">
        <v-btn variant="outlined" prepend-icon="mdi-cash-register" @click="router.visit(route('v2.admin.reports.cash-cut'))">
          Corte de Caja
        </v-btn>
        <v-btn variant="outlined" prepend-icon="mdi-format-list-bulleted" @click="router.visit(route('v2.admin.services.index'))">
          Servicios
        </v-btn>
        <v-btn color="primary" variant="flat" prepend-icon="mdi-receipt-text" @click="router.visit(route('v2.admin.receipts.index'))">
          Recibos
        </v-btn>
      </div>
    </div>

    <!-- KPIs -->
    <v-row class="mb-6">
      <v-col v-for="kpi in kpis" :key="kpi.label" cols="12" md="4">
        <v-card rounded="xl" elevation="0" border>
          <v-card-text class="d-flex align-center ga-4 pa-5">
            <v-avatar :color="kpi.color" size="56" rounded="lg">
              <v-icon :icon="kpi.icon" color="white" size="28" />
            </v-avatar>
            <div>
              <div class="text-caption text-medium-emphasis">{{ kpi.label }}</div>
              <div class="text-h5 font-weight-bold" :class="`text-${kpi.color}`">{{ kpi.value }}</div>
            </div>
          </v-card-text>
        </v-card>
      </v-col>
    </v-row>

    <!-- Chart -->
    <v-card rounded="xl" elevation="0" border class="mb-6">
      <v-card-title class="d-flex align-center ga-3 pa-4">
        <v-icon icon="mdi-chart-line" color="primary" />
        <span class="text-h6">Ingresos por Mes (Ultimos 6 Meses)</span>
      </v-card-title>
      <v-divider />
      <v-card-text class="pa-4">
        <div style="height: 300px">
          <Line :data="chartConfig.data" :options="chartConfig.options" />
        </div>
      </v-card-text>
    </v-card>

    <!-- Bottom Grid -->
    <v-row>
      <!-- Top Services -->
      <v-col cols="12" lg="6">
        <v-card rounded="xl" elevation="0" border>
          <v-card-title class="d-flex align-center ga-3 pa-4">
            <v-icon icon="mdi-star" color="warning" />
            <span class="text-h6">Servicios Mas Solicitados</span>
          </v-card-title>
          <v-divider />
          <v-card-text class="pa-4">
            <EmptyState
              v-if="!top_services.length"
              icon="mdi-chart-bar"
              title="No hay datos disponibles"
            />
            <v-data-table
              v-else
              :headers="serviceHeaders"
              :items="top_services"
              :items-per-page="-1"
              hide-default-footer
              density="compact"
            >
              <template #item.quantity="{ item }">
                <span class="font-weight-bold text-primary">{{ item.quantity }}</span>
              </template>
              <template #item.revenue="{ item }">
                <span class="font-weight-bold text-success">{{ formatPrice(item.revenue) }}</span>
              </template>
            </v-data-table>
          </v-card-text>
        </v-card>
      </v-col>

      <!-- Recent Receipts -->
      <v-col cols="12" lg="6">
        <v-card rounded="xl" elevation="0" border>
          <v-card-title class="d-flex align-center ga-3 pa-4">
            <v-icon icon="mdi-receipt-text-clock" color="info" />
            <span class="text-h6">Recibos Recientes</span>
          </v-card-title>
          <v-divider />
          <v-card-text class="pa-4">
            <EmptyState
              v-if="!recent_receipts.length"
              icon="mdi-receipt-text-outline"
              title="No hay recibos recientes"
            />
            <v-data-table
              v-else
              :headers="receiptHeaders"
              :items="recent_receipts"
              :items-per-page="-1"
              hide-default-footer
              density="compact"
            >
              <template #item.folio="{ item }">
                <span class="font-weight-bold text-primary" style="font-family: monospace">{{ item.folio }}</span>
              </template>
              <template #item.total_amount="{ item }">
                <span class="font-weight-bold">{{ formatPrice(item.total_amount) }}</span>
              </template>
              <template #item.actions="{ item }">
                <v-btn icon="mdi-eye" variant="text" size="small" color="primary" @click="viewReceipt(item.id)" />
              </template>
            </v-data-table>
          </v-card-text>
        </v-card>
      </v-col>
    </v-row>
  </LayoutV2>
</template>
