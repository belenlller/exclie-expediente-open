<template>
  <Head title="Admin — Cr&eacute;ditos IA" />

  <div class="admin-ai-credits-dashboard">
    <!-- Navegaci&oacute;n entre p&aacute;ginas admin AI -->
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

    <!-- Row 1: KPI Cards -->
    <v-row class="mb-4">
      <v-col cols="12" sm="6" lg="3">
        <v-card variant="elevated">
          <v-card-text class="pa-5">
            <div class="d-flex align-center justify-space-between">
              <div>
                <div class="text-overline text-medium-emphasis">COSTO REAL (USD)</div>
                <div class="text-h4 font-weight-bold">${{ Number(stats.total_cost_usd).toFixed(2) }}</div>
                <div class="text-caption text-medium-emphasis">&Uacute;ltimos 30 d&iacute;as</div>
              </div>
              <v-avatar color="error" size="56" variant="tonal">
                <v-icon icon="mdi-currency-usd" size="28" />
              </v-avatar>
            </div>
          </v-card-text>
        </v-card>
      </v-col>

      <v-col cols="12" sm="6" lg="3">
        <v-card variant="elevated">
          <v-card-text class="pa-5">
            <div class="d-flex align-center justify-space-between">
              <div>
                <div class="text-overline text-medium-emphasis">CR&Eacute;DITOS CONSUMIDOS</div>
                <div class="text-h4 font-weight-bold">{{ Number(stats.total_credits).toLocaleString('es-MX') }}</div>
                <div class="text-caption text-medium-emphasis">&Uacute;ltimos 30 d&iacute;as</div>
              </div>
              <v-avatar color="primary" size="56" variant="tonal">
                <v-icon icon="mdi-lightning-bolt" size="28" />
              </v-avatar>
            </div>
          </v-card-text>
        </v-card>
      </v-col>

      <v-col cols="12" sm="6" lg="3">
        <v-card variant="elevated">
          <v-card-text class="pa-5">
            <div class="d-flex align-center justify-space-between">
              <div>
                <div class="text-overline text-medium-emphasis">PETICIONES</div>
                <div class="text-h4 font-weight-bold">{{ Number(stats.total_requests).toLocaleString('es-MX') }}</div>
                <div class="text-caption text-medium-emphasis">
                  {{ Number(stats.error_rate).toFixed(1) }}% errores ({{ Number(stats.error_requests).toLocaleString('es-MX') }})
                </div>
              </div>
              <v-avatar color="info" size="56" variant="tonal">
                <v-icon icon="mdi-api" size="28" />
              </v-avatar>
            </div>
          </v-card-text>
        </v-card>
      </v-col>

      <v-col cols="12" sm="6" lg="3">
        <v-card variant="elevated">
          <v-card-text class="pa-5">
            <div class="d-flex align-center justify-space-between">
              <div>
                <div class="text-overline text-medium-emphasis">USUARIOS ACTIVOS</div>
                <div class="text-h4 font-weight-bold">{{ Number(stats.active_users).toLocaleString('es-MX') }}</div>
                <div class="text-caption text-medium-emphasis">
                  ${{ Number(stats.total_wallet_balance).toFixed(2) }} total en wallets
                </div>
              </div>
              <v-avatar color="success" size="56" variant="tonal">
                <v-icon icon="mdi-account-group" size="28" />
              </v-avatar>
            </div>
          </v-card-text>
        </v-card>
      </v-col>
    </v-row>

    <!-- Row 2: Chart + Consumo por servicio -->
    <v-row class="mb-4">
      <v-col cols="12" md="7">
        <v-card variant="elevated" class="fill-height">
          <v-card-title class="d-flex align-center">
            <v-icon icon="mdi-chart-bar" class="mr-2" />
            Consumo diario (30 d&iacute;as)
          </v-card-title>
          <v-card-text>
            <div v-if="dailyUsage.length > 0" class="daily-chart" style="height: 280px;">
              <canvas ref="chartCanvas"></canvas>
            </div>
            <div v-else class="text-center text-medium-emphasis py-8">
              <v-icon icon="mdi-chart-line-variant" size="48" class="mb-2" />
              <div>Sin datos de consumo a&uacute;n</div>
            </div>
          </v-card-text>
        </v-card>
      </v-col>

      <v-col cols="12" md="5">
        <v-card variant="elevated" class="fill-height">
          <v-card-title class="d-flex align-center">
            <v-icon icon="mdi-chart-donut" class="mr-2" />
            Consumo por servicio
          </v-card-title>
          <v-card-text>
            <v-list density="compact">
              <v-list-item
                v-for="item in usageByFeature"
                :key="item.feature"
                :title="item.label"
                :subtitle="`${Number(item.peticiones).toLocaleString('es-MX')} peticiones`"
              >
                <template #append>
                  <div class="text-right">
                    <div class="font-weight-medium">
                      {{ Number(item.creditos).toLocaleString('es-MX') }}
                      <span class="text-caption text-medium-emphasis">cr&eacute;ditos</span>
                    </div>
                    <div class="text-caption text-medium-emphasis">
                      ${{ Number(item.costo_usd).toFixed(2) }} USD
                    </div>
                  </div>
                </template>
              </v-list-item>
              <v-list-item v-if="usageByFeature.length === 0">
                <v-list-item-title class="text-medium-emphasis text-center">
                  Sin consumo en los &uacute;ltimos 30 d&iacute;as
                </v-list-item-title>
              </v-list-item>
            </v-list>
          </v-card-text>
        </v-card>
      </v-col>
    </v-row>

    <!-- Row 3: Consumo por modelo + Top 10 usuarios -->
    <v-row class="mb-4">
      <v-col cols="12" md="6">
        <v-card variant="elevated">
          <v-card-title class="d-flex align-center">
            <v-icon icon="mdi-robot" class="mr-2" />
            Consumo por modelo
          </v-card-title>
          <v-data-table
            :headers="modelHeaders"
            :items="usageByModel"
            density="compact"
            hover
            :items-per-page="10"
          >
            <template #item.peticiones="{ item }">
              {{ Number(item.peticiones).toLocaleString('es-MX') }}
            </template>
            <template #item.creditos="{ item }">
              {{ Number(item.creditos).toLocaleString('es-MX') }}
            </template>
            <template #item.costo_usd="{ item }">
              ${{ Number(item.costo_usd).toFixed(2) }}
            </template>
            <template #item.tokens="{ item }">
              {{ Number(item.tokens).toLocaleString('es-MX') }}
            </template>
            <template #no-data>
              <div class="text-center text-medium-emphasis py-4">
                Sin datos de consumo por modelo
              </div>
            </template>
          </v-data-table>
        </v-card>
      </v-col>

      <v-col cols="12" md="6">
        <v-card variant="elevated">
          <v-card-title class="d-flex align-center">
            <v-icon icon="mdi-podium-gold" class="mr-2" />
            Top 10 usuarios
          </v-card-title>
          <v-data-table
            :headers="topUsersHeaders"
            :items="topUsers"
            density="compact"
            hover
            :items-per-page="10"
          >
            <template #item.peticiones="{ item }">
              {{ Number(item.peticiones).toLocaleString('es-MX') }}
            </template>
            <template #item.creditos="{ item }">
              {{ Number(item.creditos).toLocaleString('es-MX') }}
            </template>
            <template #item.costo_usd="{ item }">
              ${{ Number(item.costo_usd).toFixed(2) }}
            </template>
            <template #item.balance="{ item }">
              {{ Number(item.balance).toLocaleString('es-MX') }}
            </template>
            <template #no-data>
              <div class="text-center text-medium-emphasis py-4">
                Sin datos de usuarios
              </div>
            </template>
          </v-data-table>
        </v-card>
      </v-col>
    </v-row>

    <!-- Row 4: Recargas recientes -->
    <v-row>
      <v-col cols="12">
        <v-card variant="elevated">
          <v-card-title class="d-flex align-center">
            <v-icon icon="mdi-cash-plus" class="mr-2" />
            Recargas recientes
          </v-card-title>
          <v-data-table
            :headers="rechargeHeaders"
            :items="recentRecharges"
            density="compact"
            hover
            :items-per-page="15"
          >
            <template #item.credits="{ item }">
              {{ Number(item.credits).toLocaleString('es-MX') }}
            </template>
            <template #item.amount_usd="{ item }">
              ${{ Number(item.amount_usd).toFixed(2) }}
            </template>
            <template #item.status="{ item }">
              <v-chip
                size="x-small"
                variant="tonal"
                :color="rechargeStatusColor(item.status)"
              >
                {{ rechargeStatusLabel(item.status) }}
              </v-chip>
            </template>
            <template #item.created_at_human="{ item }">
              <span :title="item.created_at">{{ item.created_at_human }}</span>
            </template>
            <template #no-data>
              <div class="text-center text-medium-emphasis py-8">
                <v-icon icon="mdi-cash-plus" size="48" class="mb-2" />
                <div>Sin recargas registradas</div>
              </div>
            </template>
          </v-data-table>
        </v-card>
      </v-col>
    </v-row>
  </div>
