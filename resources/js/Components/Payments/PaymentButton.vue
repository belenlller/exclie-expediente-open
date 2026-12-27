<script setup>
import { ref, onMounted, computed, nextTick } from 'vue';
import { loadStripe } from '@stripe/stripe-js';
import axios from 'axios';
import { useLocale } from '@/composables/useLocale';

const { tr } = useLocale();

const props = defineProps({
  intentUrl: {
    type: String,
    required: true,
  },
  amount: {
    type: Number,
    default: null,
  },
  concept: {
    type: String,
    default: 'Consulta médica',
  },
  stripeKey: {
    type: String,
    default: null,
  },
  successLabel: {
    type: String,
    default: 'Tu pago de {amount} se procesó correctamente.',
  },
});

const emit = defineEmits(['payment-success', 'payment-error', 'payment-cancelled']);

const stripe = ref(null);
const elements = ref(null);
const paymentElement = ref(null);
const clientSecret = ref(null);
const isLoading = ref(true);
const isProcessing = ref(false);
const error = ref(null);
const isSuccess = ref(false);
const paymentAmount = ref(props.amount);
const paymentId = ref(null);

const paymentElementRef = ref(null);

const formattedAmount = computed(() => {
  if (!paymentAmount.value) return '$0.00';
  return new Intl.NumberFormat('es-MX', {
    style: 'currency',
    currency: 'MXN',
  }).format(paymentAmount.value);
});

const canSubmit = computed(() => {
  return !isLoading.value && !isProcessing.value && !isSuccess.value && clientSecret.value;
});

const initializePayment = async () => {
  isLoading.value = true;
  error.value = null;

  try {
    const response = await axios.post(props.intentUrl);

    if (!response.data.success) {
      throw new Error(response.data.message || tr('Error al inicializar el pago'));
    }

    clientSecret.value = response.data.clientSecret;
    paymentAmount.value =
      response.data.payment?.amount ||
      response.data.recharge?.amount_mxn ||
      props.amount;
    paymentId.value = response.data.payment?.id || response.data.recharge?.id;

    const key = props.stripeKey || window.ExclieConfig?.stripeKey;
    if (!key) {
      throw new Error(tr('Stripe key no configurada'));
    }

    stripe.value = await loadStripe(key);
    if (!stripe.value) {
      throw new Error(tr('No se pudo cargar Stripe'));
    }

    elements.value = stripe.value.elements({
      clientSecret: clientSecret.value,
      appearance: {
        theme: 'stripe',
        variables: {
          colorPrimary: '#00897B',
          colorBackground: '#ffffff',
          colorText: '#1f2937',
          colorDanger: '#dc2626',
          borderRadius: '8px',
        },
      },
    });

    paymentElement.value = elements.value.create('payment', {
      layout: {
        type: 'accordion',
        defaultCollapsed: false,
        radios: true,
        spacedAccordionItems: true,
      },
      wallets: {
        applePay: 'auto',
        googlePay: 'auto',
      },
    });

    isLoading.value = false;
    await nextTick();

    if (!paymentElementRef.value) {
      throw new Error(tr('No se pudo montar el formulario de pago. Recarga la página.'));
    }
    await paymentElement.value.mount(paymentElementRef.value);
  } catch (err) {
    console.error('Error initializing payment:', err);
    error.value = err.response?.data?.message || err.message || tr('Error al inicializar el pago');
    emit('payment-error', error.value);
    isLoading.value = false;
  }
};

const submitPayment = async () => {
  if (!stripe.value || !elements.value) {
    error.value = tr('Stripe no está inicializado');
    return;
  }

  isProcessing.value = true;
  error.value = null;

  try {
    const { error: submitError } = await stripe.value.confirmPayment({
      elements: elements.value,
      confirmParams: {
        return_url: window.location.href,
      },
      redirect: 'if_required',
    });

    if (submitError) {
      throw new Error(submitError.message);
    }

    isSuccess.value = true;
    emit('payment-success', {
      paymentId: paymentId.value,
      amount: paymentAmount.value,
    });
  } catch (err) {
    console.error('Payment error:', err);
    error.value = err.message || tr('Error al procesar el pago');
    emit('payment-error', error.value);
  } finally {
    isProcessing.value = false;
  }
};

onMounted(() => {
  initializePayment();
});
</script>

<template>
  <div>
    <div v-if="isLoading" class="d-flex flex-column align-center justify-center py-8">
      <v-progress-circular indeterminate color="primary" size="40" />
      <p class="text-body-2 text-medium-emphasis mt-3">Inicializando pago seguro...</p>
    </div>

    <div v-else-if="isSuccess" class="text-center py-6">
      <v-avatar color="success" size="64" class="mb-3">
        <v-icon icon="mdi-check-circle" size="40" />
      </v-avatar>
      <h4 class="text-h6 font-weight-bold mb-2">¡Pago exitoso!</h4>
      <p class="text-body-2 text-medium-emphasis">
        {{ successLabel.replace('{amount}', formattedAmount) }}
      </p>
    </div>

    <div v-else>
      <v-alert
        type="info"
        variant="tonal"
        rounded="lg"
        density="compact"
        class="mb-4"
        icon="mdi-credit-card-outline"
      >
        <div class="d-flex justify-space-between align-center">
          <span class="text-body-2">{{ concept }}</span>
          <strong class="text-primary">{{ formattedAmount }}</strong>
        </div>
      </v-alert>

      <div class="mb-4">
        <p class="text-caption text-medium-emphasis mb-2 font-weight-medium">
          Método de pago
        </p>
        <div ref="paymentElementRef" class="stripe-element-wrapper" />
      </div>

      <v-alert
        v-if="error"
        type="error"
        variant="tonal"
        rounded="lg"
        density="compact"
        class="mb-4"
        icon="mdi-alert-circle"
      >
        {{ error }}
      </v-alert>

      <v-btn
        block
        color="primary"
        variant="flat"
        size="large"
        rounded="lg"
        :loading="isProcessing"
        :disabled="!canSubmit"
        prepend-icon="mdi-lock"
        @click="submitPayment"
      >
        {{ isProcessing ? 'Procesando...' : `Pagar ${formattedAmount}` }}
      </v-btn>

      <p class="text-caption text-medium-emphasis text-center mt-3 d-flex align-center justify-center ga-1">
        <v-icon icon="mdi-shield-check" size="14" />
        Pago seguro encriptado con Stripe
      </p>
    </div>
  </div>
</template>

<style scoped>
.stripe-element-wrapper {
  min-height: 50px;
}
</style>
