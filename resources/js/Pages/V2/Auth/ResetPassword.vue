<script setup>
import { Head, useForm } from '@inertiajs/vue3'
import AuthShell from '@/Components/V2/Auth/AuthShell.vue'

const props = defineProps({
  email: { type: String, required: true },
  token: { type: String, required: true },
})

const form = useForm({
  token: props.token,
  email: props.email,
  password: '',
  password_confirmation: '',
})

const submit = () => {
  form.post(route('password.store'), {
    onFinish: () => form.reset('password', 'password_confirmation'),
  })
}
</script>

<template>
  <Head title="Restablecer Contraseña" />

  <AuthShell :max-width="440">
          <!-- Header -->
          <div class="text-center pt-8 pb-2 px-6">
            <v-avatar color="primary" size="56" class="mb-4">
              <v-icon icon="mdi-lock-reset" size="28" />
            </v-avatar>
            <h1 class="text-h5 font-weight-bold">Restablecer Contraseña</h1>
            <p class="text-body-2 text-medium-emphasis mt-1">Ingresa tu nueva contraseña</p>
          </div>

          <v-card-text class="px-6 pb-8">
            <v-form @submit.prevent="submit">
              <v-text-field
                v-model="form.email"
                label="Correo electrónico"
                type="email"
                variant="outlined"
                density="comfortable"
                prepend-inner-icon="mdi-email-outline"
                :error-messages="form.errors.email"
                readonly
                class="mb-1"
              />

              <v-text-field
                v-model="form.password"
                label="Nueva Contraseña"
                type="password"
                variant="outlined"
                density="comfortable"
                prepend-inner-icon="mdi-lock-outline"
                :error-messages="form.errors.password"
                autofocus
                autocomplete="new-password"
                class="mb-1"
              />

              <v-text-field
                v-model="form.password_confirmation"
                label="Confirmar Contraseña"
                type="password"
                variant="outlined"
                density="comfortable"
                prepend-inner-icon="mdi-lock-check-outline"
                :error-messages="form.errors.password_confirmation"
                autocomplete="new-password"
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
                Restablecer Contraseña
              </v-btn>
            </v-form>
          </v-card-text>
  </AuthShell>
</template>