</template>

<script setup>
import { ref, onMounted, watch, onUnmounted } from 'vue'
import { Head, Link } from '@inertiajs/vue3'
import { useTheme } from 'vuetify'
import { useLocale } from '@/composables/useLocale'

const { tr, trEn } = useLocale()

const props = defineProps({
  stats: Object,
  dailyUsage: Array,
  usageByFeature: Array,
  usageByModel: Array,
  topUsers: Array,
  recentRecharges: Array,
})

// --- Navegaci&oacute;n admin tabs ---
const adminTabs = [
  { name: 'dashboard', label: tr('Dashboard'), icon: 'mdi-view-dashboard', href: route('v2.admin.ai-credits.dashboard') },
  { name: 'users', label: tr('Usuarios'), icon: 'mdi-account-group', href: route('v2.admin.ai-credits.users') },
  { name: 'models', label: tr('Modelos'), icon: 'mdi-robot', href: route('v2.admin.ai-credits.models') },
  { name: 'profitability', label: tr('Rentabilidad'), icon: 'mdi-chart-areaspline', href: route('v2.admin.ai-credits.profitability') },
]

function isCurrentPage(name) {
  return route().current(`v2.admin.ai-credits.${name}`)
}

// --- Table headers ---
const modelHeaders = [
  { title: tr('Modelo'), key: 'model_name' },
  { title: tr('Proveedor'), key: 'provider' },
  { title: tr('Peticiones'), key: 'peticiones', align: 'end' },
  { title: tr('Cr\u00e9ditos'), key: 'creditos', align: 'end' },
  { title: tr('Costo USD'), key: 'costo_usd', align: 'end' },
  { title: tr('Tokens'), key: 'tokens', align: 'end' },
]

