<script setup>
import { ref } from 'vue'
import { Head, Link, useForm, usePage } from '@inertiajs/vue3'
import AuthShell from '@/Components/V2/Auth/AuthShell.vue'

// "Vincular tu cuenta de Google" (H-006): ya existe una cuenta de Exclie con
// ese correo. Para ligar Google hay que demostrar que la cuenta es tuya: con tu
// contraseña de Exclie o con un enlace que llega a tu correo.
defineProps({
  google: { type: Object, required: true },
  status: { type: String, default: null },
})

const page = usePage()
const showPassword = ref(false)

const form = useForm({
  password: '',
  _token: page.props.csrf_token || '',
})

const emailForm = useForm({
  _token: page.props.csrf_token || '',
})

function submit() {
  form.post(route('auth.google.link.store'), {
    onFinish: () => form.reset('password'),
  })
}

function sendEmail() {
  emailForm.post(route('auth.google.link.email'), { preserveScroll: true })
}
</script>

<template>
  <Head title="Vincular cuenta de Google" />

  <AuthShell :max-width="460">
          <div class="text-center pt-8 pb-2 px-6">
            <v-avatar color="primary" size="56" class="mb-3">
              <v-icon icon="mdi-link-variant" size="28" />
            </v-avatar>
            <h1 class="text-h5 font-weight-bold">Vincular tu cuenta de Google</h1>
            <p class="text-body-2 text-medium-emphasis mt-2">
              Ya tienes una cuenta en Exclie con <strong>{{ google.email }}</strong>.
              Confirma que es tuya para entrar con Google de ahora en adelante.
            </p>
          </div>

          <v-card-text class="px-6 pb-8">
            <v-alert v-if="status" type="success" variant="tonal" density="compact" class="mb-4">
              {{ status }}
            </v-alert>

            <v-form @submit.prevent="submit">
              <v-text-field
                v-model="form.password"
                label="Contraseña de Exclie"
                :type="showPassword ? 'text' : 'password'"
                variant="outlined"
                density="comfortable"
                prepend-inner-icon="mdi-lock-outline"
                :append-inner-icon="showPassword ? 'mdi-eye-off' : 'mdi-eye'"
                :error-messages="form.errors.password"
                autocomplete="current-password"
                autofocus
                class="mb-2"
                @click:append-inner="showPassword = !showPassword"
              />
              <v-btn
                type="submit"
                color="primary"
                variant="flat"
                block
                size="large"
                :loading="form.processing"
                :disabled="!form.password"
                class="text-none font-weight-bold"
              >
                Vincular y entrar
              </v-btn>
            </v-form>

            <div class="d-flex align-center my-5">
              <v-divider />
              <span class="text-caption text-medium-emphasis px-3">¿No recuerdas tu contraseña?</span>
              <v-divider />
            </div>

            <v-btn
              variant="tonal"
              color="primary"
              block
              size="large"
              prepend-icon="mdi-email-fast-outline"
              :loading="emailForm.processing"
              class="text-none"
              @click="sendEmail"
            >
              Enviarme un enlace a mi correo
            </v-btn>
            <p class="text-caption text-medium-emphasis text-center mt-2 mb-0">
              El enlace caduca en 30 minutos y solo sirve una vez.
            </p>

            <div class="text-center mt-5">
              <Link :href="route('login')" class="text-body-2 text-primary text-decoration-none">
                Cancelar y volver
              </Link>
            </div>
          </v-card-text>
  </AuthShell>
</template>
