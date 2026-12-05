<script setup>
import { Head, useForm } from '@inertiajs/vue3'
import AuthShell from '@/Components/V2/Auth/AuthShell.vue'

const form = useForm({
  password: '',
})

const submit = () => {
  form.post(route('password.confirm'), {
    onFinish: () => form.reset(),
  })
}
</script>

<template>
  <Head title="Confirmar Contraseña" />

  <AuthShell :max-width="440">
          <!-- Header -->
          <div class="text-center pt-8 pb-2 px-6">
            <v-avatar color="primary" size="56" class="mb-4">
              <v-icon icon="mdi-shield-lock-outline" size="28" />
            </v-avatar>
            <h1 class="text-h5 font-weight-bold">Confirmar Contraseña</h1>
            <p class="text-body-2 text-medium-emphasis mt-1 mx-2">
              Esta es una zona segura de la aplicación. Por favor confirma tu contraseña antes de continuar.
            </p>
          </div>

          <v-card-text class="px-6 pb-8">
            <v-form @submit.prevent="submit">
              <v-text-field
                v-model="form.password"
                label="Contraseña"
                type="password"
                variant="outlined"
                density="comfortable"
                prepend-inner-icon="mdi-lock-outline"
                :error-messages="form.errors.password"
                autofocus
                autocomplete="current-password"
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
                Confirmar
              </v-btn>
            </v-form>
          </v-card-text>
  </AuthShell>
</template>