const topUsersHeaders = [
  { title: tr('Nombre'), key: 'name' },
  { title: tr('Email'), key: 'email' },
  { title: tr('Peticiones'), key: 'peticiones', align: 'end' },
  { title: tr('Cr\u00e9ditos'), key: 'creditos', align: 'end' },
  { title: tr('Costo USD'), key: 'costo_usd', align: 'end' },
  { title: tr('Saldo'), key: 'balance', align: 'end' },
]

const rechargeHeaders = [
  { title: tr('Usuario'), key: 'user_name' },
  { title: tr('Cr\u00e9ditos'), key: 'credits', align: 'end' },
  { title: tr('Monto USD'), key: 'amount_usd', align: 'end' },
  { title: tr('M\u00e9todo'), key: 'payment_method' },
  { title: trEn('estatus')('Estado'), key: 'status' },
  { title: tr('Cu\u00e1ndo'), key: 'created_at_human' },
]

// --- Recharge status helpers ---
function rechargeStatusColor(status) {
  const colors = {
    completed: 'success',
    pending: 'warning',
    failed: 'error',
    refunded: 'info',
  }
  return colors[status] || 'default'
}

function rechargeStatusLabel(status) {
  const labels = {
    completed: tr('Completada'),
    pending: tr('Pendiente'),
    failed: tr('Fallida'),
    refunded: tr('Reembolsada'),
  }
  return labels[status] || status
}

