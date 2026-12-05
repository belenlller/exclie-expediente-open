<template>
  <div class="d-flex ga-2 flex-wrap">
    <v-btn
      v-if="showPanel"
      color="primary"
      variant="flat"
      :prepend-icon="smAndUp ? 'mdi-chart-box' : undefined"
      :icon="!smAndUp ? 'mdi-chart-box' : undefined"
      :size="smAndUp ? 'default' : 'small'"
      @click="$emit('open-panel')"
    >
      <span v-if="smAndUp">Panel del Paciente</span>
    </v-btn>

    <v-btn
      v-if="showNewConsultation"
      variant="outlined"
      :prepend-icon="smAndUp ? 'mdi-plus' : undefined"
      :icon="!smAndUp ? 'mdi-plus' : undefined"
      :size="smAndUp ? 'default' : 'small'"
      @click="goToNewConsultation"
    >
      <span v-if="smAndUp">Nueva Consulta</span>
    </v-btn>

    <v-btn
      v-if="showUploadResult"
      variant="outlined"
      :prepend-icon="smAndUp ? 'mdi-upload' : undefined"
      :icon="!smAndUp ? 'mdi-upload' : undefined"
      :size="smAndUp ? 'default' : 'small'"
      @click="$emit('upload')"
    >
      <span v-if="smAndUp">Subir Resultado</span>
    </v-btn>
  </div>
</template>

<script setup>
import { useDisplay } from 'vuetify'
import { router } from '@inertiajs/vue3'

const props = defineProps({
  patientId: {
    type: [String, Number],
    required: true,
  },
  showPanel: {
    type: Boolean,
    default: true,
  },
  showNewConsultation: {
    type: Boolean,
    default: true,
  },
  showUploadResult: {
    type: Boolean,
    default: true,
  },
})

defineEmits(['open-panel', 'upload'])

const { smAndUp } = useDisplay()

const goToNewConsultation = () => {
  router.visit(route('v2.consultations.create', { patient: props.patientId }))
}
</script>
