<script setup>
import { Head, Link } from '@inertiajs/vue3'

defineProps({
  message: { type: String },
})
</script>

<template>
  <Head title="Invitacion Invalida" />

  <v-app>
    <v-main class="d-flex align-center justify-center" style="min-height: 100vh; background: linear-gradient(135deg, #00897B 0%, #00ACC1 100%)">
      <v-container fluid class="d-flex align-center justify-center pa-4">
        <v-card rounded="xl" elevation="8" class="mx-auto w-100 text-center" max-width="440">
          <!-- Header -->
          <div class="pt-8 pb-2 px-6">
            <v-avatar color="error" size="64" class="mb-4">
              <v-icon icon="mdi-close-circle-outline" size="32" />
            </v-avatar>
            <h1 class="text-h5 font-weight-bold">Invitacion No Valida</h1>
            <p class="text-body-2 text-medium-emphasis mt-2 mx-2">
              {{ message || 'Esta invitacion es invalida o ha expirado. Solicita una nueva invitacion al administrador.' }}
            </p>
          </div>

          <v-card-text class="px-6 pb-8">
            <v-btn
              :href="route('v2.login')"
              tag="a"
              color="primary"
              variant="flat"
              block
              size="large"
              class="text-none font-weight-bold mb-4"
            >
              Ir al Inicio de Sesion
            </v-btn>

            <div class="text-body-2 text-medium-emphasis">
              ¿Necesitas ayuda? Pide una invitación nueva al administrador de tu clínica.
            </div>
          </v-card-text>
        </v-card>
      </v-container>
    </v-main>
  </v-app>
</template>
