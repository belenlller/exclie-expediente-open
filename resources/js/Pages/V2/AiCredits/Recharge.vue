<script setup>
import { ref, computed } from 'vue';
import { Head, Link, router } from '@inertiajs/vue3';
import LayoutV2 from '@/Layouts/LayoutV2.vue';
import PaymentButton from '@/Components/Payments/PaymentButton.vue';
import { useLocale } from '@/composables/useLocale';

const { tr } = useLocale();

defineOptions({ layout: LayoutV2 });

const props = defineProps({
  wallet: { type: Object, required: true },
  packages: { type: Array, default: () => [] },
  recentTransactions: { type: Array, default: () => [] },
  stripeKey: { type: String, required: true },
});

const selectedPackage = ref(null);
const showPaymentDialog = ref(false);
const paymentSuccess = ref(false);
const paymentError = ref(null);

function formatMxn(n) {
  return new Intl.NumberFormat('es-MX', { style: 'currency', currency: 'MXN' }).format(n || 0);
}

function formatCredits(n) {
  return new Intl.NumberFormat('es-MX', { maximumFractionDigits: 0 }).format(n || 0);
}

function formatDate(d) {
  if (!d) return '—';
  return new Date(d).toLocaleString('es-MX', { dateStyle: 'medium', timeStyle: 'short' });
}

const balanceColor = computed(() => {
  if (props.wallet.balance <= 0) return 'error';
  if (props.wallet.balance < 200) return 'warning';
  return 'success';
});

function openPaymentForPackage(pkg) {
  selectedPackage.value = pkg;
  paymentSuccess.value = false;
  paymentError.value = null;
  showPaymentDialog.value = true;
}

function handlePaymentSuccess() {
  paymentSuccess.value = true;
  setTimeout(() => router.reload(), 2500);
}

function handlePaymentError(err) {
  paymentError.value = typeof err === 'string' ? err : (err?.message || tr('Error al procesar el pago'));
}

const txTypeMap = {
  recharge: { label: tr('Recarga'), color: 'success', icon: 'mdi-arrow-up-circle' },
  bonus: { label: tr('Bono'), color: 'primary', icon: 'mdi-gift' },
  adjustment: { label: tr('Ajuste'), color: 'info', icon: 'mdi-pencil' },
  usage: { label: tr('Consumo'), color: 'warning', icon: 'mdi-arrow-down-circle' },
  refund: { label: tr('Reembolso'), color: 'info', icon: 'mdi-undo' },
};
</script>

