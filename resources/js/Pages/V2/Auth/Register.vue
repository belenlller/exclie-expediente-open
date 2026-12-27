<script setup>
import { computed, ref } from 'vue'
import { Head, Link, useForm, usePage } from '@inertiajs/vue3'
import AuthShell from '@/Components/V2/Auth/AuthShell.vue'
import { useLocale } from '@/composables/useLocale'

const { tr } = useLocale()

// Registro separado médico / paciente (2026-10-02). Primero se elige el
// perfil; ?perfil=medico|paciente (landing) lo preselecciona.
const props = defineProps({
  perfil: { type: String, default: null },
})

const page = usePage()

const perfiles = [
  {
    value: 'medico',
    title: tr('Soy médico'),
    subtitle: tr('Expediente clínico, agenda, recetas y tu propio consultorio.'),
    icon: 'mdi-stethoscope',
    color: 'primary',
  },
  {
    value: 'paciente',
    title: tr('Soy paciente'),
    subtitle: tr('Tu expediente personal, tus consultas, recetas y estudios.'),
    icon: 'mdi-account-heart',
    color: 'secondary',
  },
]

const form = useForm({
  perfil: props.perfil,
  name: '',
  email: '',
  password: '',
  password_confirmation: '',
  acepta_aviso: false,
  _token: page.props.csrf_token || '',
})

const step = ref(props.perfil ? 2 : 1)
const showPassword = ref(false)

const selected = computed(() => perfiles.find((p) => p.value === form.perfil) ?? null)

const googleHref = computed(() => {
  const base = route('auth.google')
  return form.perfil ? `${base}?perfil=${form.perfil}` : base
})

function choose(value) {
  form.perfil = value
  form.clearErrors('perfil')
  step.value = 2
}

function submit() {
  form.post(route('register'), {
    onFinish: () => form.reset('password', 'password_confirmation'),
  })
}
</script>

