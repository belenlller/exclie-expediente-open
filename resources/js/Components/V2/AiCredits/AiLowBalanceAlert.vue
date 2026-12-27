<template>
  <v-alert
    v-if="show"
    :type="alertType"
    :icon="alertIcon"
    variant="tonal"
    closable
    density="compact"
    class="mb-4"
    @click:close="dismissed = true"
  >
    <template #title>
      {{ alertTitle }}
    </template>
    {{ alertMessage }}
  </v-alert>
</template>

<script setup>
import { computed, ref } from 'vue'
import { useLocale } from '@/composables/useLocale'

const { tr } = useLocale()

const props = defineProps({
  balance: { type: Object, required: true },
})

const dismissed = ref(false)

const show = computed(() => {
  if (dismissed.value) return false
  return props.balance.is_low || props.balance.is_critical || props.balance.is_negative
})

const alertType = computed(() => {
  if (props.balance.is_negative || props.balance.is_critical) return 'error'
  return 'warning'
})

const alertIcon = computed(() => {
  if (props.balance.is_negative) return 'mdi-alert-circle'
  if (props.balance.is_critical) return 'mdi-alert'
  return 'mdi-alert-outline'
})

const alertTitle = computed(() => {
  if (props.balance.is_negative) return 'Saldo negativo'
  if (props.balance.is_critical) return tr('Cr\u00e9ditos casi agotados')
  return tr('Saldo bajo')
})

const alertMessage = computed(() => {
  if (props.balance.is_negative) {
    return `Tu saldo es de ${props.balance.balance} cr\u00e9ditos. Est\u00e1s usando cr\u00e9ditos de gracia. Las funciones de IA se desactivar\u00e1n al alcanzar el l\u00edmite.`
  }
  if (props.balance.is_critical) {
    return tr`Te quedan ${props.balance.balance} cr\u00e9ditos. Recarga pronto para no interrumpir tu flujo de trabajo.`
  }
  return tr`Te quedan ${props.balance.balance} cr\u00e9ditos. Considera recargar para evitar interrupciones.`
})
</script>
