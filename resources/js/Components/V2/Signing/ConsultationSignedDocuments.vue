<script setup>
/**
 * Menú "Firmar documento" de la consulta (Cumplimiento 2026): orden de estudios, informe médico, referencia,
 * constancia y nota de consulta, más la lista de lo ya firmado. Solo con abilities.signedDocuments.
 */
import { ref } from 'vue'
import SignDocumentButton from './SignDocumentButton.vue'
import NarrativeDocumentDialog from './NarrativeDocumentDialog.vue'
import IssuedDocumentsList from './IssuedDocumentsList.vue'

const props = defineProps({
  consultation: { type: Object, required: true },
})

const orderSigner = ref(null)
const noteSigner = ref(null)
const narrativeOpen = ref(false)
const narrativeType = ref('informe')
const listOpen = ref(false)
const reloadKey = ref(0)

const hasOrders = () => (props.consultation.orders?.length || 0) + (props.consultation.study_orders?.length || 0) > 0

function openNarrative(type) {
  narrativeType.value = type
  narrativeOpen.value = true
}

function issued() {
  reloadKey.value++
}
</script>

<template>
  <span class="d-inline-flex align-center">
    <v-menu location="bottom end">
      <template #activator="{ props: menuProps }">
        <v-btn v-bind="menuProps" prepend-icon="mdi-file-sign" append-icon="mdi-menu-down" variant="tonal" color="primary" size="small">
          Firmar documento
        </v-btn>
      </template>
      <v-list density="compact" min-width="280">
        <v-list-subheader>Con tu e.firma y código QR</v-list-subheader>
        <v-list-item
          prepend-icon="mdi-flask-outline"
          title="Orden de estudios"
          :subtitle="hasOrders() ? 'Laboratorio e imagen de esta consulta' : 'La consulta no tiene estudios'"
          :disabled="!hasOrders()"
          @click="orderSigner?.issue()"
        />
        <v-list-item prepend-icon="mdi-file-document-edit-outline" title="Informe médico" @click="openNarrative('informe')" />
        <v-list-item prepend-icon="mdi-hospital-building" title="Referencia / contrarreferencia" @click="openNarrative('referencia')" />
        <v-list-item prepend-icon="mdi-certificate-outline" title="Constancia médica" @click="openNarrative('constancia')" />
        <v-list-item prepend-icon="mdi-notebook-check-outline" title="Nota de consulta" subtitle="Para el expediente; el paciente no la recibe" @click="noteSigner?.issue()" />
        <v-divider class="my-1" />
        <v-list-item prepend-icon="mdi-folder-check-outline" title="Ver documentos firmados" @click="listOpen = true" />
      </v-list>
    </v-menu>

    <SignDocumentButton ref="orderSigner" hide-activator :url="route('issued-documents.study-order', consultation.id)" result-title="Orden de estudios firmada" @issued="issued" />
    <SignDocumentButton ref="noteSigner" hide-activator :open-pdf="false" :url="route('issued-documents.consultation-note', consultation.id)" result-title="Nota de consulta firmada" @issued="issued" />
    <NarrativeDocumentDialog v-model="narrativeOpen" :consultation-id="consultation.id" :type="narrativeType" @issued="issued" />

    <v-dialog v-model="listOpen" max-width="640" scrollable>
      <v-card rounded="lg">
        <v-card-title class="text-h6">Documentos firmados de esta consulta</v-card-title>
        <v-card-text>
          <IssuedDocumentsList v-if="listOpen" kind="consulta" :source-id="consultation.id" :reload-key="reloadKey" />
        </v-card-text>
        <v-card-actions class="justify-end">
          <v-btn variant="flat" color="primary" @click="listOpen = false">Cerrar</v-btn>
        </v-card-actions>
      </v-card>
    </v-dialog>
  </span>
</template>
