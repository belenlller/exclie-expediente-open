import { ref, onMounted } from 'vue'

export function useWebMcpSupport() {
  const isSupported = ref(false)

  onMounted(() => {
    isSupported.value = typeof navigator !== 'undefined'
      && ('modelContext' in navigator || 'modelContextTesting' in navigator)
  })

  function getModelContext() {
    if (typeof navigator === 'undefined') return null
    if (navigator.modelContext) return navigator.modelContext
    if (navigator.modelContextTesting) return navigator.modelContextTesting
    return null
  }

  return { isSupported, getModelContext }
}
