<template>
  <v-card variant="elevated" class="ai-balance-card">
    <v-card-text class="pa-6">
      <div class="d-flex align-center justify-space-between mb-4">
        <div>
          <div class="text-overline text-medium-emphasis mb-1">Tu saldo</div>
          <div class="text-h3 font-weight-bold" :class="balanceColorClass">
            {{ Number(balance.balance).toLocaleString('es-MX') }}
          </div>
          <div class="text-body-2 text-medium-emphasis">cr&eacute;ditos disponibles</div>
        </div>
        <v-avatar :color="avatarColor" size="64">
          <v-icon :icon="avatarIcon" size="32" color="white" />
        </v-avatar>
      </div>

      <v-divider class="mb-4" />

      <div class="d-flex flex-wrap ga-4">
        <div class="flex-grow-1">
          <div class="text-caption text-medium-emphasis">Consumo 30 d&iacute;as</div>
          <div class="text-subtitle-1 font-weight-medium">
            {{ Number(summary.total_creditos).toLocaleString('es-MX') }} cr&eacute;ditos
          </div>
        </div>
        <div class="flex-grow-1">
          <div class="text-caption text-medium-emphasis">Promedio diario</div>
          <div class="text-subtitle-1 font-weight-medium">
            {{ Number(summary.promedio_diario).toLocaleString('es-MX') }} cr&eacute;ditos
          </div>
        </div>
        <div class="flex-grow-1">
          <div class="text-caption text-medium-emphasis">Peticiones totales</div>
          <div class="text-subtitle-1 font-weight-medium">
            {{ Number(summary.total_peticiones).toLocaleString('es-MX') }}
          </div>
        </div>
        <div v-if="summary.dias_restantes_estimados !== null" class="flex-grow-1">
          <div class="text-caption text-medium-emphasis">D&iacute;as restantes (est.)</div>
          <div class="text-subtitle-1 font-weight-medium">
            ~{{ summary.dias_restantes_estimados }} d&iacute;as
          </div>
        </div>
      </div>

      <div v-if="balance.is_negative" class="mt-4">
        <div class="text-caption text-error mb-1">
          Cr&eacute;ditos de gracia usados: {{ Math.abs(balance.balance) }} / {{ Math.abs(balance.grace_limit) }}
        </div>
        <v-progress-linear
          :model-value="gracePercentage"
          color="error"
          height="8"
          rounded
        />
      </div>
    </v-card-text>
  </v-card>
</template>

<script setup>
import { computed } from 'vue'

const props = defineProps({
  balance: { type: Object, required: true },
  summary: { type: Object, required: true },
})

const balanceColorClass = computed(() => {
  if (props.balance.is_negative || props.balance.is_critical) return 'text-error'
  if (props.balance.is_low) return 'text-warning'
  return 'text-success'
})

const avatarColor = computed(() => {
  if (props.balance.is_negative || props.balance.is_critical) return 'error'
  if (props.balance.is_low) return 'warning'
  return 'success'
})

const avatarIcon = computed(() => {
  if (props.balance.is_negative) return 'mdi-alert-circle'
  if (props.balance.is_critical) return 'mdi-alert'
  if (props.balance.is_low) return 'mdi-alert-outline'
  return 'mdi-lightning-bolt'
})

const gracePercentage = computed(() => {
  if (!props.balance.is_negative) return 0
  return Math.min(100, (Math.abs(props.balance.balance) / Math.abs(props.balance.grace_limit)) * 100)
})
</script>