// --- Chart (dual axis: cr&eacute;ditos + costo USD) ---
const chartCanvas = ref(null)
const theme = useTheme()
let chartInstance = null

async function renderChart() {
  if (!chartCanvas.value || props.dailyUsage.length === 0) return

  const { Chart, registerables } = await import('chart.js')
  Chart.register(...registerables)

  if (chartInstance) chartInstance.destroy()

  const isDark = theme.global.current.value.dark
  const textColor = isDark ? 'rgba(255,255,255,0.7)' : 'rgba(0,0,0,0.6)'
  const gridColor = isDark ? 'rgba(255,255,255,0.08)' : 'rgba(0,0,0,0.06)'

  const labels = props.dailyUsage.map(d => {
    const date = new Date(d.fecha + 'T12:00:00')
    return date.toLocaleDateString('es-MX', { day: 'numeric', month: 'short' })
  })
  const creditosData = props.dailyUsage.map(d => d.creditos)
  const costoData = props.dailyUsage.map(d => d.costo_usd)

  chartInstance = new Chart(chartCanvas.value, {
    type: 'bar',
    data: {
      labels,
      datasets: [
        {
          label: tr('Cr\u00e9ditos'),
          data: creditosData,
          backgroundColor: isDark ? 'rgba(0, 137, 123, 0.6)' : 'rgba(0, 137, 123, 0.5)',
          borderColor: 'rgba(0, 137, 123, 1)',
          borderWidth: 1,
          borderRadius: 4,
          yAxisID: 'y',
          order: 2,
        },
        {
          label: tr('Costo USD'),
          data: costoData,
          type: 'line',
          borderColor: isDark ? 'rgba(239, 83, 80, 0.9)' : 'rgba(211, 47, 47, 0.9)',
          backgroundColor: isDark ? 'rgba(239, 83, 80, 0.15)' : 'rgba(211, 47, 47, 0.1)',
          borderWidth: 2,
          pointRadius: 3,
          pointHoverRadius: 5,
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
        tooltip: {
          callbacks: {
            afterLabel: (ctx) => {
              const item = props.dailyUsage[ctx.dataIndex]
              if (ctx.datasetIndex === 0) {
                return `${Number(item.peticiones).toLocaleString('es-MX')} peticiones \u00b7 ${Number(item.tokens).toLocaleString('es-MX')} tokens`
              }
              return ''
            },
          },
        },
      },
      scales: {
        y: {
          type: 'linear',
          position: 'left',
          beginAtZero: true,
          title: { display: true, text: tr('Cr\u00e9ditos'), color: textColor },
          grid: { color: gridColor },
          ticks: { color: textColor },
        },
        y1: {
          type: 'linear',
          position: 'right',
          beginAtZero: true,
          title: { display: true, text: tr('Costo USD ($)'), color: textColor },
          grid: { drawOnChartArea: false },
          ticks: {
            color: textColor,
            callback: (value) => '$' + Number(value).toFixed(2),
          },
        },
        x: {
          grid: { display: false },
          ticks: { color: textColor, maxRotation: 45 },
        },
      },
    },
  })
}

onMounted(renderChart)
watch(() => props.dailyUsage, renderChart, { deep: true })
watch(() => theme.global.current.value.dark, renderChart)

onUnmounted(() => {
  if (chartInstance) {
    chartInstance.destroy()
    chartInstance = null
  }
})
</script>
