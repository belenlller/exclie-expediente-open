<script setup>
/**
 * Ajustes → e.firma (Cumplimiento 2026). Se sube una sola vez (.cer, .key y contraseña para validarla); Exclie guarda
 * la llave cifrada y NUNCA la contraseña. Para firmar se desbloquea una vez por jornada.
 */
import { computed } from 'vue'
import { Head, Link, useForm } from '@inertiajs/vue3'
import LayoutV2 from '@/Layouts/LayoutV2.vue'

const props = defineProps({
  certificate: { type: Object, default: null },
  unlockedUntil: { type: String, default: null },
  missingProfile: { type: Array, default: () => [] },
  profileRfc: { type: String, default: null },
  unlockHours: { type: Number, default: 12 },
  consentVersion: { type: String, default: '' },
})

const upload = useForm({ cer: null, key: null, password: '', acepta_custodia: false })
const unlock = useForm({ password: '' })
const lock = useForm({})

const fmt = (iso) => iso ? new Date(iso + (iso.length === 10 ? 'T12:00:00' : '')).toLocaleDateString('es-MX', { day: '2-digit', month: 'short', year: 'numeric' }) : '—'
const unlockedLabel = computed(() => props.unlockedUntil
  ? new Date(props.unlockedUntil).toLocaleTimeString('es-MX', { hour: '2-digit', minute: '2-digit' })
  : null)

function submitUpload() {
  upload.post(route('v2.settings.efirma.store'), {
    forceFormData: true,
    onFinish: () => upload.reset('password'),
  })
}
function submitUnlock() {
  unlock.post(route('v2.settings.efirma.unlock'), { onFinish: () => unlock.reset('password') })
}
</script>

