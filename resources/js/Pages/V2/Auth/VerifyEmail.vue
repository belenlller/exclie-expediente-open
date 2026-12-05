<script setup>
import { computed } from 'vue'
import { Head, Link, useForm } from '@inertiajs/vue3'
import AuthShell from '@/Components/V2/Auth/AuthShell.vue'

const props = defineProps({
  status: { type: String },
})

const form = useForm({})

const submit = () => {
  form.post(route('verification.send'))
}

const verificationLinkSent = computed(
  () => props.status === 'verification-link-sent',
)
</script>

<template>
  <Head title="Verificar Correo" />

  <AuthShell :max-width="440">
          <!-- Header -->
          <div class="text-center pt-8 pb-2 px-6">
            <v-avatar color="primary" size="56" class="mb-4">
              <v-icon icon="mdi-email-check-outline" size="28" />
            </v-avatar>
            <h1 class="text-h5 font-weight-bold">Verifica tu Correo</h1>
            <p class="text-body-2 text-medium-emphasis mt-1 mx-2">
              Gracias por registrarte. Antes de continuar, verifica tu correo electronico haciendo clic en el enlace que te enviamos. Si no lo recibiste, te enviaremos otro.
            </p>
          </div>

          <v-card-text class="px-6 pb-8">
            <!-- Success message -->
            <v-alert v-if="verificationLinkSent" type="success" variant="tonal" density="compact" class="mb-4">
              Se ha enviado un nuevo enlace de verificación a tu correo electrónico.
            </v-alert>

            <v-form @submit.prevent="submit">
              <v-btn
                type="submit"
                color="primary"
                variant="flat"
                block
                size="large"
                :loading="form.processing"
                class="text-none font-weight-bold"
              >
                Reenviar correo de verificación
              </v-btn>
            </v-form>

            <!-- Logout -->
            <div class="text-center mt-5">
              <Link
                :href="route('logout')"
                method="post"
                as="button"
                class="text-body-2 text-primary font-weight-medium"
                style="background: none; border: none; cursor: pointer; text-decoration: none;"
              >
                Cerrar sesión
              </Link>
            </div>
          </v-card-text>
  </AuthShell>
</template>
