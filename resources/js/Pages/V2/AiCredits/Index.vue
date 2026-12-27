<template>
  <Head title="Cr&eacute;ditos IA" />

  <div class="ai-credits-page">
    <!-- Cuenta demo: sin recarga, los créditos se restauran solos -->
    <v-alert
      v-if="isDemo"
      type="info"
      variant="tonal"
      density="comfortable"
      icon="mdi-test-tube"
      class="mb-3"
    >
      Cuenta demo: tienes 1000 créditos IA compartidos al día. Al agotarse, se restauran automáticamente a las 8:00 am — no es posible recargar.
    </v-alert>

    <!-- Acción: Recargar créditos -->
    <div v-if="!isDemo" class="d-flex justify-end mb-3">
      <v-btn
        color="primary"
        variant="flat"
        rounded="lg"
        prepend-icon="mdi-credit-card-plus"
        :href="route('credits.recharge')"
      >
        Recargar créditos
      </v-btn>
    </div>

    <!-- Alerta de saldo bajo -->
    <AiLowBalanceAlert :balance="balance" />

    <!-- Fila superior: Saldo + Distribuci&oacute;n por feature -->
    <v-row class="mb-4">
      <v-col cols="12" md="7">
        <AiBalanceCard :balance="balance" :summary="periodSummary" />
      </v-col>
      <v-col cols="12" md="5">
        <v-card variant="elevated" class="fill-height">
          <v-card-title>
            <v-icon icon="mdi-chart-donut" class="mr-2" />
            Consumo por servicio
          </v-card-title>
          <v-card-text>
            <v-list density="compact">
              <v-list-item
                v-for="item in usageByFeature"
                :key="item.feature"
                :title="item.label"
                :subtitle="`${item.peticiones} peticiones`"
              >
                <template #append>
                  <span class="font-weight-medium">
                    {{ Number(item.creditos).toLocaleString('es-MX') }}
                  </span>
                  <span class="text-caption text-medium-emphasis ml-1">cr&eacute;ditos</span>
                </template>
              </v-list-item>
              <v-list-item v-if="usageByFeature.length === 0">
                <v-list-item-title class="text-medium-emphasis text-center">
                  Sin consumo en los &uacute;ltimos 30 d&iacute;as
                </v-list-item-title>
              </v-list-item>
            </v-list>
          </v-card-text>
        </v-card>
      </v-col>
    </v-row>

    <!-- Gr&aacute;fica de consumo diario -->
    <v-row class="mb-4">
      <v-col cols="12">
        <AiUsageChart :daily-usage="dailyUsage" />
      </v-col>
    </v-row>

    <!-- Tabla de modelos disponibles -->
    <v-row class="mb-4">
      <v-col cols="12">
        <v-card variant="elevated">
          <v-card-title>
            <v-icon icon="mdi-robot" class="mr-2" />
            Modelos disponibles y precios
          </v-card-title>
          <v-data-table
            :headers="modelHeaders"
            :items="availableModels"
            density="compact"
            hover
            :items-per-page="-1"
            hide-default-footer
          >
            <template #item.credits_per_1k_input="{ item }">
              {{ item.credits_per_1k_input }} cr/1K
            </template>
            <template #item.credits_per_1k_output="{ item }">
              {{ item.credits_per_1k_output }} cr/1K
            </template>
            <template #no-data>
              <div class="text-center text-medium-emphasis py-4">
                Sin modelos configurados
              </div>
            </template>
          </v-data-table>
        </v-card>
      </v-col>
    </v-row>

    <!-- Tabs: Historial de uso / Movimientos -->
    <v-row>
      <v-col cols="12">
        <v-tabs v-model="activeTab" color="primary">
          <v-tab value="usage">
            <v-icon icon="mdi-lightning-bolt" class="mr-2" />
            Historial de uso
          </v-tab>
          <v-tab value="transactions">
            <v-icon icon="mdi-swap-horizontal" class="mr-2" />
            Movimientos
          </v-tab>
        </v-tabs>

        <v-tabs-window v-model="activeTab">
          <v-tabs-window-item value="usage">
            <AiUsageHistory :recent-usage="recentUsage" />
          </v-tabs-window-item>
          <v-tabs-window-item value="transactions">
            <v-card variant="elevated">
              <v-data-table
                :headers="transactionHeaders"
                :items="transactions"
                :items-per-page="15"
                density="compact"
                hover
              >
                <template #item.type_label="{ item }">
                  <v-chip
                    size="x-small"
                    variant="tonal"
                    :color="item.type === 'recharge' || item.type === 'bonus' ? 'success' : item.type === 'usage' ? 'error' : 'info'"
                  >
                    {{ item.type_label }}
                  </v-chip>
                </template>
                <template #item.amount="{ item }">
                  <span :class="item.amount >= 0 ? 'text-success' : 'text-error'" class="font-weight-medium">
                    {{ item.amount >= 0 ? '+' : '' }}{{ Number(item.amount).toLocaleString('es-MX') }}
                  </span>
                </template>
                <template #item.balance_after="{ item }">
                  {{ Number(item.balance_after).toLocaleString('es-MX') }}
                </template>
                <template #item.created_at_human="{ item }">
                  <span :title="item.created_at">{{ item.created_at_human }}</span>
                </template>
                <template #no-data>
                  <div class="text-center text-medium-emphasis py-8">
                    <v-icon icon="mdi-swap-horizontal" size="48" class="mb-2" />
                    <div>Sin movimientos a&uacute;n</div>
                  </div>
                </template>
              </v-data-table>
            </v-card>
          </v-tabs-window-item>
        </v-tabs-window>
      </v-col>
    </v-row>
  </div>
</template>

<script setup>
import { ref } from 'vue'
import { Head } from '@inertiajs/vue3'
import AiLowBalanceAlert from '@/Components/V2/AiCredits/AiLowBalanceAlert.vue'
import AiBalanceCard from '@/Components/V2/AiCredits/AiBalanceCard.vue'
import AiUsageChart from '@/Components/V2/AiCredits/AiUsageChart.vue'
import AiUsageHistory from '@/Components/V2/AiCredits/AiUsageHistory.vue'
import { useLocale } from '@/composables/useLocale'

const { tr } = useLocale()

defineProps({
  balance: Object,
  dailyUsage: Array,
  usageByFeature: Array,
  usageByModel: Array,
  transactions: Array,
  recentUsage: Array,
  periodSummary: Object,
  availableModels: Array,
  isDemo: { type: Boolean, default: false },
})

const activeTab = ref('usage')

const modelHeaders = [
  { title: tr('Modelo'), key: 'name' },
  { title: tr('Proveedor'), key: 'provider' },
  { title: tr('Input'), key: 'credits_per_1k_input', align: 'end' },
  { title: tr('Output'), key: 'credits_per_1k_output', align: 'end' },
]

const transactionHeaders = [
  { title: tr('Tipo'), key: 'type_label' },
  { title: tr('Monto'), key: 'amount', align: 'end' },
  { title: tr('Saldo despu\u00e9s'), key: 'balance_after', align: 'end' },
  { title: tr('Descripci\u00f3n'), key: 'description' },
  { title: tr('Cu\u00e1ndo'), key: 'created_at_human' },
]
</script>
