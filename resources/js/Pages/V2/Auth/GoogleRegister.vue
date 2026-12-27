<script setup>
import { Head, Link, useForm, usePage } from '@inertiajs/vue3'
import AuthShell from '@/Components/V2/Auth/AuthShell.vue'
import { useLocale } from '@/composables/useLocale'

const { tr } = useLocale()

// "¿Cómo usarás Exclie?" — tras entrar con Google con un correo nuevo. La cuenta
// NO existe todavía: se crea al elegir perfil y aceptar el aviso de privacidad.
const props = defineProps({
  google: { type: Object, required: true },
  perfil: { type: String, default: null },
})

const page = usePage()

const perfiles = [
  { value: 'medico', title: tr('Soy médico'), subtitle: tr('Expediente clínico, agenda, recetas y tu propio consultorio.'), icon: 'mdi-stethoscope', color: 'primary' },
  { value: 'paciente', title: tr('Soy paciente'), subtitle: tr('Tu expediente personal, tus consultas, recetas y estudios.'), icon: 'mdi-account-heart', color: 'secondary' },
]

const form = useForm({
  perfil: props.perfil,
  acepta_aviso: false,
  _token: page.props.csrf_token || '',
})

function submit() {
  form.post(route('auth.google.register.store'))
}
</script>

<template>
  <Head title="¿Cómo usarás Exclie?" />

  <AuthShell :max-width="480">
          <div class="text-center pt-8 pb-2 px-6">
            <v-avatar size="56" class="mb-3" color="primary">
              <v-img v-if="google.avatar" :src="google.avatar" alt="" />
              <v-icon v-else icon="mdi-account" size="28" />
            </v-avatar>
            <h1 class="text-h5 font-weight-bold">¿Cómo usarás Exclie?</h1>
            <p class="text-body-2 text-medium-emphasis mt-1">
              {{ google.name || 'Hola' }} · {{ google.email }}
            </p>
          </div>

          <v-card-text class="px-6 pb-8">
            <v-form @submit.prevent="submit">
              <div class="d-flex flex-column ga-3 mb-2" role="radiogroup" aria-label="Perfil">
                <v-card
                  v-for="p in perfiles"
                  :key="p.value"
                  variant="outlined"
                  rounded="lg"
                  class="pa-4"
                  :color="form.perfil === p.value ? p.color : undefined"
                  role="radio"
                  :aria-checked="form.perfil === p.value"
                  @click="form.perfil = p.value; form.clearErrors('perfil')"
                >
                  <div class="d-flex align-center ga-4">
                    <v-avatar :color="p.color" variant="tonal" size="48">
                      <v-icon :icon="p.icon" />
                    </v-avatar>
                    <div class="flex-grow-1">
                      <div class="text-subtitle-1 font-weight-bold text-high-emphasis">{{ p.title }}</div>
                      <div class="text-body-2 text-medium-emphasis">{{ p.subtitle }}</div>
                    </div>
                    <v-icon :icon="form.perfil === p.value ? 'mdi-radiobox-marked' : 'mdi-radiobox-blank'" />
                  </div>
                </v-card>
              </div>
              <v-alert v-if="form.errors.perfil" type="error" variant="tonal" density="compact" class="mb-2">
                {{ form.errors.perfil }}
              </v-alert>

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
                :disabled="!form.perfil || !form.acepta_aviso"
                class="text-none font-weight-bold"
              >
                Crear mi cuenta
              </v-btn>
            </v-form>

            <div class="text-center mt-5">
              <Link :href="route('login')" class="text-body-2 text-primary text-decoration-none">
                Cancelar y volver
              </Link>
            </div>
          </v-card-text>
  </AuthShell>
</template>
