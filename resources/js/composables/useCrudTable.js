// resources/js/composables/useCrudTable.js

import { ref, reactive, watch, computed } from 'vue'
import { router } from '@inertiajs/vue3'
import { debounce } from 'lodash'
import { matchesSearch } from '@/Utils/searchText'

/**
 * Composable para manejar v-data-table-server con paginación Laravel.
 *
 * Soporta dos modos:
 * - 'inertia' (default): paginación via router.get() — para páginas Inertia normales
 * - 'local': datos pasados como prop, filtrado client-side — para datasets pequeños
 *
 * @param {Object} options
 * @param {string} options.routeName - Nombre de ruta Inertia (e.g., 'admin.services.index')
 * @param {Object} [options.initialFilters={}] - Filtros iniciales desde props.filters
 * @param {string} [options.mode='inertia'] - 'inertia' | 'local'
 * @param {number} [options.debounceMs=400] - Debounce para búsqueda (solo modo inertia)
 */
export function useCrudTable(options = {}) {
  const {
    routeName = '',
    initialFilters = {},
    mode = 'inertia',
    debounceMs = 400,
  } = options

  // --- Estado ---
  const search = ref(initialFilters.search || '')
  const loading = ref(false)
  const filters = reactive({ ...initialFilters })

  // Paginación — estructura compatible con Laravel
  // Laravel manda: { data, current_page, per_page, total, last_page, from, to, links }
  // Vuetify v-data-table-server espera: itemsPerPage, page, sortBy en @update:options
  const serverOptions = ref({
    page: 1,
    itemsPerPage: initialFilters.per_page || 15,
    sortBy: [],
  })

  // --- Funciones ---

  /**
   * Navega a la ruta con los filtros actuales (modo inertia).
   * Llamado automáticamente por debounced search y paginación.
   */
  function fetchItems(extraParams = {}) {
    if (mode !== 'inertia' || !routeName) return

    loading.value = true

    const params = {
      page: serverOptions.value.page,
      per_page: serverOptions.value.itemsPerPage,
      search: search.value || undefined,
      ...filters,
      ...extraParams,
    }

    // Limpiar undefined/null/empty string
    Object.keys(params).forEach((key) => {
      if (params[key] === undefined || params[key] === null || params[key] === '') {
        delete params[key]
      }
    })

    router.get(route(routeName), params, {
      preserveState: true,
      preserveScroll: true,
      onFinish: () => {
        loading.value = false
      },
    })
  }

  /** Debounced search — se dispara automáticamente al cambiar search */
  const debouncedFetch = debounce(() => {
    serverOptions.value.page = 1 // Reset a página 1 al buscar
    fetchItems()
  }, debounceMs)

  /** Handler para @update:options de v-data-table-server */
  function onUpdateOptions(newOptions) {
    serverOptions.value.page = newOptions.page
    serverOptions.value.itemsPerPage = newOptions.itemsPerPage
    serverOptions.value.sortBy = newOptions.sortBy || []
    fetchItems()
  }

  /** Resetear todos los filtros y recargar */
  function clearFilters() {
    search.value = ''
    Object.keys(filters).forEach((key) => {
      if (key !== 'per_page') filters[key] = null
    })
    serverOptions.value.page = 1
    fetchItems()
  }

  /** Actualizar un filtro específico y recargar */
  function setFilter(key, value) {
    filters[key] = value
    serverOptions.value.page = 1
    fetchItems()
  }

  // --- Modo local: filtrado client-side ---

  /**
   * Para modo 'local': filtra un array en memoria.
   * @param {Array} items - Array completo de items
   * @param {Array<string>} searchFields - Campos donde buscar
   * @returns {ComputedRef<Array>} - Items filtrados
   */
  function localFilter(items, searchFields = []) {
    return computed(() => {
      const q = String(search.value || '').trim()
      if (!q || !items) return items || []
      // Sin distinguir acentos ni mayúsculas («jose» encuentra «José»).
      return items.filter((item) =>
        matchesSearch(q, searchFields.map((field) => field.split('.').reduce((obj, key) => obj?.[key], item)))
      )
    })
  }

  // --- Watch search (auto-fetch en modo inertia) ---
  if (mode === 'inertia') {
    watch(search, () => {
      debouncedFetch()
    })
  }

  return {
    // Estado
    search,
    loading,
    filters,
    serverOptions,

    // Métodos
    fetchItems,
    onUpdateOptions,
    clearFilters,
    setFilter,
    localFilter,
  }
}
