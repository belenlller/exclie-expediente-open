<script setup>
// Transcripción del Acompañante compartida POR EL PACIENTE vía enlace firmado.
// Página pública (sin login): la ve el especialista que recibió el enlace.
// Solo lectura; el enlace expira solo (7 días).
import { Head } from '@inertiajs/vue3'

defineProps({
  patientName: String,
  createdAt: String,
  messages: { type: Array, default: () => [] },
})

function fmt(dt) {
  if (!dt) return ''
  return new Date(dt.replace(' ', 'T') + (dt.includes('Z') || dt.includes('+') ? '' : 'Z'))
    .toLocaleString('es-MX', { dateStyle: 'medium', timeStyle: 'short' })
}
</script>

<template>
  <Head title="Conversación compartida" />
  <v-app>
    <v-main class="acompanante-shared-bg">
      <v-container max-width="760" class="py-8">
        <div class="text-center mb-6">
          <v-icon size="40" color="deep-purple" class="mb-2">mdi-hand-heart</v-icon>
          <h1 class="text-h6">Conversación de acompañamiento emocional</h1>
          <div class="text-body-2 text-medium-emphasis">
            Compartida por {{ patientName }} · iniciada el {{ fmt(createdAt) }}
          </div>
        </div>

        <v-alert type="info" variant="tonal" density="compact" class="mb-5 text-body-2">
          El paciente compartió voluntariamente esta conversación con su asistente digital de
          acompañamiento emocional (IA). <strong>No es una nota clínica ni un diagnóstico</strong>;
          es material de contexto para valoración profesional. Este enlace expira automáticamente.
        </v-alert>

        <v-card rounded="xl" elevation="0" border>
          <v-card-text>
            <div v-for="m in messages" :key="m.id" class="mb-4">
              <div class="text-caption text-medium-emphasis mb-1">
                <strong :class="m.role === 'user' ? 'text-deep-purple' : ''">
                  {{ m.role === 'user' ? 'PACIENTE' : 'ASISTENTE IA' }}
                </strong>
                · {{ fmt(m.created_at) }}
              </div>
              <v-sheet
                :color="m.role === 'user' ? 'deep-purple-lighten-5' : undefined"
                class="pa-3 rounded-lg shared-text"
                :border="m.role !== 'user'"
              >
                {{ m.content }}
              </v-sheet>
            </div>
            <div v-if="!messages.length" class="text-medium-emphasis text-body-2">
              Conversación sin mensajes.
            </div>
          </v-card-text>
        </v-card>

        <div class="text-caption text-medium-emphasis text-center mt-6">
          Exclie · Acompañamiento emocional asistido por IA — no sustituye atención profesional.
          <br>En crisis: Línea de la Vida 800 911 2000 · SAPTEL 55 5259 8121 · 911
        </div>
      </v-container>
    </v-main>
  </v-app>
</template>

<style scoped>
.acompanante-shared-bg {
  background: rgb(var(--v-theme-surface));
  min-height: 100vh;
}

.shared-text {
  white-space: pre-wrap;
  word-break: break-word;
  font-size: 14px;
}
</style>
