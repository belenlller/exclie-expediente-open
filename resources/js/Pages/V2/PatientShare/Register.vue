<script setup>
import { Head, useForm } from '@inertiajs/vue3'

const props = defineProps({
  share: { type: Object, default: null },
  token: { type: String, required: true },
  categories: { type: Array, default: () => [] },
  patient_name: { type: String, default: '' },
})

const form = useForm({
  name: '',
  email: props.share?.doctor_email || '',
  password: '',
  password_confirmation: '',
  professional_license: '',
  specialty: '',
})

function submit() {
  form.post(route('patient-share.register.process', props.token))
}
</script>

<template>
  <Head title="Registro por Compartición" />
  <v-app>
    <v-main class="d-flex align-center justify-center" style="min-height: 100vh">
      <v-card rounded="xl" elevation="2" class="pa-6" max-width="560" width="100%">
        <!-- Header -->
        <div class="text-center mb-6">
          <v-avatar color="primary" size="64" class="mb-3">
            <v-icon icon="mdi-account-plus" size="32" />
          </v-avatar>
          <h1 class="text-h5 font-weight-bold">Accede a la Informacion del Paciente</h1>
        </div>

        <!-- Patient Info -->
        <v-alert
          type="info"
          variant="tonal"
          rounded="lg"
          class="mb-6"
          icon="mdi-card-account-details"
        >
          <div class="font-weight-medium">{{ patient_name }}</div>
          <div class="text-body-2 mt-1">quiere compartir su informacion medica contigo</div>
          <div class="d-flex flex-wrap ga-1 mt-2">
            <v-chip
              v-for="cat in categories"
              :key="cat"
              size="small"
              color="info"
              variant="flat"
            >
              {{ cat }}
            </v-chip>
          </div>
        </v-alert>

        <p class="text-body-2 text-medium-emphasis text-center mb-5">
          Para acceder a esta informacion, necesitas una cuenta de medico en Exclie.
          Completa el registro a continuacion:
        </p>

        <!-- Form -->
        <v-form @submit.prevent="submit">
          <div class="d-flex flex-column ga-4">
            <v-text-field
              v-model="form.name"
              label="Nombre Completo *"
              placeholder="Dr. Juan Perez"
              variant="outlined"
              :error-messages="form.errors.name"
              required
            />

            <v-text-field
              v-model="form.email"
              label="Correo Electronico *"
              type="email"
              placeholder="doctor@ejemplo.com"
              variant="outlined"
              :error-messages="form.errors.email"
              required
            />

            <v-row dense>
              <v-col cols="12" md="6">
                <v-text-field
                  v-model="form.professional_license"
                  label="Cedula Profesional *"
                  placeholder="12345678"
                  variant="outlined"
                  :error-messages="form.errors.professional_license"
                  required
                />
              </v-col>
              <v-col cols="12" md="6">
                <v-text-field
                  v-model="form.specialty"
                  label="Especialidad"
                  placeholder="Medicina General"
                  variant="outlined"
                />
              </v-col>
            </v-row>

            <v-row dense>
              <v-col cols="12" md="6">
                <v-text-field
                  v-model="form.password"
                  label="Contrasena *"
                  type="password"
                  variant="outlined"
                  :error-messages="form.errors.password"
                  required
                />
              </v-col>
              <v-col cols="12" md="6">
                <v-text-field
                  v-model="form.password_confirmation"
                  label="Confirmar Contrasena *"
                  type="password"
                  variant="outlined"
                  required
                />
              </v-col>
            </v-row>

            <v-btn
              type="submit"
              color="primary"
              variant="flat"
              block
              size="large"
              prepend-icon="mdi-check"
              :loading="form.processing"
            >
              Registrarme y Ver Informacion
            </v-btn>

            <div class="text-center text-body-2 text-medium-emphasis">
              ¿Ya tienes cuenta?
              <a :href="route('v2.login')" class="text-primary text-decoration-none">
                Inicia sesion
              </a>
            </div>
          </div>
        </v-form>
      </v-card>
    </v-main>
  </v-app>
</template>
