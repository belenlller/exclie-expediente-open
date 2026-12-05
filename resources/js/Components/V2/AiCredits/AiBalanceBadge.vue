<template>
  <v-chip
    :color="chipColor"
    :variant="balance.is_critical ? 'flat' : 'tonal'"
    size="small"
    :prepend-icon="chipIcon"
    class="ai-balance-badge cursor-pointer"
    @click="navigateToCredits"
  >
    <template v-if="loading">
      <v-progress-circular indeterminate size="12" width="2" class="mr-1" />
    </template>
    <template v-else>
      {{ formattedBalance }}
    </template>
  </v-chip>
</template>

<script setup>
import { ref, computed, onMounted, onUnmounted } from 'vue'
import { router } from '@inertiajs/vue3'
import axios from 'axios'

const balance = ref({
  balance: 0,
  is_low: false,
  is_critical: false,
  is_negative: false,
})
const loading = ref(true)
let pollInterval = null

const formattedBalance = computed(() => {
  const val = balance.value.balance
  if (val >= 1000) return `${(val / 1000).toFixed(1)}K`
  return val.toFixed(0)
})

const chipColor = computed(() => {
  if (balance.value.is_negative) return 'error'
  if (balance.value.is_critical) return 'error'
  if (balance.value.is_low) return 'warning'
  return 'success'
})

const chipIcon = computed(() => {
  if (balance.value.is_negative) return 'mdi-alert-circle'
  if (balance.value.is_critical) return 'mdi-alert'
  if (balance.value.is_low) return 'mdi-alert-outline'
  return 'mdi-lightning-bolt'
})

async function fetchBalance() {
  try {
    const { data } = await axios.get('/api/v2/ai-credits/balance-quick')
    balance.value = data
  } catch (e) {
    // Silencioso — no interrumpir UX por un badge
  } finally {
    loading.value = false
  }
}

function navigateToCredits() {
  router.visit('/v2/ai-credits')
}

onMounted(() => {
  fetchBalance()
  pollInterval = setInterval(fetchBalance, 60000)
})

onUnmounted(() => {
  if (pollInterval) clearInterval(pollInterval)
})
</script>

<style scoped>
.ai-balance-badge {
  font-weight: 600;
  letter-spacing: 0.02em;
}
</style>
