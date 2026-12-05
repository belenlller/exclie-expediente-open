<script setup>
/**
 * Informe del especialista de un estudio de bioseñales, redactado y firmado con e.firma por el médico (Cumplimiento
 * 2026, Fase 6). NO es una interpretación automática. Solo con abilities.signedDocuments.
 */
import { reactive, ref } from 'vue'
import SignDocumentButton from './SignDocumentButton.vue'
import IssuedDocumentsList from './IssuedDocumentsList.vue'

const props = defineProps({
  patientId: { type: [Number, String], required: true },
  studyId: { type: [Number, String], required: true },
  studyLabel: { type: String, default: 'Bioseñales' },
  defaultTechnique: { type: String, default: '' },
})

const open = ref(false)
const reloadKey = ref(0)
const errors = ref({})
const form = reactive({ tecnica: '', hallazgos: '', conclusion: '', recomendaciones: '' })

function start() {
  if (!form.tecnica) form.tecnica = props.defaultTechnique
  errors.value = {}
  open.value = true
}

function onIssued() {
  Object.assign(form, { tecnica: '', hallazgos: '', conclusion: '', recomendaciones: '' })
  reloadKey.value++
}

const payload = () => ({ ...form })
const err = (k) => errors.value[k]?.[0]
</script>

<template>
  <span class="d-inline-flex">
    <v-btn variant="tonal" color="primary" size="small" prepend-icon="mdi-file-sign" @click="start">Informe del especialista</v-btn>

    <v-dialog v-model="open" max-width="760" scrollable>
      <v-card rounded="lg">
        <v-card-title class="d-flex align-center ga-2">
          <v-icon color="primary">mdi-file-sign</v-icon>
          <span class="text-h6">Informe del especialista · {{ studyLabel }}</span>
          <v-spacer />
          <v-btn icon="mdi-close" variant="text" size="small" @click="open = false" />
        </v-card-title>
        <v-card-subtitle class="text-wrap">
          Tu interpretación del estudio. Se firma con tu e.firma y lleva QR; si hay un error, emite una versión nueva y la anterior queda cancelada.
        </v-card-subtitle>
        <v-card-text class="pt-4">
          <v-textarea v-model="form.tecnica" label="Técnica (opcional)" variant="outlined" rows="2" auto-grow :error-messages="err('tecnica')" />
          <v-textarea v-model="form.hallazgos" label="Hallazgos" variant="outlined" rows="6" auto-grow counter :error-messages="err('hallazgos')" />
          <v-textarea v-model="form.conclusion" label="Conclusión" variant="outlined" rows="3" auto-grow :error-messages="err('conclusion')" />
          <v-textarea v-model="form.recomendaciones" label="Recomendaciones (opcional)" variant="outlined" rows="2" auto-grow :error-messages="err('recomendaciones')" />

          <v-divider class="my-3" />
          <div class="text-subtitle-2 mb-1">Informes firmados de este estudio</div>
          <IssuedDocumentsList v-if="open" kind="biosenales" :source-id="studyId" :reload-key="reloadKey" empty-text="Este estudio aún no tiene informe firmado." />
        </v-card-text>
        <v-card-actions class="justify-end">
          <v-btn variant="text" @click="open = false">Cerrar</v-btn>
          <SignDocumentButton
            :url="route('issued-documents.biosignal', [patientId, studyId])"
            :payload="payload"
            :disabled="form.hallazgos.trim().length < 10 || form.conclusion.trim().length < 5"
            size="default"
            result-title="Informe de bioseñales firmado"
            @issued="onIssued"
            @failed="errors = $event"
          />
        </v-card-actions>
      </v-card>
    </v-dialog>
  </span>
</template>
