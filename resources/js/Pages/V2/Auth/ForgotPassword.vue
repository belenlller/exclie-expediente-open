<script setup>
import { Head, Link, useForm } from '@inertiajs/vue3'
import AuthShell from '@/Components/V2/Auth/AuthShell.vue'

defineProps({
  status: { type: String },
})

const form = useForm({
  email: '',
})

const submit = () => {
  form.post(route('password.email'))
}
</script>

<template>
  <Head title="Recuperar contraseña" />

  <AuthShell :max-width="440">
          <!-- Header -->
          <div class="text-center pt-8 pb-2 px-6">
            <v-avatar color="primary" size="56" class="mb-4">
              <v-icon icon="mdi-lock-reset" size="28" />
            </v-avatar>
            <h1 class="text-h5 font-weight-bold">Recuperar contraseña</h1>
            <p class="text-body-2 text-medium-emphasis mt-1 mx-2">
              Ingresa tu correo electronico y te enviaremos un enlace para restablecer tu contrasena.
            </p>
          </div>

          <v-card-text class="px-6 pb-8">
            <!-- Status message -->
            <v-alert v-if="status" type="success" variant="tonal" density="compact" class="mb-4">
              {{ status }}
            </v-alert>

            <v-form @submit.prevent="submit">
              <v-text-field
                v-model="form.email"
                label="Correo electrónico"
                type="email"
                variant="outlined"
                density="comfortable"
                prepend-inner-icon="mdi-email-outline"
                :error-messages="form.errors.email"
                autofocus
                autocomplete="username"
                class="mb-4"
              />

              <v-btn
                type="submit"
                color="primary"
                variant="flat"
                block
                size="large"
                :loading="form.processing"
                class="text-none font-weight-bold"
              >
                Enviar Enlace de Restablecimiento
              </v-btn>
            </v-form>

            <!-- Back to login -->
            <div class="text-center mt-5">
              <Link :href="route('v2.login')" class="text-body-2 text-primary font-weight-medium text-decoration-none">
                <v-icon icon="mdi-arrow-left" size="small" class="mr-1" />
                Volver al inicio de sesion
              </Link>
            </div>
          </v-card-text>
  </AuthShell>
</template>