<template>
  <Head title="e.firma" />
  <LayoutV2>
    <v-container class="py-6" style="max-width: 880px">
      <div class="mb-6">
        <h1 class="text-h5 font-weight-bold mb-1">e.firma</h1>
        <p class="text-body-2 text-medium-emphasis mb-0">
          Firma tus recetas e impresos con tu Firma Electrónica Avanzada del SAT. Cada documento lleva folio, sello y un QR
          que la farmacia, el laboratorio o el hospital pueden verificar.
        </p>
      </div>

      <v-alert v-if="missingProfile.length" type="warning" variant="tonal" class="mb-4">
        Para firmar, la ley pide que tus documentos lleven: <strong>{{ missingProfile.join(', ') }}</strong>.
        <Link :href="route('v2.profile.edit')" class="font-weight-medium">Complétalos en tu perfil</Link>.
      </v-alert>

      <!-- Estado -->
      <v-card v-if="certificate" rounded="lg" variant="outlined" class="mb-4">
        <v-card-text>
          <div class="d-flex align-center flex-wrap ga-3 mb-3">
            <v-icon :color="certificate.usable ? 'success' : 'error'" size="28">{{ certificate.usable ? 'mdi-shield-check' : 'mdi-shield-alert' }}</v-icon>
            <div class="flex-grow-1">
              <div class="text-subtitle-1 font-weight-bold">{{ certificate.nombre || 'e.firma registrada' }}</div>
              <div class="text-body-2 text-medium-emphasis">RFC {{ certificate.rfc }} · vigente hasta {{ fmt(certificate.vigente_hasta) }}</div>
            </div>
            <v-chip v-if="certificate.estado === 'blocked'" color="warning" variant="tonal" size="small">Pausada: el SAT no confirma su vigencia</v-chip>
            <v-chip v-else-if="certificate.revocacion === 'good'" color="success" variant="tonal" size="small">Vigente en el SAT</v-chip>
            <v-chip v-else-if="certificate.revocacion === 'revoked'" color="error" variant="tonal" size="small">Revocada</v-chip>
            <v-chip v-else color="warning" variant="tonal" size="small">Revocación sin confirmar</v-chip>
          </div>
          <div class="text-caption text-medium-emphasis">Serie del certificado: {{ certificate.serie }}</div>
        </v-card-text>
        <v-divider />
        <v-card-text>
          <v-alert v-if="certificate.estado === 'blocked'" type="warning" variant="tonal" density="comfortable">
            Desde hace varios días el servicio de revocación del SAT (OCSP) no confirma que tu e.firma siga vigente, así que
            pausamos la firma por seguridad. Se reactiva sola en cuanto el SAT responda; no tienes que hacer nada.
          </v-alert>
          <div v-else-if="unlockedLabel" class="d-flex align-center flex-wrap ga-3">
            <v-icon color="success">mdi-lock-open-variant</v-icon>
            <div class="flex-grow-1 text-body-2">Desbloqueada en este navegador hasta las <strong>{{ unlockedLabel }}</strong>.</div>
            <v-btn variant="tonal" prepend-icon="mdi-lock" :loading="lock.processing" @click="lock.post(route('v2.settings.efirma.lock'))">Bloquear ahora</v-btn>
          </div>
          <form v-else class="d-flex flex-wrap align-start ga-3" @submit.prevent="submitUnlock">
            <v-text-field
              v-model="unlock.password"
              label="Contraseña de la e.firma"
              type="password"
              variant="outlined"
              density="compact"
              autocomplete="off"
              :error-messages="unlock.errors.password"
              :hint="`Queda desbloqueada ${unlockHours} horas en este navegador o hasta que cierres sesión.`"
              persistent-hint
              style="min-width: 260px; flex: 1 1 260px"
            />
            <v-btn type="submit" color="primary" variant="flat" prepend-icon="mdi-lock-open-variant" :loading="unlock.processing">Desbloquear</v-btn>
          </form>
        </v-card-text>
      </v-card>

      <!-- Subir / reemplazar -->
      <v-card rounded="lg" variant="outlined">
        <v-card-title class="text-subtitle-1 font-weight-bold">{{ certificate ? 'Reemplazar e.firma' : 'Sube tu e.firma (una sola vez)' }}</v-card-title>
        <v-card-text>
          <p class="text-body-2 text-medium-emphasis">
            Usa los archivos que te dio el SAT: el certificado (<strong>.cer</strong>) y la llave privada (<strong>.key</strong>).
            No uses el sello digital de facturación (CSD): no sirve para firmar documentos médicos.
            <template v-if="!profileRfc"> Antes captura tu RFC en tu perfil.</template>
          </p>
          <form @submit.prevent="submitUpload">
            <v-row dense>
              <v-col cols="12" sm="6">
                <v-file-input v-model="upload.cer" label="Certificado (.cer)" accept=".cer" variant="outlined" density="compact" prepend-icon="" prepend-inner-icon="mdi-certificate" :error-messages="upload.errors.cer" />
              </v-col>
              <v-col cols="12" sm="6">
                <v-file-input v-model="upload.key" label="Llave privada (.key)" accept=".key" variant="outlined" density="compact" prepend-icon="" prepend-inner-icon="mdi-key-variant" :error-messages="upload.errors.key" />
              </v-col>
              <v-col cols="12" sm="6">
                <v-text-field v-model="upload.password" label="Contraseña de la e.firma" type="password" variant="outlined" density="compact" autocomplete="off" :error-messages="upload.errors.password" hint="Solo para comprobar que la llave es tuya. No se guarda." persistent-hint />
              </v-col>
            </v-row>

            <v-alert type="info" variant="tonal" density="compact" class="my-4 text-body-2">
              <strong>Cómo cuidamos tu e.firma.</strong> Tu llave se guarda cifrada con una llave de Google Cloud KMS que solo
              el servidor de Exclie puede usar, y además sigue protegida con tu contraseña, que no guardamos. Exclie no puede
              firmar sin que tú la desbloquees y des clic en "Firmar". Cada desbloqueo y cada firma quedan en una bitácora y
              te avisamos por correo. Puedes reemplazarla o pedir que la eliminemos cuando quieras.
            </v-alert>

            <v-checkbox v-model="upload.acepta_custodia" color="primary" density="compact" :error-messages="upload.errors.acepta_custodia" hide-details="auto">
              <template #label>
                <span class="text-body-2">Autorizo a Exclie a custodiar mi e.firma en estos términos (versión {{ consentVersion }}) para firmar los documentos que yo emita.</span>
              </template>
            </v-checkbox>

            <div class="d-flex justify-end mt-4">
              <v-btn type="submit" color="primary" variant="flat" prepend-icon="mdi-shield-check" :loading="upload.processing" :disabled="!upload.cer || !upload.key || !upload.password || !upload.acepta_custodia">
                Validar y guardar
              </v-btn>
            </div>
          </form>
        </v-card-text>
      </v-card>
    </v-container>
  </LayoutV2>
</template>
