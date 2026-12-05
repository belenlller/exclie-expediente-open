<script setup>
defineProps({
  message: { type: String, default: null },
})
</script>

<template>
  <v-app>
    <v-main class="d-flex align-center justify-center" style="min-height: 100vh">
      <v-card rounded="xl" elevation="2" class="text-center pa-8" max-width="440">
        <v-avatar color="error" size="80" class="mb-4">
          <v-icon icon="mdi-close-circle-outline" size="48" />
        </v-avatar>

        <h1 class="text-h5 font-weight-bold mb-3">Enlace No Valido</h1>

        <p class="text-body-1 text-medium-emphasis mb-6">
          {{ message || 'Este enlace de acceso no es valido o ha expirado.' }}
        </p>

        <div class="d-flex flex-column ga-2">
          <v-btn
            color="primary"
            variant="flat"
            block
            prepend-icon="mdi-login"
            :href="route('v2.login')"
            tag="a"
          >
            Iniciar Sesion
          </v-btn>
        </div>
      </v-card>
    </v-main>
  </v-app>
</template>
