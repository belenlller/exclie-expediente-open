<script setup>
import { Head, useForm } from '@inertiajs/vue3'
import AuthShell from '@/Components/V2/Auth/AuthShell.vue'

const props = defineProps({
  user_email: { type: String, default: '' },
  // Activación por enlace de un solo uso (sin sesión): se envía a la URL firmada.
  submit_url: { type: String, default: '' },
  activation: { type: Boolean, default: false },
})

const form = useForm({
  password: '',
  password_confirmation: '',
})

const submit = () => {
  form.post(props.submit_url || route('password.first-change.update'), {
    onFinish: () => form.reset('password', 'password_confirmation'),
  })
}
</script>

<template>
  <Head title="Cambiar contraseña" />

  <AuthShell :max-width="480">
        <div class="pa-6">
          <div class="text-center mb-4">
            <v-avatar color="primary" size="64" class="mb-3">
              <v-icon icon="mdi-lock-reset" size="36" color="white" />
            </v-avatar>
            <h1 class="text-h5 font-weight-bold">Crea tu contraseña personal</h1>
            <p class="text-body-2 text-medium-emphasis mt-2">
              <template v-if="activation">Tu médico te dio acceso a tu expediente. Crea una contraseña que solo tú conozcas.</template>
              <template v-else>Por seguridad necesitamos que cambies la contraseña temporal que te dio tu médico.
              Elige una que solo tú conozcas.</template>
            </p>
          </div>

          <v-alert v-if="user_email" type="info" variant="tonal" density="compact" class="mb-4">
            <div class="text-caption">Cuenta</div>
            <div class="font-weight-medium">{{ user_email }}</div>
          </v-alert>

          <form @submit.prevent="submit">
            <v-text-field
              v-model="form.password"
              label="Nueva contraseña"
              type="password"
              variant="outlined"
              prepend-inner-icon="mdi-lock"
              autocomplete="new-password"
              autofocus
              :error-messages="form.errors.password"
              class="mb-3"
              hint="Mínimo 8 caracteres. Combina letras, números y un símbolo."
              persistent-hint
            />

            <v-text-field
              v-model="form.password_confirmation"
              label="Confirmar contraseña"
              type="password"
              variant="outlined"
              prepend-inner-icon="mdi-lock-check"
              autocomplete="new-password"
              :error-messages="form.errors.password_confirmation"
              class="mb-4"
            />

            <v-btn
              type="submit"
              color="primary"
              variant="flat"
              size="large"
              block
              :loading="form.processing"
              prepend-icon="mdi-check"
            >
              Guardar y entrar a mi portal
            </v-btn>
          </form>

          <p class="text-caption text-medium-emphasis mt-4 text-center">
            Tu contraseña solo la conocerás tú; tu médico no la ve.
          </p>
        </div>
  </AuthShell>
</template>
