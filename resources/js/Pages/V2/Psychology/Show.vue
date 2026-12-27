<script setup>
import { Head, router } from '@inertiajs/vue3'
import LayoutV2 from '@/Layouts/LayoutV2.vue'
import { useLocale } from '@/composables/useLocale'

const { tr } = useLocale()

const props = defineProps({
  note: { type: Object, required: true },
})

function formatDate(dateString) {
  return new Date(dateString).toLocaleDateString('es-MX', {
    year: 'numeric', month: 'long', day: 'numeric', hour: '2-digit', minute: '2-digit',
  })
}

function goBack() {
  router.visit(route('v2.psychology.notes.index', props.note.patient_id))
}

const soapSections = [
  { key: 'subjective', label: tr('S - Subjetivo'), icon: 'mdi-account-voice', color: 'primary' },
  { key: 'objective', label: tr('O - Objetivo'), icon: 'mdi-eye-outline', color: 'info' },
  { key: 'assessment', label: tr('A - Analisis'), icon: 'mdi-brain', color: 'warning' },
  { key: 'plan', label: tr('P - Plan'), icon: 'mdi-clipboard-list-outline', color: 'success' },
]
</script>

<template>
  <LayoutV2>
    <Head title="Sesión Psicológica" />
    <template #title>Nota Psicologica</template>

    <!-- Header -->
    <div class="d-flex justify-space-between align-center mb-6">
      <div>
        <h1 class="text-h5 font-weight-bold">Nota Psicologica</h1>
        <p class="text-body-2 text-medium-emphasis mt-1">
          {{ note.patient?.first_name }} {{ note.patient?.last_name_paternal || note.patient?.paternal_last_name }}
        </p>
      </div>
      <v-btn variant="outlined" prepend-icon="mdi-arrow-left" @click="goBack">Volver</v-btn>
    </div>

    <!-- Meta -->
    <v-card rounded="xl" elevation="0" border class="mb-4">
      <v-card-text class="pa-4">
        <v-row>
          <v-col cols="12" md="4">
            <div class="text-caption text-medium-emphasis">Fecha de Consulta</div>
            <div class="text-body-1 font-weight-medium">{{ formatDate(note.consultation_date) }}</div>
          </v-col>
          <v-col cols="12" md="4">
            <div class="text-caption text-medium-emphasis">Psicologo</div>
            <div class="text-body-1">{{ note.psychologist?.name }} {{ note.psychologist?.last_name_paternal }}</div>
          </v-col>
          <v-col cols="12" md="4">
            <div class="text-caption text-medium-emphasis" v-contexto:estatus>Estado</div>
            <v-chip
              :color="note.status === 'finalized' ? 'success' : 'warning'"
              size="small"
              variant="tonal"
            >
              {{ note.status === 'finalized' ? 'Finalizada' : 'Borrador' }}
            </v-chip>
          </v-col>
        </v-row>
      </v-card-text>
    </v-card>

    <!-- SOAP -->
    <div class="d-flex flex-column ga-4">
      <v-card
        v-for="section in soapSections"
        :key="section.key"
        rounded="xl"
        elevation="0"
        border
      >
        <v-card-title class="d-flex align-center ga-2 text-subtitle-1">
          <v-icon :icon="section.icon" :color="section.color" size="20" />
          {{ section.label }}
        </v-card-title>
        <v-card-text>
          <p class="text-body-1" style="white-space: pre-line">{{ note[section.key] || '—' }}</p>
        </v-card-text>
      </v-card>
    </div>
  </LayoutV2>
</template>
