<script setup>
import { ref } from 'vue'
import { Head, Link, useForm, usePage } from '@inertiajs/vue3'
import AuthShell from '@/Components/V2/Auth/AuthShell.vue'

defineProps({
  canResetPassword: { type: Boolean },
  status: { type: String },
  canDemoLogin: { type: Boolean, default: false },
})

const page = usePage()

const form = useForm({
  email: '',
  password: '',
  remember: false,
  _token: page.props.csrf_token || '',
})

const submit = () => {
  form.post(route('login'), {
    onFinish: () => form.reset('password'),
  })
}

// Sandbox demo efímero: cada visitante recibe su propia organización
// desechable (médico o paciente). Ver config/demo.php → ephemeral.
const demoForm = useForm({
  _token: page.props.csrf_token || '',
})
const demoStarting = ref(null)

const startDemo = (role) => {
  demoStarting.value = role
  demoForm.post(route('demo.start', role), {
    onFinish: () => { demoStarting.value = null },
  })
}
</script>

<template>
  <Head title="Iniciar sesión" />

  <AuthShell>
    <div class="pa-6 pa-sm-8">
      <h2 class="text-h5 font-weight-semibold mb-1">Iniciar sesión</h2>
      <p class="text-body-2 text-medium-emphasis mb-6">Entra a tu expediente clínico.</p>

      <v-alert v-if="status" type="success" variant="tonal" density="compact" class="mb-4">
        {{ status }}
      </v-alert>
      <!-- Errores del login con Google (sesión expirada, cuenta desactivada, etc.) -->
      <v-alert v-if="page.props.flash?.error" type="error" variant="tonal" density="compact" class="mb-4">
        {{ page.props.flash.error }}
      </v-alert>

      <v-btn
        :href="route('auth.google')"
        tag="a"
        variant="outlined"
        block
        size="large"
        class="mb-5 text-none"
        color="on-surface"
        :style="{ borderColor: 'rgb(var(--v-theme-outline))' }"
      >
        <template #prepend>
          <svg class="mr-1" width="20" height="20" viewBox="0 0 24 24" xmlns="http://www.w3.org/2000/svg" aria-hidden="true">
            <path fill="#4285F4" d="M22.56 12.25c0-.78-.07-1.53-.2-2.25H12v4.26h5.92c-.26 1.37-1.04 2.53-2.21 3.31v2.77h3.57c2.08-1.92 3.28-4.74 3.28-8.09z"/>
            <path fill="#34A853" d="M12 23c2.97 0 5.46-.98 7.28-2.66l-3.57-2.77c-.98.66-2.23 1.06-3.71 1.06-2.86 0-5.29-1.93-6.16-4.53H2.18v2.84C3.99 20.53 7.7 23 12 23z"/>
            <path fill="#FBBC05" d="M5.84 14.09c-.22-.66-.35-1.36-.35-2.09s.13-1.43.35-2.09V7.07H2.18C1.43 8.55 1 10.22 1 12s.43 3.45 1.18 4.93l2.85-2.22.81-.62z"/>
            <path fill="#EA4335" d="M12 5.38c1.62 0 3.06.56 4.21 1.64l3.15-3.15C17.45 2.09 14.97 1 12 1 7.7 1 3.99 3.47 2.18 7.07l3.66 2.84c.87-2.6 3.3-4.53 6.16-4.53z"/>
          </svg>
        </template>
        Continuar con Google
      </v-btn>

      <div class="d-flex align-center mb-5">
        <v-divider />
        <span class="text-caption text-medium-emphasis px-3 text-no-wrap">o con tu correo</span>
        <v-divider />
      </div>

      <v-form @submit.prevent="submit">
        <v-text-field
          v-model="form.email"
          label="Correo electrónico o CURP"
          type="text"
          variant="outlined"
          density="comfortable"
          prepend-inner-icon="mdi-email-outline"
          :error-messages="form.errors.email"
          autofocus
          autocomplete="username"
          class="mb-1"
        />

        <v-text-field
          v-model="form.password"
          label="Contraseña"
          type="password"
          variant="outlined"
          density="comfortable"
          prepend-inner-icon="mdi-lock-outline"
          :error-messages="form.errors.password"
          autocomplete="current-password"
          class="mb-1"
        />

        <div class="d-flex align-center justify-space-between mb-4">
          <v-checkbox
            v-model="form.remember"
            label="Recordarme"
            density="compact"
            hide-details
            color="primary"
          />
          <Link
            v-if="canResetPassword"
            :href="route('v2.forgot-password')"
            class="text-caption text-primary text-decoration-none"
          >
            ¿Olvidaste tu contraseña?
          </Link>
        </div>

        <v-btn
          type="submit"
          color="primary"
          variant="flat"
          block
          size="large"
          :loading="form.processing"
          class="text-none font-weight-bold"
          append-icon="mdi-arrow-right"
        >
          Iniciar sesión
        </v-btn>
      </v-form>

      <!-- Sandbox demo efímero -->
      <template v-if="canDemoLogin">
        <div class="d-flex align-center mt-6 mb-4">
          <v-divider />
          <span class="text-caption text-medium-emphasis px-3 text-no-wrap">Probar sin registrarte</span>
          <v-divider />
        </div>

        <div class="d-flex ga-2">
          <v-btn
            variant="tonal"
            color="primary"
            size="large"
            prepend-icon="mdi-stethoscope"
            :loading="demoStarting === 'medico'"
            :disabled="demoForm.processing"
            class="text-none flex-grow-1"
            @click="startDemo('medico')"
          >
            Médico
          </v-btn>
          <v-btn
            variant="tonal"
            color="primary"
            size="large"
            prepend-icon="mdi-account-heart"
            :loading="demoStarting === 'paciente'"
            :disabled="demoForm.processing"
            class="text-none flex-grow-1"
            @click="startDemo('paciente')"
          >
            Paciente
          </v-btn>
        </div>

        <p class="text-caption text-medium-emphasis text-center mt-3 mb-0">
          Pacientes y datos ficticios. Puedes usar todo, incluida la IA; se borra al terminar.
        </p>
      </template>

      <div class="text-center mt-6">
        <span class="text-body-2 text-medium-emphasis">¿No tienes cuenta? </span>
        <Link :href="route('v2.register')" class="text-body-2 text-primary font-weight-medium text-decoration-none">
          Regístrate gratis
        </Link>
      </div>
    </div>
  </AuthShell>
</template>