<template>
  <Head title="Recargar créditos" />

  <div class="d-flex align-center justify-space-between flex-wrap ga-3 mb-6">
    <div class="d-flex align-center ga-3">
      <v-btn icon="mdi-arrow-left" variant="text" @click="router.visit(route('v2.ai-credits.index'))" />
      <div>
        <h1 class="text-h5 font-weight-bold">Recargar créditos Exclie</h1>
        <p class="text-body-2 text-medium-emphasis ma-0">
          Compra paquetes para usar funciones de IA en tu consulta.
        </p>
      </div>
    </div>

    <v-card variant="tonal" :color="balanceColor" rounded="xl" class="px-5 py-3">
      <div class="text-caption text-medium-emphasis">Saldo actual</div>
      <div class="text-h5 font-weight-bold">
        {{ formatCredits(wallet.balance) }} <span class="text-body-2 font-weight-regular">créditos</span>
      </div>
    </v-card>
  </div>

  <v-row>
    <v-col v-for="pkg in packages" :key="pkg.id" cols="12" md="4">
      <v-card
        :variant="pkg.discount_percent >= 15 ? 'flat' : 'elevated'"
        :color="pkg.discount_percent >= 15 ? 'primary' : undefined"
        rounded="xl"
        class="h-100 d-flex flex-column"
      >
        <v-card-item>
          <div class="d-flex align-center justify-space-between">
            <v-card-title class="font-weight-bold">{{ pkg.name }}</v-card-title>
            <v-chip
              v-if="pkg.discount_percent > 0"
              :color="pkg.discount_percent >= 15 ? 'amber' : 'success'"
              size="small"
              variant="tonal"
            >
              -{{ pkg.discount_percent }}%
            </v-chip>
          </div>
          <v-card-subtitle class="text-body-2 mt-1" :class="pkg.discount_percent >= 15 ? 'text-white' : 'text-medium-emphasis'">
            {{ pkg.description }}
          </v-card-subtitle>
        </v-card-item>

        <v-card-text class="flex-grow-1">
          <div class="text-center my-4">
            <div class="text-h3 font-weight-bold">
              {{ formatCredits(pkg.credits) }}
            </div>
            <div class="text-caption text-medium-emphasis">créditos</div>
          </div>
          <v-divider class="mb-3" />
          <div class="d-flex justify-space-between align-center">
            <span :class="pkg.discount_percent >= 15 ? '' : 'text-medium-emphasis'">Precio:</span>
            <strong class="text-h6">{{ formatMxn(pkg.price_mxn) }}</strong>
          </div>
          <div class="text-caption mt-1" :class="pkg.discount_percent >= 15 ? 'text-white' : 'text-medium-emphasis'">
            Aprox. {{ formatMxn(pkg.price_mxn / pkg.credits) }} por crédito
          </div>
        </v-card-text>

        <v-card-actions class="pa-4 pt-0">
          <v-btn
            block
            :color="pkg.discount_percent >= 15 ? 'white' : 'primary'"
            :variant="pkg.discount_percent >= 15 ? 'flat' : 'flat'"
            rounded="lg"
            size="large"
            prepend-icon="mdi-credit-card"
            @click="openPaymentForPackage(pkg)"
          >
            Comprar
          </v-btn>
        </v-card-actions>
      </v-card>
    </v-col>
  </v-row>

  <v-card v-if="recentTransactions.length" rounded="xl" elevation="0" border class="mt-6">
    <v-card-title class="d-flex align-center ga-2 px-4 py-3">
      <v-icon icon="mdi-history" />
      <span>Últimos movimientos de saldo</span>
    </v-card-title>
    <v-divider />
    <v-list>
      <v-list-item v-for="tx in recentTransactions" :key="tx.id">
        <template #prepend>
          <v-avatar :color="txTypeMap[tx.type]?.color || 'default'" size="36" variant="tonal">
            <v-icon :icon="txTypeMap[tx.type]?.icon || 'mdi-circle'" />
          </v-avatar>
        </template>
        <v-list-item-title>{{ tx.description || txTypeMap[tx.type]?.label }}</v-list-item-title>
        <v-list-item-subtitle>{{ formatDate(tx.created_at) }}</v-list-item-subtitle>
        <template #append>
          <div class="text-right">
            <div :class="['font-weight-bold', tx.amount >= 0 ? 'text-success' : 'text-error']">
              {{ tx.amount >= 0 ? '+' : '' }}{{ formatCredits(tx.amount) }}
            </div>
            <div class="text-caption text-medium-emphasis">
              Saldo: {{ formatCredits(tx.balance_after) }}
            </div>
          </div>
        </template>
      </v-list-item>
    </v-list>
  </v-card>

  <v-dialog v-model="showPaymentDialog" max-width="520" persistent>
    <v-card rounded="xl">
      <v-card-title class="d-flex align-center ga-2 pa-4">
        <v-icon icon="mdi-credit-card" />
        <span>Comprar {{ selectedPackage?.name }}</span>
      </v-card-title>
      <v-divider />
      <v-card-text class="pa-4">
        <v-card variant="tonal" color="primary" rounded="lg" class="mb-4">
          <v-card-text class="py-3 d-flex justify-space-between align-center">
            <div>
              <div class="text-body-2 text-medium-emphasis">Vas a recibir</div>
              <div class="text-h5 font-weight-bold">
                {{ formatCredits(selectedPackage?.credits) }} créditos
              </div>
            </div>
            <div class="text-right">
              <div class="text-body-2 text-medium-emphasis">Total</div>
              <div class="text-h5 font-weight-bold">{{ formatMxn(selectedPackage?.price_mxn) }}</div>
            </div>
          </v-card-text>
        </v-card>

        <PaymentButton
          v-if="selectedPackage && !paymentSuccess"
          :stripe-key="stripeKey"
          :amount="selectedPackage.price_mxn"
          :concept="tr`${selectedPackage.name} — ${formatCredits(selectedPackage.credits)} créditos`"
          :intent-url="route('credits.recharge.intent', selectedPackage.id)"
          success-label="Tu compra de {amount} se procesó correctamente. Los créditos ya están en tu saldo."
          @payment-success="handlePaymentSuccess"
          @payment-error="handlePaymentError"
        />

        <v-alert v-if="paymentSuccess" type="success" variant="tonal" rounded="lg" class="mt-3">
          ¡Listo! Estamos actualizando tu saldo...
        </v-alert>
      </v-card-text>
      <v-card-actions class="pa-4 pt-0">
        <v-spacer />
        <v-btn variant="text" @click="showPaymentDialog = false">{{ paymentSuccess ? 'Cerrar' : 'Cancelar' }}</v-btn>
      </v-card-actions>
    </v-card>
  </v-dialog>
</template>
