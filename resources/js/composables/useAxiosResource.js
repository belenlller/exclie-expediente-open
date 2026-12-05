// resources/js/composables/useAxiosResource.js

import { ref, reactive, readonly } from 'vue'

/**
 * Composable para CRUD genérico via axios (no Inertia).
 * Diseñado para controladores API-only como Nutrition, Messages, etc.
 *
 * @param {string} baseUrl - URL base del recurso (e.g., '/nutrition/foods')
 * @param {Object} [options]
 * @param {number} [options.perPage=50] - Items por página
 * @param {Function} [options.onError] - Callback de error global (recibe error object)
 */
export function useAxiosResource(baseUrl, options = {}) {
  const { perPage = 50, onError = null } = options

  // --- Estado ---
  const data = ref([])           // Items de la página actual
  const loading = ref(false)     // Loading para operaciones de lectura
  const saving = ref(false)      // Loading para operaciones de escritura
  const error = ref(null)        // Último error

  // Paginación — estructura compatible con Laravel
  const pagination = reactive({
    page: 1,
    lastPage: 1,
    total: 0,
    perPage: perPage,
  })

  // --- Helpers ---
  function handleError(e, context = '') {
    const msg = e.response?.data?.message || e.message || 'Error desconocido'
    error.value = { message: msg, context, status: e.response?.status }
    if (onError) onError(error.value)
    console.error(`[useAxiosResource] ${context}:`, msg)
  }

  function buildUrl(id = null, suffix = '') {
    let url = baseUrl
    if (id) url += `/${id}`
    if (suffix) url += `/${suffix}`
    return url
  }

  // --- CRUD Methods ---

  /**
   * GET lista paginada.
   * @param {number} [page=1] - Número de página
   * @param {Object} [params={}] - Query params adicionales (q, filters, etc.)
   * @returns {Promise<Array>} - Items de la página
   */
  async function index(page = 1, params = {}) {
    loading.value = true
    error.value = null
    try {
      const res = await window.axios.get(baseUrl, {
        params: {
          page,
          per_page: pagination.perPage,
          ...params,
        },
      })

      // Soportar respuesta paginada de Laravel o array directo
      if (res.data?.data && res.data?.current_page !== undefined) {
        data.value = res.data.data
        pagination.page = res.data.current_page
        pagination.lastPage = res.data.last_page
        pagination.total = res.data.total
      } else if (Array.isArray(res.data)) {
        data.value = res.data
        pagination.total = res.data.length
      } else if (res.data?.data) {
        data.value = res.data.data
      }

      return data.value
    } catch (e) {
      handleError(e, 'index')
      return []
    } finally {
      loading.value = false
    }
  }

  /**
   * POST crear nuevo recurso.
   * @param {Object} payload - Datos del recurso
   * @returns {Promise<Object|null>} - Recurso creado o null si falló
   */
  async function store(payload) {
    saving.value = true
    error.value = null
    try {
      const res = await window.axios.post(baseUrl, payload)
      return res.data
    } catch (e) {
      handleError(e, 'store')
      return null
    } finally {
      saving.value = false
    }
  }

  /**
   * GET un recurso específico.
   * @param {number|string} id
   * @returns {Promise<Object|null>}
   */
  async function show(id) {
    loading.value = true
    error.value = null
    try {
      const res = await window.axios.get(buildUrl(id))
      return res.data?.data || res.data
    } catch (e) {
      handleError(e, 'show')
      return null
    } finally {
      loading.value = false
    }
  }

  /**
   * PUT actualizar recurso existente.
   * @param {number|string} id
   * @param {Object} payload
   * @returns {Promise<Object|null>}
   */
  async function update(id, payload) {
    saving.value = true
    error.value = null
    try {
      const res = await window.axios.put(buildUrl(id), payload)
      return res.data
    } catch (e) {
      handleError(e, 'update')
      return null
    } finally {
      saving.value = false
    }
  }

  /**
   * DELETE eliminar recurso.
   * @param {number|string} id
   * @returns {Promise<boolean>} - true si se eliminó exitosamente
   */
  async function destroy(id) {
    saving.value = true
    error.value = null
    try {
      await window.axios.delete(buildUrl(id))
      return true
    } catch (e) {
      handleError(e, 'destroy')
      return false
    } finally {
      saving.value = false
    }
  }

  /**
   * Recargar la página actual (shorthand).
   * @param {Object} [params={}] - Params extra
   */
  async function refresh(params = {}) {
    return index(pagination.page, params)
  }

  /**
   * Llamada custom a un sub-endpoint (e.g., '/nutrition/foods/123/portions').
   * @param {string} method - 'get'|'post'|'put'|'delete'
   * @param {string} url - URL completa o relativa
   * @param {Object} [payload] - Datos (para post/put)
   * @returns {Promise<any>}
   */
  async function custom(method, url, payload = null) {
    const isWrite = ['post', 'put', 'patch'].includes(method)
    if (isWrite) saving.value = true
    else loading.value = true
    error.value = null

    try {
      const res = payload
        ? await window.axios[method](url, payload)
        : await window.axios[method](url)
      return res.data
    } catch (e) {
      handleError(e, `custom ${method} ${url}`)
      return null
    } finally {
      saving.value = false
      loading.value = false
    }
  }

  return {
    // Estado
    data: readonly(data),
    loading: readonly(loading),
    saving: readonly(saving),
    error: readonly(error),
    pagination,

    // CRUD
    index,
    store,
    show,
    update,
    destroy,
    refresh,
    custom,
  }
}
