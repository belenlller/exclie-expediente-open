<template>
  <Head title="Admin — Rentabilidad IA" />

  <div class="admin-ai-profitability">
    <!-- Navegacion entre paginas admin AI -->
    <div class="d-flex ga-2 mb-6">
      <v-btn
        v-for="tab in adminTabs"
        :key="tab.name"
        :href="tab.href"
        :variant="isCurrentPage(tab.name) ? 'flat' : 'tonal'"
        :color="isCurrentPage(tab.name) ? 'primary' : undefined"
        :prepend-icon="tab.icon"
        size="small"
        :is="Link"
      >
        {{ tab.label }}
      </v-btn>
    </div>

    <!-- Row 1: Summary KPIs -->
    <v-row class="mb-4">
      <v-col cols="12" sm="4">
        <v-card variant="elevated">
          <v-card-text class="pa-5">
            <div class="d-flex align-center justify-space-between">
              <div>
                <div class="text-overline text-medium-emphasis">COSTO TOTAL (USD)</div>
                <div class="text-h4 font-weight-bold">${{ totalCostUsd }}</div>
              </div>
              <v-avatar color="error" size="56" variant="tonal">
                <v-icon icon="mdi-currency-usd" size="28" />
              </v-avatar>
            </div>
          </v-card-text>
        </v-card>
      </v-col>

      <v-col cols="12" sm="4">
        <v-card variant="elevated">
          <v-card-text class="pa-5">
            <div class="d-flex align-center justify-space-between">
              <div>
                <div class="text-overline text-medium-emphasis">TOTAL CREDITOS</div>
                <div class="text-h4 font-weight-bold">{{ totalCredits }}</div>
              </div>
              <v-avatar color="primary" size="56" variant="tonal">
                <v-icon icon="mdi-lightning-bolt" size="28" />
              </v-avatar>
            </div>
          </v-card-text>
        </v-card>
      </v-col>

      <v-col cols="12" sm="4">
        <v-card variant="elevated">
          <v-card-text class="pa-5">
            <div class="d-flex align-center justify-space-between">
              <div>
                <div class="text-overline text-medium-emphasis">PROMEDIO COSTO/PETICION</div>
                <div class="text-h4 font-weight-bold">${{ avgCostPerRequest }}</div>
              </div>
              <v-avatar color="warning" size="56" variant="tonal">
                <v-icon icon="mdi-calculator" size="28" />
              </v-avatar>
            </div>
          </v-card-text>
        </v-card>
      </v-col>
    </v-row>

    <!-- Row 2: Monthly Trend Chart -->
    <v-row class="mb-4">
      <v-col cols="12">
        <v-card variant="elevated">
          <v-card-title class="d-flex align-center">
            <v-icon icon="mdi-chart-areaspline" class="mr-2" />
            Tendencia mensual
          </v-card-title>
          <v-card-text>
            <div v-if="monthlyTrend.length > 0" class="monthly-chart" style="height: 300px;">
              <canvas ref="chartCanvas"></canvas>
            </div>
            <div v-else class="text-center text-medium-emphasis py-8">
              <v-icon icon="mdi-chart-line-variant" size="48" class="mb-2" />
              <div>Sin datos de tendencia mensual</div>
            </div>
          </v-card-text>
        </v-card>
      </v-col>
    </v-row>

    <!-- Row 3: Per Model table -->
    <v-row class="mb-4">
      <v-col cols="12">
        <v-card variant="elevated">
          <v-card-title class="d-flex align-center">
            <v-icon icon="mdi-robot" class="mr-2" />
            Rentabilidad por modelo
          </v-card-title>
          <v-data-table
            :headers="perModelHeaders"
            :items="perModel"
            density="compact"
            hover
            :items-per-page="-1"
            hide-default-footer
          >
            <template #item.model_name="{ item }">
              <span class="font-weight-medium">{{ item.model_name }}</span>
            </template>
            <template #item.peticiones="{ item }">
              {{ Number(item.peticiones).toLocaleString('es-MX') }}
            </template>
            <template #item.creditos="{ item }">
              {{ Number(item.creditos).toLocaleString('es-MX') }}
            </template>
            <template #item.costo_usd="{ item }">
              ${{ Number(item.costo_usd).toFixed(4) }}
            </template>
            <template #item.tokens="{ item }">
              {{ Number(item.tokens).toLocaleString('es-MX') }}
            </template>
            <template #item.costo_por_peticion="{ item }">
              ${{ Number(item.costo_por_peticion).toFixed(4) }}
            </template>
            <template #item.creditos_por_peticion="{ item }">
              {{ Number(item.creditos_por_peticion).toLocaleString('es-MX') }}
            </template>
            <template #no-data>
              <div class="text-center text-medium-emphasis py-8">
                <v-icon icon="mdi-robot-off" size="48" class="mb-2" />
                <div>Sin datos de consumo por modelo</div>
              </div>
            </template>
          </v-data-table>
        </v-card>
      </v-col>
    </v-row>

    <!-- Row 4: Per Feature table -->
    <v-row>
      <v-col cols="12">
        <v-card variant="elevated">
          <v-card-title class="d-flex align-center">
            <v-icon icon="mdi-view-grid" class="mr-2" />
            Rentabilidad por servicio
          </v-card-title>
          <v-data-table
            :headers="perFeatureHeaders"
            :items="perFeature"
            density="compact"
            hover
            :items-per-page="-1"
            hide-default-footer
          >
            <template #item.label="{ item }">
              <span class="font-weight-medium">{{ item.label }}</span>
            </template>
            <template #item.peticiones="{ item }">
              {{ Number(item.peticiones).toLocaleString('es-MX') }}
            </template>
            <template #item.creditos="{ item }">
              {{ Number(item.creditos).toLocaleString('es-MX') }}
            </template>
            <template #item.costo_usd="{ item }">
              ${{ Number(item.costo_usd).toFixed(4) }}
            </template>
            <template #no-data>
              <div class="text-center text-medium-emphasis py-8">
                <v-icon icon="mdi-view-grid-outline" size="48" class="mb-2" />
                <div>Sin datos de consumo por servicio</div>
              </div>
            </template>
          </v-data-table>
        </v-card>
      </v-col>
    </v-row>
  </div>
