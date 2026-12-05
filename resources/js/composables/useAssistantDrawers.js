import { ref } from 'vue'

// Drawer de asistente actualmente abierto ('acompanante' | 'residente' | null).
// Los FABs flotantes se OCULTAN mientras cualquier chat esté abierto: tapaban
// el input y los mensajes (feedback del responsable del producto 2026-07-13).
export const activeAssistantDrawer = ref(null)
