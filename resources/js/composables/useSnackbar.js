// resources/js/composables/useSnackbar.js

import { ref, readonly } from 'vue'

// Estado global compartido (singleton) — un solo v-snackbar en LayoutV2.vue
const visible = ref(false)
const message = ref('')
const color = ref('success')
const timeout = ref(3000)
const icon = ref('')

export function useSnackbar() {
  /**
   * Muestra un snackbar genérico.
   * @param {Object} options
   * @param {string} options.message - Texto a mostrar (required)
   * @param {string} options.color - Color Vuetify: 'success'|'error'|'warning'|'info' (default: 'success')
   * @param {number} options.timeout - Milisegundos antes de auto-cerrar (default: 3000)
   * @param {string} options.icon - Icono mdi opcional (default: auto por color)
   */
  function show(options = {}) {
    // Si mandaron (message, color) como strings
    if (typeof options === 'string') {
      const colorArg = arguments.length > 1 ? arguments[1] : 'success';
      options = { message: options, color: colorArg };
    }

    // Mapeo de iconos por defecto según color (equivale a severity de PrimeVue)
    const iconMap = {
      success: 'mdi-check-circle',
      error: 'mdi-alert-circle',
      warning: 'mdi-alert',
      info: 'mdi-information',
    }

    message.value = options.message || ''
    color.value = options.color || 'success'
    timeout.value = options.timeout || 3000
    icon.value = options.icon || iconMap[color.value] || ''

    // Forzar re-render si ya estaba visible (para toasts consecutivos)
    visible.value = false
    requestAnimationFrame(() => {
      visible.value = true
    })
  }

  /**
   * Shorthand: success
   * Equivale a: toast.add({ severity: 'success', summary: title, detail: msg, life: 2500 })
   * @param {string} msg - Mensaje
   * @param {number} [life=2500] - Timeout en ms
   */
  function showSuccess(msg, life = 2500) {
    show({ message: msg, color: 'success', timeout: life })
  }

  /**
   * Shorthand: error
   * Equivale a: toast.add({ severity: 'error', summary: 'Error', detail: msg, life: 4000 })
   * @param {string} msg - Mensaje
   * @param {number} [life=4000] - Timeout en ms
   */
  function showError(msg, life = 4000) {
    show({ message: msg, color: 'error', timeout: life })
  }

  /**
   * Shorthand: warning
   * @param {string} msg - Mensaje
   * @param {number} [life=3000] - Timeout en ms
   */
  function showWarning(msg, life = 3000) {
    show({ message: msg, color: 'warning', timeout: life })
  }

  /**
   * Shorthand: info
   * @param {string} msg - Mensaje
   * @param {number} [life=2000] - Timeout en ms
   */
  function showInfo(msg, life = 2000) {
    show({ message: msg, color: 'info', timeout: life })
  }

  return {
    // Estado reactivo (para v-snackbar en LayoutV2)
    visible,
    message: readonly(message),
    color: readonly(color),
    timeout: readonly(timeout),
    icon: readonly(icon),

    // Métodos
    show,
    showSuccess,
    showError,
    showWarning,
    showInfo,
  }
}
