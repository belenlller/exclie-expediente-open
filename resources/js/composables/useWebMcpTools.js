import { ref } from 'vue'
import { useWebMcpSupport } from './useWebMcpSupport'

export function useWebMcpTools() {
  const { isSupported, getModelContext } = useWebMcpSupport()
  const registeredTools = ref([])

  function registerTool(toolDef) {
    const ctx = getModelContext()
    if (!ctx) return false
    try {
      ctx.registerTool(toolDef)
      registeredTools.value.push(toolDef.name)
      return true
    } catch (e) {
      console.warn(`[WebMCP] Failed to register tool "${toolDef.name}":`, e)
      return false
    }
  }

  return { isSupported, registerTool, registeredTools }
}
