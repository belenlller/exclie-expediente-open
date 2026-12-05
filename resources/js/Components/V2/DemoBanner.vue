<script setup>
import { computed, ref } from 'vue'
import { router, useForm, usePage } from '@inertiajs/vue3'

/**
 * Barra del sandbox demo. Cumple tres funciones:
 *  1. Que el visitante SEPA que está en una demo (sin esto, "no se guardó"
 *     se lee como "el sistema falla").
 *  2. Cambiar entre la vista del médico y la del paciente del MISMO caso.
 *  3. Dejar contacto para llevarse la prueba a una cuenta real.
 */
const page = usePage()
const demo = computed(() => page.props.demo || null)

const minutesLeft = computed(() => demo.value?.minutes_left ?? 0)
const isPatient = computed(() => demo.value?.role === 'paciente')

const switching = ref(false)
const switchView = () => {
  switching.value = true
  router.post(route('demo.switch-view'), {}, {
    onFinish: () => { switching.value = false },
  })
}

const leadDialog = ref(false)
const leadForm = useForm({ lead_name: '', lead_email: '', lead_specialty: '' })
const sendLead = () => {
  leadForm.post(route('demo.lead'), {
    preserveScroll: true,
    onSuccess: () => { leadDialog.value = false; leadForm.reset() },
  })
}
</script>

<template>
  <div v-if="demo?.active">
    <v-alert
      :color="minutesLeft <= 15 ? 'warning' : 'indigo'"
      variant="tonal"
      density="compact"
      rounded="0"
      class="demo-banner"
    >
      <div class="d-flex align-center flex-wrap ga-3">
        <v-icon size="small" :icon="isPatient ? 'mdi-account-heart' : 'mdi-stethoscope'" />
        <span class="text-body-2 font-weight-medium">
          Modo demostración — vista de {{ isPatient ? 'paciente' : 'médico' }}
        </span>
        <span class="text-caption">
          Puedes usar todo, incluida la IA. Nada se guarda: los datos de esta prueba se
          borran {{ minutesLeft > 0 ? `en ${minutesLeft} min` : 'en breve' }}.
        </span>

        <v-spacer />

        <v-btn
          size="small"
          variant="text"
          :prepend-icon="isPatient ? 'mdi-stethoscope' : 'mdi-account-heart'"
          :loading="switching"
          class="text-none"
          @click="switchView"
        >
          Ver como {{ isPatient ? 'médico' : 'mi paciente' }}
        </v-btn>

        <v-btn
          size="small"
          variant="flat"
          color="primary"
          prepend-icon="mdi-content-save-check"
          class="text-none"
          @click="leadDialog = true"
        >
          Quiero mi propia cuenta
        </v-btn>
      </div>
    </v-alert>

    <v-dialog v-model="leadDialog" max-width="480">
      <v-card>
        <v-card-title class="text-h6">Llévate esto a tu propia cuenta</v-card-title>
        <v-card-text>
          <p class="text-body-2 text-medium-emphasis mb-4">
            Déjanos tus datos y te contactamos para activar Exclie con tus pacientes reales.
            Lo que probaste aquí no se guarda.
          </p>
          <v-text-field
            v-model="leadForm.lead_name"
            label="Nombre"
            variant="outlined"
            density="compact"
            :error-messages="leadForm.errors.lead_name"
          />
          <v-text-field
            v-model="leadForm.lead_email"
            label="Correo"
            type="email"
            variant="outlined"
            density="compact"
            :error-messages="leadForm.errors.lead_email"
          />
          <v-text-field
            v-model="leadForm.lead_specialty"
            label="Especialidad (opcional)"
            variant="outlined"
            density="compact"
            hide-details
            :error-messages="leadForm.errors.lead_specialty"
          />
        </v-card-text>
        <v-card-actions>
          <v-spacer />
          <v-btn variant="text" class="text-none" @click="leadDialog = false">Cancelar</v-btn>
          <v-btn
            color="primary"
            variant="flat"
            class="text-none"
            :loading="leadForm.processing"
            @click="sendLead"
          >
            Enviar
          </v-btn>
        </v-card-actions>
      </v-card>
    </v-dialog>
  </div>
</template>

<style scoped>
.demo-banner {
  position: sticky;
  top: 0;
  z-index: 2000;
}
</style>
