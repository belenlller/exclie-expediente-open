<script setup>
/**
 * Botón genérico "Firmar y emitir" con e.firma (Cumplimiento 2026). Hace POST a `url` con `payload`; si la firma está
 * bloqueada (423) pide la contraseña de la e.firma una vez por jornada y reintenta. Abre el/los PDF con QR.
 * Con `hideActivator` no pinta botón: el padre llama a `issue()` (p. ej. desde un menú).
 * Solo se usa con abilities.signedDocuments.
 */
import { ref } from 'vue'
import axios from 'axios'
import { Link } from '@inertiajs/vue3'
import { useLocale } from '@/composables/useLocale'

const { tr } = useLocale()

const props = defineProps({
  url: { type: String, required: true },
  payload: { type: [Object, Function], default: () => ({}) },
  label: { type: String, default: 'Firmar y emitir' },
  icon: { type: String, default: 'mdi-draw-pen' },
  color: { type: String, default: 'primary' },
  variant: { type: String, default: 'flat' },
  size: { type: String, default: 'small' },
  disabled: { type: Boolean, default: false },
  hideActivator: { type: Boolean, default: false },
  resultTitle: { type: String, default: 'Documento firmado' },
  openPdf: { type: Boolean, default: true },
})

const emit = defineEmits(['issued', 'failed'])

const loading = ref(false)
const unlockDialog = ref(false)
const password = ref('')
const unlockError = ref('')
const unlocking = ref(false)
const resultDialog = ref(false)
const documents = ref([])
const error = ref('')
const needsCertificate = ref(false)

function firstError(e, fallback) {
  const errors = e.response?.data?.errors
  return errors ? Object.values(errors).flat()[0] : (e.response?.data?.message || fallback)
}

async function issue() {
  loading.value = true
  error.value = ''
  needsCertificate.value = false
  try {
    const body = typeof props.payload === 'function' ? props.payload() : props.payload
    const { data } = await axios.post(props.url, body, { headers: { Accept: 'application/json' } })
    documents.value = data.documents
    resultDialog.value = true
    if (props.openPdf) data.documents.forEach((d) => window.open(d.pdf_url, '_blank', 'noopener'))
    emit('issued', data.documents)
  } catch (e) {
    if (e.response?.status === 423) {
      unlockDialog.value = true
    } else {
      error.value = firstError(e, tr('No se pudo firmar el documento.'))
      needsCertificate.value = /Primero sube tu e\.firma/.test(error.value)
      emit('failed', e.response?.data?.errors || {})
    }
  } finally {
    loading.value = false
  }
}

async function unlockAndIssue() {
  unlocking.value = true
  unlockError.value = ''
  try {
    await axios.post(route('v2.settings.efirma.unlock'), { password: password.value }, { headers: { Accept: 'application/json' } })
    unlockDialog.value = false
    password.value = ''
    await issue()
  } catch (e) {
    unlockError.value = firstError(e, tr('No se pudo desbloquear la firma.'))
    if (/Primero sube tu e\.firma/.test(unlockError.value)) {
      unlockDialog.value = false
      needsCertificate.value = true
      error.value = unlockError.value
    }
  } finally {
    unlocking.value = false
  }
}

defineExpose({ issue, loading })
</script>

<template>
  <span class="d-inline-flex align-center">
    <v-btn
      v-if="!hideActivator"
      :prepend-icon="icon"
      :variant="variant"
      :color="color"
      :size="size"
      :loading="loading"
      :disabled="disabled"
      @click="issue"
    >{{ tr(label) }}</v-btn>

    <v-snackbar :model-value="!!error" color="error" timeout="8000" @update:model-value="error = ''">
      {{ error }}
      <template v-if="needsCertificate" #actions>
        <Link :href="route('v2.settings.efirma')" class="text-white font-weight-bold">Configurar e.firma</Link>
      </template>
    </v-snackbar>

    <v-dialog v-model="unlockDialog" max-width="420">
      <v-card rounded="lg">
        <v-card-title class="text-h6">Desbloquear tu e.firma</v-card-title>
        <v-card-text>
          <p class="text-body-2 text-medium-emphasis mb-4">
            Escribe la contraseña de tu e.firma del SAT. Quedará desbloqueada en este navegador durante la jornada;
            cada documento se firma solo cuando tú das clic.
          </p>
          <v-text-field
            v-model="password"
            label="Contraseña de la e.firma"
            type="password"
            variant="outlined"
            autocomplete="off"
            autofocus
            :error-messages="unlockError"
            @keyup.enter="unlockAndIssue"
          />
        </v-card-text>
        <v-card-actions class="justify-end">
          <v-btn variant="text" @click="unlockDialog = false">Cancelar</v-btn>
          <v-btn color="primary" variant="flat" :loading="unlocking" :disabled="!password" @click="unlockAndIssue">Desbloquear y firmar</v-btn>
        </v-card-actions>
      </v-card>
    </v-dialog>

    <v-dialog v-model="resultDialog" max-width="480">
      <v-card rounded="lg">
        <v-card-title class="text-h6">{{ tr(resultTitle) }}</v-card-title>
        <v-card-text>
          <p class="text-body-2 mb-3">Se abrió el PDF con el código QR. Quien lo reciba puede verificarlo escaneándolo.</p>
          <v-list density="compact">
            <v-list-item v-for="d in documents" :key="d.uuid" :title="d.folio" :subtitle="d.label" prepend-icon="mdi-file-certificate-outline">
              <template #append>
                <v-btn :href="d.pdf_url" target="_blank" variant="text" size="small">PDF</v-btn>
                <v-btn :href="d.verify_url" target="_blank" variant="text" size="small">Verificar</v-btn>
              </template>
            </v-list-item>
          </v-list>
        </v-card-text>
        <v-card-actions class="justify-end">
          <v-btn color="primary" variant="flat" @click="resultDialog = false">Listo</v-btn>
        </v-card-actions>
      </v-card>
    </v-dialog>
  </span>
</template>
