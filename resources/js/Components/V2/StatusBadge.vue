<template>
  <v-chip :color="color" :size="size" variant="flat">
    {{ label }}
  </v-chip>
</template>

<script setup>
import { computed } from 'vue'
import { useLocale } from '@/composables/useLocale'

const { tr } = useLocale()

const props = defineProps({
  status: {
    type: String,
    required: true,
  },
  size: {
    type: String,
    default: 'small',
  },
})

const colorMap = {
  PRIMERA_VEZ: 'info',
  SUBSECUENTE: 'primary',
  ACTIVE: 'success',
  PENDING: 'warning',
  INACTIVE: 'grey',
  CRITICO: 'error',
  OBSERVACION: 'warning',
  ESTABLE: 'success',
  ALTA: 'secondary',
  NUEVO: 'info',
}

const labelMap = {
  PRIMERA_VEZ: tr('Primera vez'),
  SUBSECUENTE: tr('Subsecuente'),
  ACTIVE: tr('Activo'),
  PENDING: tr('Pendiente'),
  INACTIVE: tr('Inactivo'),
  CRITICO: tr('Crítico'),
  OBSERVACION: tr('Observación'),
  ESTABLE: tr('Estable'),
  ALTA: tr('Alta'),
  NUEVO: tr('Nuevo'),
}

const color = computed(() => colorMap[props.status] || 'grey')
const label = computed(() => labelMap[props.status] || props.status)
</script>
