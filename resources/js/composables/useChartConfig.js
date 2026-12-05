// resources/js/composables/useChartConfig.js

import { computed } from 'vue'
import { useTheme } from 'vuetify'

/**
 * Composable para configurar Chart.js con colores de Vuetify/MD3.
 * Los colores se adaptan automáticamente al cambiar light/dark mode.
 */
export function useChartConfig() {
  const theme = useTheme()

  // --- Colores del tema actual ---
  const colors = computed(() => {
    const current = theme.current.value.colors
    const isDark = theme.current.value.dark

    return {
      primary: current.primary,
      secondary: current.secondary,
      success: current.success,
      error: current.error,
      warning: current.warning,
      info: current.info,

      // Colores de superficie para grids y textos
      textPrimary: isDark ? 'rgba(255,255,255,0.87)' : 'rgba(0,0,0,0.87)',
      textSecondary: isDark ? 'rgba(255,255,255,0.60)' : 'rgba(0,0,0,0.60)',
      gridColor: isDark ? 'rgba(255,255,255,0.12)' : 'rgba(0,0,0,0.12)',
      surface: current.surface,
    }
  })

  /**
   * Convierte un color hex a rgba con alpha.
   * @param {string} hex - Color en formato #RRGGBB
   * @param {number} alpha - Opacidad (0-1)
   */
  function hexToRgba(hex, alpha = 1) {
    const r = parseInt(hex.slice(1, 3), 16)
    const g = parseInt(hex.slice(3, 5), 16)
    const b = parseInt(hex.slice(5, 7), 16)
    return `rgba(${r}, ${g}, ${b}, ${alpha})`
  }

  // --- Opciones base compartidas ---

  /** Opciones base para todos los charts (responsive, grids, tooltips) */
  function baseOptions(overrides = {}) {
    const c = colors.value
    return {
      responsive: true,
      maintainAspectRatio: false,
      plugins: {
        legend: {
          display: overrides.showLegend ?? false,
          labels: {
            color: c.textPrimary,
            usePointStyle: true,
            padding: 16,
            font: { family: "'Inter', 'DM Sans', sans-serif", size: 13 },
          },
        },
        tooltip: {
          backgroundColor: c.surface,
          titleColor: c.textPrimary,
          bodyColor: c.textSecondary,
          borderColor: c.gridColor,
          borderWidth: 1,
          cornerRadius: 12,
          padding: 12,
          displayColors: true,
          ...(overrides.tooltip || {}),
        },
      },
      scales: {
        x: {
          grid: { color: c.gridColor, drawBorder: false },
          ticks: { color: c.textSecondary, font: { size: 12 } },
          ...(overrides.xAxis || {}),
        },
        y: {
          beginAtZero: true,
          grid: { color: c.gridColor, drawBorder: false },
          ticks: { color: c.textSecondary, font: { size: 12 } },
          ...(overrides.yAxis || {}),
        },
      },
      ...(overrides.extra || {}),
    }
  }

  // --- Configuraciones por tipo de chart ---

  /**
   * Configuración para chart de líneas (e.g., ingresos mensuales).
   * @param {Object} params
   * @param {string[]} params.labels - Etiquetas del eje X
   * @param {number[]} params.data - Datos
   * @param {string} [params.label=''] - Label del dataset
   * @param {string} [params.colorKey='primary'] - Clave de color ('primary'|'secondary'|'success'|etc.)
   * @param {boolean} [params.fill=true] - Rellenar área bajo la curva
   * @param {Object} [params.optionOverrides={}] - Overrides de opciones
   */
  function lineConfig({ labels, data, label = '', colorKey = 'primary', fill = true, optionOverrides = {} }) {
    const c = colors.value
    const mainColor = c[colorKey] || c.primary

    return {
      data: {
        labels,
        datasets: [
          {
            label,
            data,
            backgroundColor: fill ? hexToRgba(mainColor, 0.15) : 'transparent',
            borderColor: mainColor,
            borderWidth: 2,
            fill,
            tension: 0.4,
            pointRadius: 4,
            pointHoverRadius: 6,
            pointBackgroundColor: mainColor,
            pointBorderColor: c.surface,
            pointBorderWidth: 2,
          },
        ],
      },
      options: baseOptions(optionOverrides),
    }
  }

  /**
   * Configuración para chart de barras.
   * @param {Object} params
   * @param {string[]} params.labels
   * @param {number[]} params.data
   * @param {string} [params.label='']
   * @param {string} [params.colorKey='primary']
   * @param {Object} [params.optionOverrides={}]
   */
  function barConfig({ labels, data, label = '', colorKey = 'primary', optionOverrides = {} }) {
    const c = colors.value
    const mainColor = c[colorKey] || c.primary

    return {
      data: {
        labels,
        datasets: [
          {
            label,
            data,
            backgroundColor: hexToRgba(mainColor, 0.7),
            borderColor: mainColor,
            borderWidth: 1,
            borderRadius: 6,
            hoverBackgroundColor: mainColor,
          },
        ],
      },
      options: baseOptions({
        ...optionOverrides,
        extra: { barPercentage: 0.6, categoryPercentage: 0.8 },
      }),
    }
  }

  /**
   * Configuración para chart de dona/pie.
   * @param {Object} params
   * @param {string[]} params.labels
   * @param {number[]} params.data
   * @param {string[]} [params.colorKeys] - Claves de color para cada segmento
   * @param {Object} [params.optionOverrides={}]
   */
  function doughnutConfig({ labels, data, colorKeys = null, optionOverrides = {} }) {
    const c = colors.value
    const defaultColors = ['primary', 'secondary', 'success', 'warning', 'error', 'info']
    const bgColors = (colorKeys || defaultColors).map((key) => hexToRgba(c[key] || c.primary, 0.8))
    const borderColors = (colorKeys || defaultColors).map((key) => c[key] || c.primary)

    return {
      data: {
        labels,
        datasets: [
          {
            data,
            backgroundColor: bgColors,
            borderColor: borderColors,
            borderWidth: 2,
            hoverOffset: 8,
          },
        ],
      },
      options: {
        responsive: true,
        maintainAspectRatio: false,
        cutout: '65%',
        plugins: {
          legend: {
            display: true,
            position: 'bottom',
            labels: {
              color: c.textPrimary,
              usePointStyle: true,
              padding: 16,
              font: { size: 13 },
            },
          },
          tooltip: {
            backgroundColor: c.surface,
            titleColor: c.textPrimary,
            bodyColor: c.textSecondary,
            borderColor: c.gridColor,
            borderWidth: 1,
            cornerRadius: 12,
          },
        },
        ...(optionOverrides.extra || {}),
      },
    }
  }

  /**
   * Formateador de moneda para tooltips y ejes (MXN, es-MX).
   * Usar como: tooltip.callbacks.label o scales.y.ticks.callback
   */
  function currencyFormatter(value) {
    return '$' + Number(value).toLocaleString('es-MX', {
      minimumFractionDigits: 2,
      maximumFractionDigits: 2,
    })
  }

  return {
    colors,
    hexToRgba,
    baseOptions,
    lineConfig,
    barConfig,
    doughnutConfig,
    currencyFormatter,
  }
}
