import { ref, watch } from 'vue'

export function usePatientSearch(options = {}) {
  const query = ref('')
  const results = ref([])
  const loading = ref(false)
  const sessionExpired = ref(false)
  const minChars = options.minChars || 2
  const debounceMs = options.debounce || 300
  let timeout = null

  const search = () => {
    clearTimeout(timeout)
    if (query.value.length < minChars) {
      results.value = []
      return
    }
    timeout = setTimeout(async () => {
      loading.value = true
      sessionExpired.value = false
      try {
        const response = await fetch(`/api/patients/search?query=${encodeURIComponent(query.value)}`)
        if (response.status === 401) {
          sessionExpired.value = true
          results.value = []
          return
        }
        if (!response.ok) throw new Error('Search failed')
        const data = await response.json()
        results.value = data.patients || data || []
      } catch (e) {
        console.error('Patient search error:', e)
        results.value = []
      } finally {
        loading.value = false
      }
    }, debounceMs)
  }

  watch(query, search)

  const clear = () => {
    query.value = ''
    results.value = []
    sessionExpired.value = false
    clearTimeout(timeout)
  }

  const selectPatient = (patient) => {
    query.value = ''
    results.value = []
    return patient
  }

  return { query, results, loading, sessionExpired, search, clear, selectPatient }
}