</template>

<script setup>
import { ref, computed, onMounted, onUnmounted, watch } from 'vue'
import { Head, Link } from '@inertiajs/vue3'
import { useTheme } from 'vuetify'
import { useLocale } from '@/composables/useLocale'

const { tr } = useLocale()

const props = defineProps({
  perModel: Array,
  perFeature: Array,
  monthlyTrend: Array,
})

// --- Navegacion admin tabs ---
const adminTabs = [
  { name: 'dashboard', label: tr('Dashboard'), icon: 'mdi-view-dashboard', href: route('v2.admin.ai-credits.dashboard') },
  { name: 'users', label: tr('Usuarios'), icon: 'mdi-account-group', href: route('v2.admin.ai-credits.users') },
  { name: 'models', label: tr('Modelos'), icon: 'mdi-robot', href: route('v2.admin.ai-credits.models') },
  { name: 'profitability', label: tr('Rentabilidad'), icon: 'mdi-chart-areaspline', href: route('v2.admin.ai-credits.profitability') },
]

function isCurrentPage(name) {
  return route().current(`v2.admin.ai-credits.${name}`)
}

// --- Summary KPIs ---
const totalCostUsd = computed(() => {
  const sum = props.perModel.reduce((acc, m) => acc + Number(m.costo_usd), 0)
  return sum.toFixed(4)
})

const totalCredits = computed(() => {
  const sum = props.perModel.reduce((acc, m) => acc + Number(m.creditos), 0)
  return sum.toLocaleString('es-MX')
})

const avgCostPerRequest = computed(() => {
  const totalCost = props.perModel.reduce((acc, m) => acc + Number(m.costo_usd), 0)
  const totalRequests = props.perModel.reduce((acc, m) => acc + Number(m.peticiones), 0)
  if (totalRequests === 0) return '0.0000'
  return (totalCost / totalRequests).toFixed(4)
})

