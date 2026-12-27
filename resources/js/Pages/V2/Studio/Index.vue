<script setup>
import LayoutV2 from '@/Layouts/LayoutV2.vue';
import { Head } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import { useLocale } from '@/composables/useLocale';

const { tr } = useLocale();

defineOptions({ layout: LayoutV2 });

const props = defineProps({
  config: { type: Object, required: true },
  wallet: { type: Object, required: true },
  myTemplates: { type: Array, default: () => [] },
});

const starting = ref(false);
const startError = ref(null);

const startSession = async () => {
  starting.value = true;
  startError.value = null;
  try {
    const res = await fetch(route('v2.studio.start'), {
      method: 'POST',
      headers: {
        'Content-Type': 'application/json',
        'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content ?? '',
        'X-Requested-With': 'XMLHttpRequest',
      },
      credentials: 'same-origin',
    });
    if (!res.ok) {
      const text = await res.text();
      throw new Error(text || `HTTP ${res.status}`);
    }
    const data = await res.json();
    sessionStorage.setItem('exclie_studio_session', JSON.stringify(data));
    window.alert(tr`Sesión iniciada\n\nID: ${data.session_id}\nModelo: ${data.model}\nProveedor: ${data.provider}\n\n(El loop conversacional con Claude Opus se conecta en la próxima fase)`);
  } catch (e) {
    startError.value = e.message ?? tr('Error iniciando sesión');
  } finally {
    starting.value = false;
  }
};

const features = [
  {
    icon: 'mdi-message-text-outline',
    title: tr('Conversa con la IA premier'),
    text: tr('Describe tu especialidad como se la contarías a un colega. Claude Opus traduce esa conversación en una plantilla estructurada.'),
  },
  {
    icon: 'mdi-image-multiple-outline',
    title: tr('Aporta tus fuentes'),
    text: tr('Sube formularios en papel, guías clínicas en PDF, fotos, y URLs oficiales. La IA construye sobre lo que tú trabajas todos los días.'),
  },
  {
    icon: 'mdi-shield-check-outline',
    title: tr('Revisión humana de Exclie'),
    text: tr('Tu plantilla pasa por nuestro equipo clínico antes de publicarse. Solo pagas si aprobamos.'),
  },
  {
    icon: 'mdi-microphone-outline',
    title: tr('Compatible con Dictado'),
    text: tr('Tu plantilla custom funciona con Dictado Inteligente: cuando dictas, los campos se llenan exactamente como tú los diseñaste.'),
  },
];

const flow = [
  { step: 1, title: tr('Inicia tu sesión'), text: tr('Abres el constructor y comienzas a conversar con la IA.') },
  { step: 2, title: tr('Construyes tu plantilla'), text: tr('Describes secciones, campos, vitales, fuentes. La IA propone, tú apruebas.') },
  { step: 3, title: 'Equipo Exclie revisa', text: 'Validamos forma técnica y compliance NOM-004 antes de activar.' },
  { step: 4, title: tr('Pagas y activas'), text: tr`Si aprobamos, se cobra ${props.config.platform_fee_usd} USD + créditos consumidos. Tu plantilla queda activa.` },
];

const draftedCount = computed(() => props.myTemplates.filter((t) => ['draft', 'in_progress'].includes(t.status)).length);
const pendingCount = computed(() => props.myTemplates.filter((t) => ['pending_review', 'review'].includes(t.status)).length);
const activeCount = computed(() => props.myTemplates.filter((t) => ['active', 'approved', 'delivered'].includes(t.status)).length);
</script>

