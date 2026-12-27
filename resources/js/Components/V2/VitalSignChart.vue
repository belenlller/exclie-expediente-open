<template>
  <v-card elevation="0" class="pa-4">
    <div class="d-flex align-center ga-2 mb-3">
      <v-icon :color="chartConfig.iconColor">{{ chartConfig.icon }}</v-icon>
      <h6 class="text-h6">{{ chartConfig.title }}</h6>
    </div>

    <div :style="{ height: `${height}px` }">
      <Line v-if="chartData" :data="chartData" :options="chartOptions" />
    </div>
  </v-card>
</template>

<script setup>
import { computed, ref, onMounted } from 'vue'
import { Line } from 'vue-chartjs'
import {
  Chart as ChartJS,
  CategoryScale,
  LinearScale,
  PointElement,
  LineElement,
  Title,
  Tooltip,
  Legend,
  Filler,
} from 'chart.js'
import { useTheme } from 'vuetify'
import { useLocale } from '@/composables/useLocale'

const { tr } = useLocale()

ChartJS.register(CategoryScale, LinearScale, PointElement, LineElement, Title, Tooltip, Legend, Filler)

const props = defineProps({
  type: {
    type: String,
    required: true,
    validator: (v) => ['blood_pressure', 'glucose', 'oxygen_pulse'].includes(v),
  },
  data: {
    type: Array,
    default: () => [],
  },
  height: {
    type: Number,
    default: 300,
  },
})

const theme = useTheme()
const themeColors = ref({})

onMounted(() => {
  const el = document.querySelector('.v-application')
  if (el) {
    const styles = getComputedStyle(el)
    themeColors.value = {
      error: styles.getPropertyValue('--v-theme-error').trim(),
      warning: styles.getPropertyValue('--v-theme-warning').trim(),
      info: styles.getPropertyValue('--v-theme-info').trim(),
      success: styles.getPropertyValue('--v-theme-success').trim(),
      primary: styles.getPropertyValue('--v-theme-primary').trim(),
      onSurface: styles.getPropertyValue('--v-theme-on-surface').trim(),
    }
  }
})

const rgbColor = (token, alpha = 1) => {
  const rgb = themeColors.value[token]
  if (!rgb) return `rgba(128,128,128,${alpha})`
  return `rgba(${rgb},${alpha})`
}

const configs = {
  blood_pressure: {
    icon: 'mdi-heart',
    iconColor: 'error',
    title: tr('Presión Arterial'),
    yLabel: 'mmHg',
  },
  glucose: {
    icon: 'mdi-chart-line',
    iconColor: 'warning',
    title: tr('Glucosa'),
    yLabel: 'mg/dL',
  },
  oxygen_pulse: {
    icon: 'mdi-lightning-bolt',
    iconColor: 'info',
    title: tr('Oximetría y Pulso'),
    yLabel: tr('lpm'),
  },
}

const chartConfig = computed(() => configs[props.type])

const labels = computed(() => props.data.map((d) => d.date))

const chartData = computed(() => {
  if (!props.data.length) return null

  if (props.type === 'blood_pressure') {
    return {
      labels: labels.value,
      datasets: [
        {
          label: tr('Sistólica'),
          data: props.data.map((d) => d.values.systolic),
          borderColor: rgbColor('error'),
          backgroundColor: rgbColor('error', 0.1),
          tension: 0.3,
          pointRadius: 4,
        },
        {
          label: tr('Diastólica'),
          data: props.data.map((d) => d.values.diastolic),
          borderColor: rgbColor('warning'),
          backgroundColor: rgbColor('warning', 0.1),
          tension: 0.3,
          pointRadius: 4,
        },
        {
          label: tr('Límite Normal'),
          data: props.data.map(() => 120),
          borderColor: rgbColor('onSurface', 0.3),
          borderDash: [5, 5],
          pointRadius: 0,
          fill: false,
        },
      ],
    }
  }

  if (props.type === 'glucose') {
    return {
      labels: labels.value,
      datasets: [
        {
          label: tr('Glucosa'),
          data: props.data.map((d) => d.values.glucose),
          borderColor: rgbColor('warning'),
          backgroundColor: rgbColor('warning', 0.15),
          fill: true,
          tension: 0.3,
          pointRadius: 4,
        },
        {
          label: tr('Normal Ayuno'),
          data: props.data.map(() => 100),
          borderColor: rgbColor('onSurface', 0.3),
          borderDash: [5, 5],
          pointRadius: 0,
          fill: false,
        },
      ],
    }
  }

  // oxygen_pulse
  return {
    labels: labels.value,
    datasets: [
      {
        label: tr('Pulso'),
        data: props.data.map((d) => d.values.pulse),
        borderColor: rgbColor('info'),
        backgroundColor: rgbColor('info', 0.15),
        fill: true,
        tension: 0.3,
        pointRadius: 4,
        yAxisID: 'y',
      },
      {
        label: tr('Sat O₂'),
        data: props.data.map((d) => d.values.saturation),
        borderColor: rgbColor('primary', 0.8),
        borderDash: [4, 4],
        tension: 0.3,
        pointRadius: 4,
        fill: false,
        yAxisID: 'y1',
      },
    ],
  }
})

const isDark = computed(() => theme.global.current.value.dark)

const chartOptions = computed(() => {
  const gridColor = isDark.value ? 'rgba(255,255,255,0.08)' : 'rgba(0,0,0,0.08)'
  const textColor = isDark.value ? 'rgba(255,255,255,0.7)' : 'rgba(0,0,0,0.6)'

  const base = {
    responsive: true,
    maintainAspectRatio: false,
    plugins: {
      legend: {
        position: 'bottom',
        labels: { color: textColor, usePointStyle: true, padding: 16 },
      },
    },
    scales: {
      x: {
        grid: { color: gridColor },
        ticks: { color: textColor },
      },
      y: {
        grid: { color: gridColor },
        ticks: { color: textColor },
        title: {
          display: true,
          text: chartConfig.value.yLabel,
          color: textColor,
        },
      },
    },
  }

  if (props.type === 'oxygen_pulse') {
    base.scales.y.title.text = tr('lpm')
    base.scales.y1 = {
      position: 'right',
      grid: { drawOnChartArea: false },
      ticks: { color: textColor },
      title: { display: true, text: '%', color: textColor },
    }
  }

  return base
})
</script>
