import { onBeforeUnmount, ref, watch } from 'vue'
import { router } from '@inertiajs/vue3'

/**
 * Búsqueda de una lista paginada en el servidor (parámetro `search` en la URL).
 *
 * - Espera `debounceMs` después de la última tecla antes de pedir.
 * - Al cambiar el término vuelve a la página 1; al cambiar de página conserva el término.
 * - Con menos de `minLength` caracteres manda la lista sin filtro (igual que el servidor).
 *
 * @param {Object} options
 * @param {string} options.routeName  Ruta de la lista (Ziggy), p. ej. 'v2.consultations.index'
 * @param {string} [options.initial]  Término que ya trae la URL (props.filters.search)
 * @param {string[]} [options.only]   Props a recargar (recarga parcial de Inertia)
 * @param {number} [options.debounceMs=300]
 * @param {number} [options.minLength=2]
 * @param {Function} [options.extra]  Devuelve parámetros extra que se conservan (p. ej. orden)
 */
export function useServerSearch(options = {}) {
    const { routeName, initial = '', only, debounceMs = 300, minLength = 2, extra } = options

    const search = ref(initial || '')
    const loading = ref(false)
    let timer = null

    function params(page) {
        const term = String(search.value || '').trim()
        const out = {}
        if (term.length >= minLength) out.search = term
        if (page && page > 1) out.page = page
        const more = typeof extra === 'function' ? extra() : {}
        for (const [key, value] of Object.entries(more || {})) {
            if (value !== null && value !== undefined && value !== '') out[key] = value
        }
        return out
    }

    function visit(page) {
        loading.value = true
        router.get(route(routeName), params(page), {
            preserveState: true,
            preserveScroll: true,
            replace: true,
            ...(only ? { only } : {}),
            onFinish: () => { loading.value = false },
        })
    }

    watch(search, (value, previous) => {
        if (timer) clearTimeout(timer)
        const now = String(value || '').trim()
        const before = String(previous || '').trim()
        // Debajo del mínimo en los dos lados no cambia nada en el servidor.
        if (now.length < minLength && before.length < minLength) return
        timer = setTimeout(() => visit(1), debounceMs)
    })

    function goToPage(page) {
        if (timer) clearTimeout(timer)
        visit(page)
    }

    onBeforeUnmount(() => { if (timer) clearTimeout(timer) })

    return { search, loading, goToPage }
}