// --- Table headers ---
const perModelHeaders = [
  { title: tr('Modelo'), key: 'model_name' },
  { title: tr('Proveedor'), key: 'provider' },
  { title: tr('Peticiones'), key: 'peticiones', align: 'end' },
  { title: tr('Creditos'), key: 'creditos', align: 'end' },
  { title: tr('Costo USD'), key: 'costo_usd', align: 'end' },
  { title: tr('Tokens'), key: 'tokens', align: 'end' },
  { title: tr('Costo/Peticion'), key: 'costo_por_peticion', align: 'end' },
  { title: tr('Creditos/Peticion'), key: 'creditos_por_peticion', align: 'end' },
]

const perFeatureHeaders = [
  { title: tr('Servicio'), key: 'label' },
  { title: tr('Peticiones'), key: 'peticiones', align: 'end' },
  { title: tr('Creditos'), key: 'creditos', align: 'end' },
  { title: tr('Costo USD'), key: 'costo_usd', align: 'end' },
]

// --- Monthly Trend Chart ---
const chartCanvas = ref(null)
const theme = useTheme()
let chartInstance = null

async function renderChart() {
  if (!chartCanvas.value || props.monthlyTrend.length === 0) return

  const { Chart, registerables } = await import('chart.js')
  Chart.register(...registerables)

  if (chartInstance) chartInstance.destroy()

  const isDark = theme.global.current.value.dark
  const textColor = isDark ? 'rgba(255,255,255,0.7)' : 'rgba(0,0,0,0.6)'
  const gridColor = isDark ? 'rgba(255,255,255,0.08)' : 'rgba(0,0,0,0.06)'

  chartInstance = new Chart(chartCanvas.value, {
    type: 'bar',
    data: {
      labels: props.monthlyTrend.map(m => m.mes),
      datasets: [
        {
          label: tr('Creditos'),
          data: props.monthlyTrend.map(m => m.creditos),
          backgroundColor: isDark ? 'rgba(0,137,123,0.6)' : 'rgba(0,137,123,0.5)',
          borderColor: 'rgba(0,137,123,1)',
          borderWidth: 1,
          borderRadius: 4,
          yAxisID: 'y',
          order: 2,
        },
        {
          label: tr('Costo USD'),
          data: props.monthlyTrend.map(m => m.costo_usd),
          type: 'line',
          borderColor: isDark ? 'rgba(239,83,80,0.9)' : 'rgba(211,47,47,0.9)',
          backgroundColor: isDark ? 'rgba(239,83,80,0.15)' : 'rgba(211,47,47,0.1)',
          borderWidth: 2,
          pointRadius: 4,
          pointHoverRadius: 6,
          fill: true,
          tension: 0.3,
          yAxisID: 'y1',
          order: 1,
        },
      ],
    },
    options: {
      responsive: true,
      maintainAspectRatio: false,
      interaction: {
        mode: 'index',
        intersect: false,
      },
      plugins: {
        legend: {
          display: true,
          position: 'top',
          labels: { color: textColor, usePointStyle: true, padding: 16 },
        },
      },
      scales: {
        y: {
          type: 'linear',
          position: 'left',
          beginAtZero: true,
          title: { display: true, text: tr('Creditos'), color: textColor },
          grid: { color: gridColor },
          ticks: { color: textColor },
        },
        y1: {
          type: 'linear',
          position: 'right',
          beginAtZero: true,
          title: { display: true, text: 'USD', color: textColor },
          grid: { drawOnChartArea: false },
          ticks: {
            color: textColor,
            callback: (value) => '$' + Number(value).toFixed(2),
          },
        },
        x: {
          grid: { display: false },
          ticks: { color: textColor },
        },
      },
    },
  })
}

onMounted(renderChart)
watch(() => props.monthlyTrend, renderChart, { deep: true })
watch(() => theme.global.current.value.dark, renderChart)

onUnmounted(() => {
  if (chartInstance) {
    chartInstance.destroy()
    chartInstance = null
  }
})
</script>
