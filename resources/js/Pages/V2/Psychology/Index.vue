<script setup>
import { Head, router } from '@inertiajs/vue3'
import LayoutV2 from '@/Layouts/LayoutV2.vue'
import EmptyState from '@/Components/V2/EmptyState.vue'

const props = defineProps({
  patient: { type: Object, required: true },
  notes: { type: Object, required: true },
})

function formatDate(dateString) {
  return new Date(dateString).toLocaleDateString('es-MX', {
    year: 'numeric', month: 'long', day: 'numeric', hour: '2-digit', minute: '2-digit',
  })
}

function patientName() {
  return `${props.patient.first_name} ${props.patient.last_name_paternal || props.patient.paternal_last_name || ''}`
}

function createNote() {
  router.visit(route('v2.psychology.notes.create', props.patient.id))
}

function viewNote(noteId) {
  router.visit(route('v2.psychology.notes.show', [props.patient.id, noteId]))
}
</script>

<template>
  <LayoutV2>
    <Head title="Psicología" />
    <template #title>Expediente Psicologico</template>

    <div class="d-flex justify-space-between align-center mb-6">
      <div>
        <h1 class="text-h5 font-weight-bold">Expediente Psicologico</h1>
        <p class="text-body-2 text-medium-emphasis mt-1">{{ patientName() }}</p>
      </div>
      <v-btn color="primary" variant="flat" prepend-icon="mdi-plus" @click="createNote">
        Nueva Nota
      </v-btn>
    </div>

    <v-card rounded="xl" elevation="0" border>
      <v-card-text class="pa-4">
        <EmptyState
          v-if="!notes.data?.length"
          icon="mdi-note-text-outline"
          title="No hay notas registradas"
          subtitle="Crea una nueva nota psicologica para este paciente"
        />

        <v-list v-else lines="three">
          <v-list-item
            v-for="note in notes.data"
            :key="note.id"
            class="rounded-lg mb-2"
            @click="viewNote(note.id)"
          >
            <template #prepend>
              <v-avatar color="primary" variant="tonal" size="40">
                <v-icon icon="mdi-note-text" />
              </v-avatar>
            </template>

            <v-list-item-title class="font-weight-medium">
              {{ formatDate(note.consultation_date) }}
            </v-list-item-title>

            <v-list-item-subtitle>
              Psic. {{ note.psychologist?.name }} {{ note.psychologist?.last_name_paternal }}
            </v-list-item-subtitle>

            <v-list-item-subtitle class="text-body-2 mt-1">
              <strong>Subjetivo:</strong> {{ note.subjective?.substring(0, 100) }}...
            </v-list-item-subtitle>

            <template #append>
              <v-chip
                :color="note.status === 'finalized' ? 'success' : 'warning'"
                size="small"
                variant="tonal"
              >
                {{ note.status === 'finalized' ? 'Finalizada' : 'Borrador' }}
              </v-chip>
            </template>
          </v-list-item>
        </v-list>
      </v-card-text>
    </v-card>
  </LayoutV2>
</template>
