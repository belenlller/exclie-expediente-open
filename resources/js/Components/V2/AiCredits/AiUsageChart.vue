<template>
  <v-card variant="elevated">
    <v-card-title class="d-flex align-center">
      <v-icon icon="mdi-chart-line" class="mr-2" />
      Consumo &uacute;ltimos 30 d&iacute;as
    </v-card-title>
    <v-card-text>
      <div v-if="dailyUsage.length > 0" class="usage-chart" style="height: 280px;">
        <canvas ref="chartCanvas"></canvas>
      </div>
      <div v-else class="text-center text-medium-emphasis py-8">
        <v-icon icon="mdi-chart-line-variant" size="48" class="mb-2" />
        <div>Sin datos de consumo a&uacute;n</div>
      </div>
    </v-card-text>
  </v-card>
</template>

<script setup>
import { ref, onMounted, watch, onUnmounted } from 'vue'
import { useTheme } from 'vuetify'
import { useLocale } from '@/composables/useLocale'

const { tr } = useLocale()

const props = defineProps({
  dailyUsage: { type: Array, default: () => [] },
})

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
  const data = props.dailyUsage.map(d => d.creditos)

  chartInstance = new Chart(chartCanvas.value, {
    type: 'bar',
    data: {
      labels,
      datasets: [{
        label: tr('Cr\u00e9ditos consumidos'),
        data,
        backgroundColor: isDark ? 'rgba(0, 137, 123, 0.6)' : 'rgba(0, 137, 123, 0.5)',
        borderColor: 'rgba(0, 137, 123, 1)',
        borderWidth: 1,
        borderRadius: 4,
      }],
    },
    options: {
      responsive: true,
      maintainAspectRatio: false,
      plugins: {
        legend: { display: false },
        tooltip: {
          callbacks: {
            afterLabel: (ctx) => {
              const item = props.dailyUsage[ctx.dataIndex]
              return tr`${item.peticiones} peticiones \u00b7 ${item.tokens.toLocaleString()} tokens`
            },
          },
        },
      },
      scales: {
        y: {
          beginAtZero: true,
          title: { display: true, text: tr('Cr\u00e9ditos'), color: textColor },
          grid: { color: gridColor },
          ticks: { color: textColor },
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
watch(() => props.dailyUsage, renderChart, { deep: true })
watch(() => theme.global.current.value.dark, renderChart)

onUnmounted(() => {
  if (chartInstance) {
    chartInstance.destroy()
    chartInstance = null
  }
})
</script>
