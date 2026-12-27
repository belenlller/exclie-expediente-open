// resources/js/composables/useConfirmDialog.js

import { ref, readonly } from 'vue'
import { tr } from '../i18n/interfaz/index.js'

// Estado global compartido (singleton) — un solo v-dialog en LayoutV2.vue
const isOpen = ref(false)
const title = ref('')
const message = ref('')
const confirmText = ref('Confirmar')
const cancelText = ref('Cancelar')
const confirmColor = ref('error')
const confirmIcon = ref('')
const dialogIcon = ref('mdi-alert')
const loading = ref(false)

let _onConfirm = null
let _onCancel = null

export function useConfirmDialog() {
  /**
   * Abre un diálogo de confirmación y retorna una Promise.
   *
   * @param {Object} options
   * @param {string} options.message - Pregunta al usuario (required)
   * @param {string} [options.title='Confirmar'] - Título del diálogo
   * @param {string} [options.confirmText='Sí, eliminar'] - Texto del botón confirmar
   * @param {string} [options.cancelText='Cancelar'] - Texto del botón cancelar
   * @param {string} [options.confirmColor='error'] - Color del botón confirmar ('error'|'success'|'primary'|'warning')
   * @param {string} [options.confirmIcon] - Ícono mdi del botón confirmar
   * @param {string} [options.icon='mdi-alert'] - Ícono grande del diálogo
   * @returns {Promise<boolean>} - true si confirmó, false si canceló
   */
  function confirm(options = {}) {
    message.value = options.message || tr('¿Estás seguro?')
    title.value = options.title || tr('Confirmar')
    confirmText.value = options.confirmText || tr('Sí, eliminar')
    cancelText.value = options.cancelText || tr('Cancelar')
    confirmColor.value = options.confirmColor || 'error'
    confirmIcon.value = options.confirmIcon || ''
    dialogIcon.value = options.icon || 'mdi-alert'
    loading.value = false
    isOpen.value = true

    return new Promise((resolve) => {
      _onConfirm = () => {
        isOpen.value = false
        resolve(true)
      }
      _onCancel = () => {
        isOpen.value = false
        resolve(false)
      }
    })
  }

  /**
   * Shorthand para confirmación de eliminación (el caso más común en V1).
   * @param {string} itemName - Nombre del item a eliminar
   * @returns {Promise<boolean>}
   */
  function confirmDelete(itemName) {
    return confirm({
      message: tr`¿Estás seguro de eliminar "${itemName}"?`,
      title: tr('Confirmar eliminación'),
      confirmText: tr('Sí, eliminar'),
      confirmColor: 'error',
      icon: 'mdi-delete-alert',
    })
  }

  /**
   * Alias posicional para call sites legacy: open(title, message).
   * Equivale a confirm({ title, message }).
   */
  function open(title, message) {
    return confirm({ title, message })
  }

  /** Ejecutar acción de confirmación (llamado desde template del dialog) */
  function handleConfirm() {
    if (_onConfirm) _onConfirm()
  }

  /** Ejecutar acción de cancelación (llamado desde template del dialog) */
  function handleCancel() {
    if (_onCancel) _onCancel()
  }

  return {
    // Estado reactivo (para v-dialog en LayoutV2)
    isOpen,
    title: readonly(title),
    message: readonly(message),
    confirmText: readonly(confirmText),
    cancelText: readonly(cancelText),
    confirmColor: readonly(confirmColor),
    confirmIcon: readonly(confirmIcon),
    dialogIcon: readonly(dialogIcon),
    loading,

    // Métodos
    confirm,
    confirmDelete,
    open,
    handleConfirm,
    handleCancel,
  }
}