<template>
  <Head title="Crear cuenta" />

  <AuthShell :max-width="480">
          <div class="text-center pt-8 pb-2 px-6">
            <v-avatar color="primary" size="56" class="mb-4">
              <v-icon :icon="selected?.icon ?? 'mdi-account-plus-outline'" size="28" />
            </v-avatar>
            <h1 class="text-h5 font-weight-bold">Crear cuenta</h1>
            <p class="text-body-2 text-medium-emphasis mt-1">
              {{ step === 1 ? '¿Cómo usarás Exclie?' : selected?.title }}
            </p>
          </div>

          <v-card-text class="px-6 pb-8">
            <v-window v-model="step">
              <!-- Paso 1: perfil -->
              <v-window-item :value="1">
                <div class="d-flex flex-column ga-3">
                  <v-card
                    v-for="p in perfiles"
                    :key="p.value"
                    variant="outlined"
                    rounded="lg"
                    class="pa-4"
                    :color="form.perfil === p.value ? p.color : undefined"
                    @click="choose(p.value)"
                  >
                    <div class="d-flex align-center ga-4">
                      <v-avatar :color="p.color" variant="tonal" size="48">
                        <v-icon :icon="p.icon" />
                      </v-avatar>
                      <div class="flex-grow-1">
                        <div class="text-subtitle-1 font-weight-bold text-high-emphasis">{{ p.title }}</div>
                        <div class="text-body-2 text-medium-emphasis">{{ p.subtitle }}</div>
                      </div>
                      <v-icon icon="mdi-chevron-right" class="text-medium-emphasis" />
                    </div>
                  </v-card>
                </div>
                <v-alert v-if="form.errors.perfil" type="error" variant="tonal" density="compact" class="mt-4">
                  {{ form.errors.perfil }}
                </v-alert>
              </v-window-item>

              <!-- Paso 2: datos -->
              <v-window-item :value="2">
                <v-btn
                  variant="text"
                  size="small"
                  prepend-icon="mdi-arrow-left"
                  class="text-none mb-3 px-1"
                  @click="step = 1"
                >
                  Cambiar perfil
                </v-btn>

                <v-btn
                  :href="googleHref"
                  tag="a"
                  variant="outlined"
                  block
                  size="large"
                  class="mb-5 text-none"
                  color="surface-variant"
                >
                  <template #prepend>
                    <svg class="mr-1" width="20" height="20" viewBox="0 0 24 24" xmlns="http://www.w3.org/2000/svg" aria-hidden="true">
                      <path fill="#4285F4" d="M22.56 12.25c0-.78-.07-1.53-.2-2.25H12v4.26h5.92c-.26 1.37-1.04 2.53-2.21 3.31v2.77h3.57c2.08-1.92 3.28-4.74 3.28-8.09z"/>
                      <path fill="#34A853" d="M12 23c2.97 0 5.46-.98 7.28-2.66l-3.57-2.77c-.98.66-2.23 1.06-3.71 1.06-2.86 0-5.29-1.93-6.16-4.53H2.18v2.84C3.99 20.53 7.7 23 12 23z"/>
                      <path fill="#FBBC05" d="M5.84 14.09c-.22-.66-.35-1.36-.35-2.09s.13-1.43.35-2.09V7.07H2.18C1.43 8.55 1 10.22 1 12s.43 3.45 1.18 4.93l2.85-2.22.81-.62z"/>
                      <path fill="#EA4335" d="M12 5.38c1.62 0 3.06.56 4.21 1.64l3.15-3.15C17.45 2.09 14.97 1 12 1 7.7 1 3.99 3.47 2.18 7.07l3.66 2.84c.87-2.6 3.3-4.53 6.16-4.53z"/>
                    </svg>
                  </template>
                  Registrarme con Google
                </v-btn>

                <div class="d-flex align-center mb-5">
                  <v-divider />
                  <span class="text-caption text-medium-emphasis px-3">O con tu correo</span>
                  <v-divider />
                </div>

                <v-form @submit.prevent="submit">
                  <v-text-field
                    v-model="form.name"
                    label="Nombre completo"
                    variant="outlined"
                    density="comfortable"
                    prepend-inner-icon="mdi-account-outline"
                    :error-messages="form.errors.name"
                    autocomplete="name"
                    class="mb-1"
                  />
                  <v-text-field
                    v-model="form.email"
                    label="Correo electrónico"
                    type="email"
                    variant="outlined"
                    density="comfortable"
                    prepend-inner-icon="mdi-email-outline"
                    :error-messages="form.errors.email"
                    autocomplete="username"
                    class="mb-1"
                  />
                  <v-text-field
                    v-model="form.password"
                    label="Contraseña"
                    :type="showPassword ? 'text' : 'password'"
                    variant="outlined"
                    density="comfortable"
                    prepend-inner-icon="mdi-lock-outline"
                    :append-inner-icon="showPassword ? 'mdi-eye-off' : 'mdi-eye'"
                    :error-messages="form.errors.password"
                    autocomplete="new-password"
                    class="mb-1"
                    @click:append-inner="showPassword = !showPassword"
                  />
                  <v-text-field
                    v-model="form.password_confirmation"
                    label="Confirmar contraseña"
                    :type="showPassword ? 'text' : 'password'"
                    variant="outlined"
                    density="comfortable"
                    prepend-inner-icon="mdi-lock-check-outline"
                    :error-messages="form.errors.password_confirmation"
                    autocomplete="new-password"
                    class="mb-1"
                  />

                  <v-checkbox
                    v-model="form.acepta_aviso"
                    color="primary"
                    density="compact"
                    :error-messages="form.errors.acepta_aviso"
                    class="mb-3"
                  >
                    <template #label>
                      <span class="text-body-2">
                        Acepto el
                        <a :href="route('privacy.policy')" target="_blank" rel="noopener" class="text-primary" @click.stop>aviso de privacidad</a>
                        y las
                        <a :href="route('terms.service')" target="_blank" rel="noopener" class="text-primary" @click.stop>condiciones del servicio</a>.
                      </span>
                    </template>
                  </v-checkbox>

                  <v-btn
                    type="submit"
                    color="primary"
                    variant="flat"
                    block
                    size="large"
                    :loading="form.processing"
                    :disabled="!form.acepta_aviso"
                    class="text-none font-weight-bold"
                  >
                    Crear mi cuenta
                  </v-btn>
                </v-form>
              </v-window-item>
            </v-window>

            <div class="text-center mt-5">
              <span class="text-body-2 text-medium-emphasis">¿Ya tienes cuenta? </span>
              <Link :href="route('login')" class="text-body-2 text-primary font-weight-medium text-decoration-none">
                Inicia sesión
              </Link>
            </div>
          </v-card-text>
  </AuthShell>
</template>
