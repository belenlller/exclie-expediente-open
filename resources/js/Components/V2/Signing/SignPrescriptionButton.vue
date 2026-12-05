<script setup>
/**
 * "Firmar receta": emite la receta de la consulta con la e.firma del médico (un documento por grupo COFEPRIS) y abre
 * el PDF con QR verificable. El desbloqueo por jornada lo resuelve SignDocumentButton.
 * Solo se muestra con abilities.signedDocuments (Cumplimiento 2026).
 */
import SignDocumentButton from './SignDocumentButton.vue'

defineProps({
  consultationId: { type: [Number, String], required: true },
})
</script>

<template>
  <SignDocumentButton
    :url="route('issued-documents.prescription', consultationId)"
    label="Firmar receta"
    result-title="Receta firmada"
  />
</template>
