<script setup>
import { ref } from 'vue'
import { Head, useForm, router } from '@inertiajs/vue3'
import LayoutV2 from '@/Layouts/LayoutV2.vue'
import { useSnackbar } from '@/composables/useSnackbar'
import { useLocale } from '@/composables/useLocale'

const { tr } = useLocale()

const props = defineProps({
  organization: { type: Object, required: true },
})

const snackbar = useSnackbar()

const form = useForm({
  diets_enabled: !!props.organization.diets_enabled,
})

const requestingPremium = ref(false)
async function requestPremium() {
  requestingPremium.value = true
  try {
    await window.axios.post(route('settings.diets.smae-premium.request'))
    snackbar.showSuccess(tr('Solicitud enviada. Te contactaremos pronto.'))
    router.reload({ only: ['organization'] })
  } catch (e) {
    snackbar.showError(e.response?.data?.message || tr('No se pudo enviar la solicitud.'))
  } finally {
    requestingPremium.value = false
  }
}

function save() {
  form.patch(route('settings.diets.update'), {
    preserveScroll: true,
    onSuccess: () => snackbar.showSuccess(tr('Configuracion actualizada')),
  })
}

const adminLinks = [
  { label: tr('Ingredientes'), icon: 'mdi-food-apple', route: 'v2.settings.diets.ingredients' },
  { label: tr('Plantillas de Dieta'), icon: 'mdi-book-open-variant', route: 'v2.settings.diets.recipes' },
  { label: tr('Planes Guardados'), icon: 'mdi-calendar-check-outline', route: 'v2.settings.diets.plans' },
]
</script>

<template>
  <Head title="Dietas" />
  <LayoutV2>
    <template #title>Dietas</template>

    <div class="mb-6">
      <h1 class="text-h5 font-weight-bold">Dietas</h1>
      <p class="text-body-2 text-medium-emphasis mt-1">
        Activa el modulo de Dietas para tu organizacion y administra ingredientes, recetas y plantillas.
      </p>
    </div>

    <!-- Toggle -->
    <v-card rounded="xl" elevation="0" border class="mb-4">
      <v-card-title class="text-subtitle-1 font-weight-bold">Activacion</v-card-title>
      <v-card-text class="pa-4">
        <div class="d-flex justify-space-between align-center">
          <div>
            <div class="text-body-1 font-weight-medium">Habilitar modulo de Dietas</div>
            <div class="text-caption text-medium-emphasis mt-1">Aplica a la organizacion actual (multi-tenant).</div>
          </div>
          <div class="d-flex align-center ga-3">
            <v-switch
              v-model="form.diets_enabled"
              hide-details
              color="primary"
              density="compact"
            />
            <v-btn
              variant="flat"
              color="primary"
              size="small"
              :loading="form.processing"
              @click="save"
            >
              Guardar
            </v-btn>
          </div>
        </div>
      </v-card-text>
    </v-card>

    <!-- SMAE Premium Banner -->
    <v-card v-if="organization.diets_enabled" rounded="xl" elevation="0" :color="organization.smae_premium_enabled ? 'success' : 'secondary'" variant="tonal" class="mb-4">
      <v-card-text class="pa-4">
        <div class="d-flex align-center justify-space-between flex-wrap ga-3">
          <div class="d-flex align-center ga-3">
            <v-avatar color="primary" size="40"><v-icon icon="mdi-shield-star" /></v-avatar>
            <div>
              <div class="text-body-1 font-weight-bold">
                Catálogo SMAE Premium
                <v-chip v-if="organization.smae_premium_enabled" size="x-small" color="success" variant="flat" class="ml-2">ACTIVO</v-chip>
                <v-chip v-else-if="organization.smae_premium_requested_at" size="x-small" color="warning" variant="flat" class="ml-2">SOLICITADO</v-chip>
              </div>
              <div class="text-caption text-medium-emphasis mt-1">
                <span v-if="organization.smae_premium_enabled">2600+ alimentos del Sistema Mexicano de Alimentos Equivalentes con Índice y Carga Glicémica.</span>
                <span v-else-if="organization.smae_premium_requested_at">Recibimos tu solicitud. Te contactaremos para revisar términos de licencia con FNS A.C.</span>
                <span v-else>Activa el catálogo profesional con 2600 alimentos validados, IG, CG y datos completos. Ideal para nutriólogos clínicos y diabetología.</span>
              </div>
            </div>
          </div>
          <v-btn
            v-if="!organization.smae_premium_enabled && !organization.smae_premium_requested_at"
            color="primary"
            variant="flat"
            prepend-icon="mdi-rocket-launch"
            :loading="requestingPremium"
            @click="requestPremium"
          >
            Solicitar acceso
          </v-btn>
        </div>
      </v-card-text>
    </v-card>

    <!-- Admin Links -->
    <v-card rounded="xl" elevation="0" border>
      <v-card-title class="text-subtitle-1 font-weight-bold">Administracion</v-card-title>
      <v-card-text class="pa-4">
        <v-row>
          <v-col v-for="link in adminLinks" :key="link.label" cols="12" md="4">
            <v-btn
              block
              variant="outlined"
              :prepend-icon="link.icon"
              :disabled="!link.route"
              @click="link.route && router.visit(route(link.route))"
            >
              {{ link.label }}
            </v-btn>
          </v-col>
        </v-row>
        <div class="text-caption text-medium-emphasis mt-3">
          Administra Ingredientes, Recetas y Planes Guardados desde estas pantallas.
        </div>
      </v-card-text>
    </v-card>
  </LayoutV2>
</template>
