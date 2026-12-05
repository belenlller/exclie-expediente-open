<script setup>
import { Head, Link, useForm } from '@inertiajs/vue3'

const props = defineProps({
  invitation: { type: Object, required: true },
  token: { type: String, required: true },
  prefilled_email: { type: String, default: '' },
  prefilled_phone: { type: String, default: '' },
})

const form = useForm({
  name: '',
  email: props.prefilled_email || '',
  password: '',
  password_confirmation: '',
  professional_license: '',
  specialty: '',
  phone: props.prefilled_phone || '',
  token: props.token,
})

const submit = () => {
  form.post(route('invitations.register.process', props.token), {
    onFinish: () => form.reset('password', 'password_confirmation'),
  })
}
</script>

<template>
  <Head title="Aceptar Invitacion" />

  <v-app>
    <v-main class="d-flex align-center justify-center" style="min-height: 100vh; background: linear-gradient(135deg, #00897B 0%, #00ACC1 100%)">
      <v-container fluid class="d-flex align-center justify-center pa-4">
        <v-card rounded="xl" elevation="8" class="mx-auto w-100" max-width="520">
          <!-- Header -->
          <div class="text-center pt-8 pb-2 px-6">
            <v-avatar color="success" size="56" class="mb-4">
              <v-icon icon="mdi-check-circle-outline" size="28" />
            </v-avatar>
            <h1 class="text-h5 font-weight-bold">¡Has sido invitado a Exclie!</h1>
            <p class="text-body-2 text-medium-emphasis mt-1">
              {{ invitation.inviter?.name }} te invita a unirte a la plataforma medica.
            </p>
          </div>

          <v-card-text class="px-6 pb-8">
            <!-- Invitation message -->
            <v-alert
              v-if="invitation.message"
              type="info"
              variant="tonal"
              density="compact"
              class="mb-4"
            >
              <span class="font-italic">"{{ invitation.message }}"</span>
            </v-alert>

            <v-form @submit.prevent="submit">
              <v-text-field
                v-model="form.name"
                label="Nombre completo *"
                type="text"
                variant="outlined"
                density="comfortable"
                prepend-inner-icon="mdi-account-outline"
                :error-messages="form.errors.name"
                autofocus
                autocomplete="name"
                placeholder="Dr. Juan Perez"
                class="mb-1"
              />

              <v-text-field
                v-model="form.email"
                label="Correo Electronico *"
                type="email"
                variant="outlined"
                density="comfortable"
                prepend-inner-icon="mdi-email-outline"
                :error-messages="form.errors.email"
                :readonly="!!prefilled_email"
                autocomplete="email"
                class="mb-1"
              />
              <p v-if="prefilled_email" class="text-caption text-medium-emphasis mt-n2 mb-3 ml-1">
                El correo debe coincidir con el de la invitacion.
              </p>

              <v-text-field
                v-model="form.professional_license"
                label="Cedula Profesional"
                type="text"
                variant="outlined"
                density="comfortable"
                prepend-inner-icon="mdi-card-account-details-outline"
                :error-messages="form.errors.professional_license"
                placeholder="1234567"
                class="mb-1"
              />

              <v-text-field
                v-model="form.specialty"
                label="Especialidad"
                type="text"
                variant="outlined"
                density="comfortable"
                prepend-inner-icon="mdi-stethoscope"
                :error-messages="form.errors.specialty"
                placeholder="Medicina General"
                class="mb-1"
              />

              <v-text-field
                v-model="form.phone"
                label="Telefono"
                type="tel"
                variant="outlined"
                density="comfortable"
                prepend-inner-icon="mdi-phone-outline"
                :error-messages="form.errors.phone"
                placeholder="5551234567"
                class="mb-1"
              />

              <v-text-field
                v-model="form.password"
                label="Contraseña *"
                type="password"
                variant="outlined"
                density="comfortable"
                prepend-inner-icon="mdi-lock-outline"
                :error-messages="form.errors.password"
                autocomplete="new-password"
                class="mb-1"
              />

              <v-text-field
                v-model="form.password_confirmation"
                label="Confirmar Contraseña *"
                type="password"
                variant="outlined"
                density="comfortable"
                prepend-inner-icon="mdi-lock-check-outline"
                :error-messages="form.errors.password_confirmation"
                autocomplete="new-password"
                class="mb-2"
              />

              <!-- Role info -->
              <v-alert type="info" variant="tonal" density="compact" class="mb-4">
                <v-icon icon="mdi-information-outline" class="mr-1" />
                Al registrarte, se te asignara el rol de <strong>{{ invitation.role_assigned }}</strong>.
                Despues de registrarte, deberas completar tu perfil profesional.
              </v-alert>

              <v-btn
                type="submit"
                color="primary"
                variant="flat"
                block
                size="large"
                :loading="form.processing"
                class="text-none font-weight-bold"
              >
                Crear Cuenta y Aceptar Invitacion
              </v-btn>
            </v-form>

            <!-- Login link -->
            <div class="text-center mt-5">
              <span class="text-body-2 text-medium-emphasis">¿Ya tienes cuenta? </span>
              <Link :href="route('v2.login')" class="text-body-2 text-primary font-weight-medium text-decoration-none">
                Inicia sesion aqui
              </Link>
            </div>
          </v-card-text>
        </v-card>
      </v-container>
    </v-main>
  </v-app>
</template>
