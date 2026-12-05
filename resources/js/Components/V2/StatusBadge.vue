<template>
  <v-chip :color="color" :size="size" variant="flat">
    {{ label }}
  </v-chip>
</template>

<script setup>
import { computed } from 'vue'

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
  PRIMERA_VEZ: 'Primera vez',
  SUBSECUENTE: 'Subsecuente',
  ACTIVE: 'Activo',
  PENDING: 'Pendiente',
  INACTIVE: 'Inactivo',
  CRITICO: 'Crítico',
  OBSERVACION: 'Observación',
  ESTABLE: 'Estable',
  ALTA: 'Alta',
  NUEVO: 'Nuevo',
}

const color = computed(() => colorMap[props.status] || 'grey')
const label = computed(() => labelMap[props.status] || props.status)
</script>