<template>
  <Head title="Diseña tu Consulta · Exclie Studio" />

  <v-container class="py-8" max-width="1100">
    <!-- Hero -->
    <v-row align="center" class="mb-8">
      <v-col cols="12" md="8">
        <div class="d-flex align-center mb-3">
          <v-chip color="primary" variant="tonal" size="small" class="mr-3">
            <v-icon start>mdi-sparkles</v-icon>
            Exclie Studio
          </v-chip>
          <v-chip color="success" variant="outlined" size="small">Beta</v-chip>
        </div>
        <h1 class="text-h3 font-weight-medium mb-3">Diseña tu Consulta</h1>
        <p class="text-h6 text-medium-emphasis font-weight-regular">
          Tu consulta de especialidad, construida contigo por la IA más capaz disponible. Revisada por nuestro equipo clínico.
        </p>
      </v-col>
      <v-col cols="12" md="4" class="text-md-right">
        <v-btn
          color="primary"
          size="x-large"
          prepend-icon="mdi-rocket-launch-outline"
          :loading="starting"
          :disabled="!config.enabled"
          @click="startSession"
          data-test="studio-start-button"
        >
          Iniciar mi sesión
        </v-btn>
        <p v-if="startError" class="text-error text-caption mt-2">{{ startError }}</p>
        <p v-if="!config.enabled" class="text-warning text-caption mt-2">Studio temporalmente desactivado.</p>
      </v-col>
    </v-row>

    <!-- Bloque de garantía / modelo premier -->
    <v-card variant="tonal" color="primary" class="mb-8">
      <v-card-text>
        <div class="d-flex align-start">
          <v-icon size="large" class="mr-4 mt-1">mdi-shield-star-outline</v-icon>
          <div>
            <h3 class="text-h6 font-weight-medium mb-1">Siempre el modelo de IA más inteligente disponible</h3>
            <p class="text-body-2 mb-0">
              Tu consulta se diseña con <strong>{{ config.premier_model }}</strong> ({{ config.premier_provider }}).
              Cuando exista un modelo más capaz, lo migramos sin que tengas que hacer nada. La calidad clínica no se negocia.
            </p>
          </div>
        </div>
      </v-card-text>
    </v-card>

    <!-- Features grid -->
    <v-row class="mb-8">
      <v-col v-for="f in features" :key="f.title" cols="12" sm="6" md="3">
        <v-card variant="outlined" height="100%">
          <v-card-text>
            <v-icon :icon="f.icon" color="primary" size="36" class="mb-3"></v-icon>
            <h4 class="text-subtitle-1 font-weight-medium mb-2">{{ f.title }}</h4>
            <p class="text-body-2 text-medium-emphasis mb-0">{{ f.text }}</p>
          </v-card-text>
        </v-card>
      </v-col>
    </v-row>

    <!-- Flujo del proceso -->
    <h2 class="text-h5 font-weight-medium mb-4">Cómo funciona</h2>
    <v-row class="mb-8">
      <v-col v-for="s in flow" :key="s.step" cols="12" sm="6" md="3">
        <v-card variant="flat" class="bg-surface-variant" height="100%">
          <v-card-text>
            <v-avatar color="primary" size="36" class="mb-3">
              <span class="text-white font-weight-bold">{{ s.step }}</span>
            </v-avatar>
            <h4 class="text-subtitle-1 font-weight-medium mb-2">{{ s.title }}</h4>
            <p class="text-body-2 text-medium-emphasis mb-0">{{ s.text }}</p>
          </v-card-text>
        </v-card>
      </v-col>
    </v-row>

    <!-- Costo -->
    <v-card variant="outlined" class="mb-8">
      <v-card-text>
        <v-row align="center">
          <v-col cols="12" md="8">
            <h3 class="text-h6 font-weight-medium mb-2">Sólo pagas si aprobamos tu plantilla</h3>
            <p class="text-body-2 text-medium-emphasis mb-0">
              Exclie absorbe el costo de la IA durante la construcción. Si nuestro equipo aprueba el resultado,
              se cobra una cuota de plataforma de <strong>${{ config.platform_fee_usd }} USD</strong> más los créditos Exclie consumidos en la sesión.
              Si rechazamos, no pagas nada.
            </p>
          </v-col>
          <v-col cols="12" md="4" class="text-md-right">
            <div class="text-h4 font-weight-medium text-primary">${{ config.platform_fee_usd }} <span class="text-h6 text-medium-emphasis">USD</span></div>
            <div class="text-caption text-medium-emphasis">por plantilla aprobada</div>
            <div v-if="wallet.has_wallet" class="text-caption mt-2">
              Saldo actual: <strong>{{ wallet.balance.toLocaleString('es-MX') }} créditos Exclie</strong>
            </div>
          </v-col>
        </v-row>
      </v-card-text>
    </v-card>

    <!-- Mis plantillas -->
    <div v-if="myTemplates.length > 0">
      <h2 class="text-h5 font-weight-medium mb-2">Mis plantillas</h2>
      <p class="text-body-2 text-medium-emphasis mb-4">
        {{ activeCount }} activa{{ activeCount === 1 ? '' : 's' }} · {{ pendingCount }} en revisión · {{ draftedCount }} en borrador
      </p>
      <v-card variant="outlined">
        <v-list lines="two">
          <v-list-item
            v-for="t in myTemplates"
            :key="t.id"
            :prepend-icon="t.status === 'active' || t.status === 'approved' ? 'mdi-check-circle-outline' : 'mdi-clipboard-text-outline'"
          >
            <v-list-item-title class="font-weight-medium">{{ t.title || `Plantilla #${t.id}` }}</v-list-item-title>
            <v-list-item-subtitle>
              {{ t.status_label }}
              <span v-if="t.model_snapshot" class="text-medium-emphasis"> · {{ t.model_snapshot }}</span>
              <span v-if="t.credits_charged > 0" class="text-medium-emphasis"> · {{ t.credits_charged }} créditos</span>
              <span v-if="t.created_at_human" class="text-medium-emphasis"> · {{ t.created_at_human }}</span>
            </v-list-item-subtitle>
          </v-list-item>
        </v-list>
      </v-card>
    </div>
    <v-card v-else variant="tonal" color="surface-variant">
      <v-card-text class="text-center py-8">
        <v-icon size="48" class="mb-3 text-medium-emphasis">mdi-clipboard-plus-outline</v-icon>
        <h3 class="text-h6 font-weight-medium mb-1">Aún no has diseñado plantillas</h3>
        <p class="text-body-2 text-medium-emphasis mb-0">
          Cuando inicies tu primera sesión, aquí verás tus plantillas en construcción y aprobadas.
        </p>
      </v-card-text>
    </v-card>
  </v-container>
</template>
