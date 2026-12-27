<script setup lang="ts">
import { ref, computed, onUnmounted, shallowRef } from 'vue';
import { router } from '@inertiajs/vue3';
import LayoutV2 from '@/Layouts/LayoutV2.vue';
import { useLocale } from '@/composables/useLocale';

const { tr } = useLocale();

interface Allergy { id: number; substance: string | null; reaction: string | null; severity: string | null; }
interface Antecedent { id: number; type: string | null; description: string | null; }
interface Patient {
  id: number;
  full_name: string;
  age: number;
  sex: string | null;
  blood_type: string | null;
  allergies: Allergy[];
  antecedents: Antecedent[];
}
interface Consultation {
  id: number;
  reason: string | null;
  consulted_at: string | null;
  visit_kind: string | null;
  specialty_code: string | null;
  has_existing_soap: boolean;
  patient: Patient;
}
interface RecentConsultation {
  id: number;
  consulted_at: string | null;
  reason: string | null;
  assessment: string | null;
  specialty_code: string | null;
}

interface Props {
  session: { id: number; session_uuid: string; consultation_id: number };
  consultation: Consultation;
  recentConsultations: RecentConsultation[];
  doctor: { specialty: string };
  microserviceUrl: string;
}

const props = defineProps<Props>();

const MAX_DURATION = 600;

const isRecording = ref(false);
const isStarting = ref(false);
const isPaused = ref(false);
const elapsedSeconds = ref(0);

const mediaRecorder = shallowRef<MediaRecorder | null>(null);
const audioChunks = ref<Blob[]>([]);
const audioStream = shallowRef<MediaStream | null>(null);
const timerInterval = shallowRef<number | null>(null);

const SpeechRecognitionClass: any = (window as any).SpeechRecognition || (window as any).webkitSpeechRecognition;
const speechSupported = !!SpeechRecognitionClass;
const speechRecognizer = shallowRef<any | null>(null);
const liveTranscript = ref('');
const interimTranscript = ref('');

const isProcessing = ref(false);
const processingError = ref<string | null>(null);
const aiTranscription = ref<string | null>(null);
const documents = ref<Record<string, any> | null>(null);
const aiAlerts = ref<Array<{ severity: string; message: string }>>([]);
const isApplied = ref(false);

const activeTab = ref<string>('soap');

const elapsedFormatted = computed(() => {
  const m = Math.floor(elapsedSeconds.value / 60);
  const s = elapsedSeconds.value % 60;
  return `${m}:${s.toString().padStart(2, '0')}`;
});
const maxFormatted = computed(() => `${Math.floor(MAX_DURATION / 60)}:00`);
const progressPct = computed(() => (elapsedSeconds.value / MAX_DURATION) * 100);

const hasResult = computed(() => documents.value !== null);

const VITAL_LABELS: Record<string, { label: string; unit: string }> = {
  weight_kg: { label: tr('Peso'), unit: 'kg' },
  height_m: { label: tr('Talla'), unit: 'm' },
  temperature_c: { label: tr('Temperatura'), unit: '°C' },
  bp_systolic: { label: tr('T.A. Sistólica'), unit: 'mmHg' },
  bp_diastolic: { label: tr('T.A. Diastólica'), unit: 'mmHg' },
  pulse: { label: tr('Frec. Cardiaca'), unit: tr('lpm') },
  respiratory_rate: { label: tr('Frec. Respiratoria'), unit: tr('rpm') },
  oxygen_saturation: { label: tr('SatO₂'), unit: '%' },
  glucose_mg_dl: { label: tr('Glucosa'), unit: 'mg/dL' },
};

const dictatedVitals = computed(() => {
  const vitals = documents.value?.vital_signs;
  if (!vitals) return [];
  return Object.entries(VITAL_LABELS)
    .filter(([key]) => vitals[key] !== null && vitals[key] !== undefined && vitals[key] !== '')
    .map(([key, meta]) => ({ key, label: meta.label, unit: meta.unit, value: vitals[key] }));
});

const patientChips = computed(() => {
  const p = props.consultation.patient;
  const chips: Array<{ text: string; color?: string; icon?: string }> = [];
  chips.push({ text: tr`${p.age} años`, icon: 'mdi-cake-variant' });
  if (p.sex) chips.push({ text: p.sex === 'M' ? tr('Masculino') : p.sex === 'F' ? tr('Femenino') : p.sex, icon: 'mdi-gender-male-female' });
  if (p.blood_type) chips.push({ text: p.blood_type, color: 'error', icon: 'mdi-water' });
  return chips;
});

const sexLabel = computed(() => {
  const s = props.consultation.patient.sex;
  return s === 'M' ? tr('Masculino') : s === 'F' ? tr('Femenino') : (s ?? '—');
});

function formatDate(iso: string | null): string {
  if (!iso) return '—';
  try {
    return new Date(iso).toLocaleDateString('es-MX', { day: '2-digit', month: 'short', year: 'numeric' });
  } catch {
    return iso;
  }
}

async function startRecording() {
  if (isStarting.value || isRecording.value) return;
  processingError.value = null;
  documents.value = null;
  aiTranscription.value = null;
  liveTranscript.value = '';
  interimTranscript.value = '';
  isApplied.value = false;

  // El permiso de dictar se comprueba antes de abrir el micrófono: quien no puede dictar se entera antes de hablar, no
  // después de diez minutos de grabación.
  isStarting.value = true;
  try {
    await getInternalJwt();
  } catch (e) {
    processingError.value = e instanceof Error ? e.message : 'No se pudo autorizar el dictado.';
    isStarting.value = false;
    return;
  }

  try {
    audioStream.value = await navigator.mediaDevices.getUserMedia({ audio: true });

    mediaRecorder.value = new MediaRecorder(audioStream.value, { mimeType: 'audio/webm;codecs=opus' });
    audioChunks.value = [];
    mediaRecorder.value.ondataavailable = (e) => {
      if (e.data.size > 0) audioChunks.value.push(e.data);
    };
    mediaRecorder.value.onstop = () => {
      const blob = new Blob(audioChunks.value, { type: 'audio/webm' });
      sendForProcessing(blob);
    };
    mediaRecorder.value.start();

    if (speechSupported) {
      const rec = new SpeechRecognitionClass();
      rec.lang = 'es-MX';
      rec.continuous = true;
      rec.interimResults = true;
      rec.onresult = (event: any) => {
        let interim = '';
        for (let i = event.resultIndex; i < event.results.length; i++) {
          const r = event.results[i];
          if (r.isFinal) {
            liveTranscript.value = (liveTranscript.value + ' ' + r[0].transcript).trim() + ' ';
          } else {
            interim += r[0].transcript;
          }
        }
        interimTranscript.value = interim;
      };
      rec.onerror = (e: any) => {
        console.warn('SpeechRecognition error:', e.error);
      };
      rec.onend = () => {
        if (isRecording.value && !isPaused.value) {
          try { rec.start(); } catch { /* race con stop manual */ }
        }
      };
      speechRecognizer.value = rec;
      try { rec.start(); } catch { /* nothing */ }
    }

    isRecording.value = true;
    isPaused.value = false;
    elapsedSeconds.value = 0;

    timerInterval.value = window.setInterval(() => {
      if (!isPaused.value) {
        elapsedSeconds.value++;
        if (elapsedSeconds.value >= MAX_DURATION) stopRecording();
      }
    }, 1000);
  } catch (e) {
    processingError.value = 'No se pudo iniciar la grabación. Revisa los permisos del micrófono.';
    console.error(e);
  } finally {
    isStarting.value = false;
  }
}

function pauseRecording() {
  if (mediaRecorder.value?.state === 'recording') {
    mediaRecorder.value.pause();
    isPaused.value = true;
    try { speechRecognizer.value?.stop(); } catch { /* ok */ }
  }
}

function resumeRecording() {
  if (mediaRecorder.value?.state === 'paused') {
    mediaRecorder.value.resume();
    isPaused.value = false;
    if (speechSupported && speechRecognizer.value) {
      try { speechRecognizer.value.start(); } catch { /* ok */ }
    }
  }
}

function stopRecording() {
  if (mediaRecorder.value && mediaRecorder.value.state !== 'inactive') {
    mediaRecorder.value.stop();
  }
  isRecording.value = false;
  isPaused.value = false;
  if (timerInterval.value) { clearInterval(timerInterval.value); timerInterval.value = null; }
  if (audioStream.value) { audioStream.value.getTracks().forEach((t) => t.stop()); audioStream.value = null; }
  if (speechRecognizer.value) {
    try { speechRecognizer.value.stop(); } catch { /* ok */ }
    speechRecognizer.value = null;
  }
}

async function sendForProcessing(blob: Blob) {
  isProcessing.value = true;
  processingError.value = null;
  try {
    const formData = new FormData();
    formData.append('audio', blob, 'dictation.webm');
    formData.append('patient_id', String(props.consultation.patient.id));
    formData.append('consultation_id', String(props.consultation.id));
    formData.append('doctor_specialty', props.doctor.specialty || 'general');
    if (liveTranscript.value.trim()) {
      formData.append('client_transcript', liveTranscript.value.trim());
    }

    const token = await getInternalJwt();
    const response = await fetch(`${props.microserviceUrl}/api/voice/dictation/process`, {
      method: 'POST',
      headers: { Authorization: `Bearer ${token}` },
      body: formData,
    });

    if (!response.ok) {
      const err = await response.json().catch(() => ({}));
      throw new Error(err.detail || `Error ${response.status} procesando dictado`);
    }
    const result = await response.json();
    aiTranscription.value = result.transcription ?? null;
    documents.value = result.documents ?? null;
    aiAlerts.value = result.documents?.alerts ?? [];
    isApplied.value = true;
  } catch (e) {
    const message = e instanceof Error ? e.message : 'Error desconocido procesando el dictado';
    processingError.value = message;
  } finally {
    isProcessing.value = false;
  }
}

// El token del servicio de voz lo da el EMR solo al personal clínico (VoiceTokenController). Sin token válido se lanza un
// error con un mensaje claro y no se graba ni se envía nada: antes un 403 terminaba en `Authorization: Bearer undefined`.
async function getInternalJwt(): Promise<string> {
  const csrfToken = document.querySelector('meta[name=csrf-token]')?.getAttribute('content') ?? '';
  let response: Response;
  try {
    // Accept JSON: sin sesión el servidor responde 401 en vez de mandar a la página de login.
    response = await fetch('/api/voice/internal-token', {
      headers: { 'X-CSRF-TOKEN': csrfToken, Accept: 'application/json' },
    });
  } catch {
    throw new Error('No hay conexión con Exclie para autorizar el dictado. Revisa tu internet e intenta de nuevo.');
  }

  const data: any = await response.json().catch(() => null);
  if (response.ok && typeof data?.token === 'string' && data.token !== '') {
    return data.token;
  }
  if (response.status === 401) {
    throw new Error('Tu sesión expiró. Vuelve a iniciar sesión para dictar.');
  }
  if (response.status === 403) {
    // Sin mensaje propio es el del dictado (solo personal clínico); otros 403 (cuenta demo) traen el suyo.
    throw new Error(data?.message || 'Tu cuenta no puede usar el dictado: es solo para el personal clínico del consultorio.');
  }
  if (response.status === 428 && data?.message) {
    throw new Error(data.message);
  }
  throw new Error('No se pudo autorizar el dictado. Intenta de nuevo en unos minutos.');
}

function discardAndClose() {
  if (!confirm('¿Descartar este dictado? Volverás a la consulta sin aplicar cambios.')) return;
  router.visit(route('v2.consultations.show', { consultation: props.consultation.id }));
}

function goToConsultation() {
  router.visit(route('v2.consultations.edit', { consultation: props.consultation.id }));
}

function newDictation() {
  documents.value = null;
  aiTranscription.value = null;
  liveTranscript.value = '';
  interimTranscript.value = '';
  isApplied.value = false;
  processingError.value = null;
  elapsedSeconds.value = 0;
}

onUnmounted(() => {
  if (timerInterval.value) clearInterval(timerInterval.value);
  if (audioStream.value) audioStream.value.getTracks().forEach((t) => t.stop());
  if (speechRecognizer.value) { try { speechRecognizer.value.stop(); } catch { /* ok */ } }
});
</script>

<template>
  <LayoutV2>
    <v-container fluid class="pa-4 pa-md-6">
      <!-- HEADER -->
      <div class="d-flex align-center flex-wrap ga-3 mb-5">
        <v-avatar color="primary" size="56" class="text-h6">
          {{ (consultation.patient.full_name || '?').split(' ').slice(0, 2).map(p => p.charAt(0)).join('') }}
        </v-avatar>
        <div class="flex-grow-1">
          <div class="d-flex align-center ga-2 flex-wrap">
            <h1 class="text-h5 font-weight-bold mb-0">{{ consultation.patient.full_name }}</h1>
            <v-chip
              v-for="(c, idx) in patientChips"
              :key="idx"
              size="small"
              variant="tonal"
              :color="c.color"
            >
              <v-icon v-if="c.icon" start size="14">{{ c.icon }}</v-icon>
              {{ c.text }}
            </v-chip>
          </div>
          <p class="text-body-2 text-medium-emphasis mb-0 mt-1">
            <v-icon size="14" class="mr-1">mdi-stethoscope</v-icon>
            Dictado inteligente · {{ doctor.specialty || 'General' }}
            <span v-if="consultation.reason"> · {{ consultation.reason }}</span>
          </p>
        </div>
        <v-btn variant="text" color="grey" prepend-icon="mdi-close" @click="discardAndClose">
          Cerrar
        </v-btn>
      </div>

      <v-alert
        v-if="!speechSupported"
        type="warning"
        density="compact"
        variant="tonal"
        class="mb-4"
        icon="mdi-microphone-off"
      >
        Tu navegador no soporta transcripción en vivo. Funciona mejor en Chrome o Edge. La grabación y procesamiento con IA seguirán funcionando.
      </v-alert>

      <v-alert
        v-if="consultation.has_existing_soap"
        type="info"
        density="compact"
        variant="tonal"
        class="mb-4"
        icon="mdi-information"
      >
        Esta consulta ya tiene notas. El dictado <strong>no sobrescribirá</strong> lo que ya escribiste — solo rellenará los campos vacíos.
      </v-alert>

      <v-row>
        <!-- COLUMNA IZQUIERDA: CONTEXTO -->
        <v-col cols="12" md="4" lg="3">
          <v-card variant="outlined" rounded="lg" class="mb-3">
            <v-card-text>
              <p class="text-overline mb-2">Datos del paciente</p>
              <div class="d-flex flex-column ga-1 text-body-2">
                <div><span class="text-medium-emphasis">Sexo:</span> {{ sexLabel }}</div>
                <div><span class="text-medium-emphasis">Edad:</span> {{ consultation.patient.age }} años</div>
                <div v-if="consultation.patient.blood_type">
                  <span class="text-medium-emphasis">Tipo de sangre:</span>
                  <v-chip size="x-small" color="error" variant="tonal" class="ml-1">{{ consultation.patient.blood_type }}</v-chip>
                </div>
              </div>
            </v-card-text>
          </v-card>

          <v-card
            v-if="consultation.patient.allergies.length"
            variant="tonal"
            color="error"
            rounded="lg"
            class="mb-3"
          >
            <v-card-text>
              <div class="d-flex align-center ga-2 mb-2">
                <v-icon icon="mdi-alert" />
                <span class="text-overline">Alergias</span>
              </div>
              <div class="d-flex flex-column ga-2">
                <div
                  v-for="a in consultation.patient.allergies"
                  :key="a.id"
                  class="text-body-2"
                >
                  <strong>{{ a.substance || 'Alergia' }}</strong>
                  <div v-if="a.reaction" class="text-caption">→ {{ a.reaction }}</div>
                </div>
              </div>
            </v-card-text>
          </v-card>

          <v-card
            v-if="consultation.patient.antecedents.length"
            variant="outlined"
            rounded="lg"
            class="mb-3"
          >
            <v-card-text>
              <p class="text-overline mb-2">Antecedentes</p>
              <div class="d-flex flex-column ga-1">
                <div v-for="a in consultation.patient.antecedents" :key="a.id" class="text-body-2">
                  <span v-if="a.type" class="text-medium-emphasis">{{ a.type }}:</span>
                  {{ a.description || '—' }}
                </div>
              </div>
            </v-card-text>
          </v-card>

          <v-card
            v-if="recentConsultations.length"
            variant="outlined"
            rounded="lg"
            class="mb-3"
          >
            <v-card-text>
              <p class="text-overline mb-2">Consultas previas</p>
              <div class="d-flex flex-column ga-2">
                <div v-for="c in recentConsultations" :key="c.id" class="text-body-2">
                  <div class="font-weight-medium">{{ formatDate(c.consulted_at) }}</div>
                  <div v-if="c.reason" class="text-caption">{{ c.reason }}</div>
                  <div v-if="c.assessment" class="text-caption text-medium-emphasis">{{ c.assessment }}</div>
                </div>
              </div>
            </v-card-text>
          </v-card>

          <v-card variant="tonal" color="primary" rounded="lg">
            <v-card-text>
              <p class="text-overline mb-2">
                <v-icon size="14" class="mr-1">mdi-lightbulb</v-icon>
                Cómo dictar mejor
              </p>
              <ul class="text-caption" style="padding-left: 1rem;">
                <li>Habla natural, como con un colega.</li>
                <li>Menciona signos vitales si los tomaste.</li>
                <li>Di "diagnóstico:" antes de cada Dx.</li>
                <li>Di "receta:" antes de cada medicamento.</li>
                <li>Di "indicaciones:" para el plan al paciente.</li>
              </ul>
            </v-card-text>
          </v-card>
        </v-col>

        <!-- COLUMNA DERECHA: GRABACIÓN + RESULTADO -->
        <v-col cols="12" md="8" lg="9">
          <!-- ZONA DE GRABACIÓN -->
          <v-card variant="outlined" rounded="lg" class="mb-4">
            <v-card-text class="pa-5">
              <div class="d-flex align-center justify-space-between flex-wrap ga-3 mb-4">
                <div class="d-flex align-center ga-3">
                  <div class="recorder-status">
                    <div v-if="isRecording && !isPaused" class="wave-animation">
                      <div v-for="i in 5" :key="i" class="wave-bar"></div>
                    </div>
                    <v-icon v-else-if="isRecording && isPaused" icon="mdi-pause" size="40" color="warning" />
                    <v-icon v-else-if="isProcessing" />
                    <v-icon v-else-if="hasResult" icon="mdi-check-circle" size="40" color="success" />
                    <v-icon v-else icon="mdi-microphone" size="40" color="grey" />
                  </div>
                  <div>
                    <div class="d-flex align-baseline ga-1">
                      <span class="text-h4 font-weight-bold" :class="isRecording && !isPaused ? 'text-error' : 'text-primary'">
                        {{ elapsedFormatted }}
                      </span>
                      <span class="text-body-2 text-medium-emphasis">/ {{ maxFormatted }}</span>
                    </div>
                    <div class="text-caption text-medium-emphasis">
                      <span v-if="isRecording && !isPaused">Escuchando…</span>
                      <span v-else-if="isRecording && isPaused">Pausado</span>
                      <span v-else-if="isProcessing">Procesando con IA…</span>
                      <span v-else-if="hasResult">Dictado aplicado</span>
                      <span v-else>Listo para grabar</span>
                    </div>
                  </div>
                </div>

                <div class="d-flex align-center ga-2">
                  <v-btn
                    v-if="!isRecording && !isProcessing"
                    color="error"
                    size="large"
                    prepend-icon="mdi-record-circle"
                    :loading="isStarting"
                    @click="startRecording"
                  >
                    {{ hasResult ? 'Volver a dictar' : 'Iniciar dictado' }}
                  </v-btn>
                  <v-btn
                    v-if="isRecording && !isPaused"
                    color="warning"
                    icon="mdi-pause"
                    variant="tonal"
                    size="large"
                    @click="pauseRecording"
                  />
                  <v-btn
                    v-if="isRecording && isPaused"
                    color="success"
                    icon="mdi-play"
                    variant="tonal"
                    size="large"
                    @click="resumeRecording"
                  />
                  <v-btn
                    v-if="isRecording"
                    color="grey-darken-2"
                    prepend-icon="mdi-stop"
                    size="large"
                    @click="stopRecording"
                  >
                    Detener
                  </v-btn>
                </div>
              </div>

              <v-progress-linear
                v-if="isRecording || elapsedSeconds > 0"
                :model-value="progressPct"
                :color="isRecording && !isPaused ? 'error' : 'grey'"
                height="6"
                rounded
                class="mb-3"
              />

              <!-- TRANSCRIPCIÓN EN VIVO -->
              <div
                v-if="isRecording || liveTranscript || interimTranscript"
                class="live-transcript"
              >
                <p class="text-overline text-medium-emphasis mb-2">
                  <v-icon size="14" class="mr-1">mdi-text-recognition</v-icon>
                  Transcripción en vivo
                </p>
                <div class="transcript-box" :class="{ 'is-recording': isRecording && !isPaused }">
                  <span v-if="!liveTranscript && !interimTranscript" class="text-medium-emphasis text-body-2">
                    Empieza a hablar — el texto aparecerá aquí en tiempo real…
                  </span>
                  <span class="text-body-1">{{ liveTranscript }}</span>
                  <span class="text-body-1 text-medium-emphasis interim">{{ interimTranscript }}</span>
                </div>
              </div>
            </v-card-text>
          </v-card>

          <!-- PROCESANDO -->
          <v-card v-if="isProcessing" variant="tonal" color="primary" rounded="lg" class="mb-4">
            <v-card-text class="text-center pa-6">
              <v-progress-circular indeterminate color="primary" size="48" />
              <p class="mt-3 text-h6">Generando documentación clínica con IA…</p>
              <p class="text-body-2 text-medium-emphasis">SOAP, recetas, estudios y alertas. Esto toma 20-60 segundos.</p>
            </v-card-text>
          </v-card>

          <!-- ERROR -->
          <v-alert v-if="processingError" type="error" class="mb-4" closable @click:close="processingError = null">
            {{ processingError }}
          </v-alert>

          <!-- RESULTADO -->
          <v-card v-if="hasResult" variant="outlined" rounded="lg" class="mb-4">
            <v-card-text>
              <div class="d-flex align-center justify-space-between flex-wrap ga-2 mb-3">
                <div class="d-flex align-center ga-2">
                  <v-icon icon="mdi-check-decagram" color="success" />
                  <span class="text-h6">Documentación generada</span>
                </div>
                <v-chip size="small" color="success" variant="tonal" prepend-icon="mdi-shield-check">
                  Aplicado a la consulta
                </v-chip>
              </div>

              <!-- ALERTS críticas arriba -->
              <v-alert
                v-for="(alert, idx) in aiAlerts"
                :key="`alert-${idx}`"
                :type="alert.severity === 'critical' ? 'error' : alert.severity === 'warning' ? 'warning' : 'info'"
                density="comfortable"
                variant="tonal"
                class="mb-3"
              >
                {{ alert.message }}
              </v-alert>

              <v-tabs v-model="activeTab" color="primary">
                <v-tab v-if="documents?.soap_note" value="soap">
                  <v-icon start>mdi-file-document-outline</v-icon>
                  Nota SOAP
                </v-tab>
                <v-tab v-if="documents?.diagnoses?.length" value="diagnoses">
                  <v-icon start>mdi-stethoscope</v-icon>
                  Diagnósticos ({{ documents.diagnoses.length }})
                </v-tab>
                <v-tab v-if="dictatedVitals.length" value="vitals">
                  <v-icon start>mdi-heart-pulse</v-icon>
                  Signos Vitales ({{ dictatedVitals.length }})
                </v-tab>
                <v-tab v-if="documents?.prescriptions?.length" value="rx">
                  <v-icon start>mdi-pill</v-icon>
                  Receta ({{ documents.prescriptions.length }})
                </v-tab>
                <v-tab v-if="documents?.study_requests?.length" value="studies">
                  <v-icon start>mdi-flask-outline</v-icon>
                  Estudios ({{ documents.study_requests.length }})
                </v-tab>
                <v-tab v-if="documents?.patient_indications" value="indications">
                  <v-icon start>mdi-clipboard-text-outline</v-icon>
                  Indicaciones
                </v-tab>
                <v-tab v-if="aiTranscription" value="transcript">
                  <v-icon start>mdi-text</v-icon>
                  Transcripción
                </v-tab>
              </v-tabs>

              <v-window v-model="activeTab" class="mt-3">
                <v-window-item value="soap">
                  <div class="d-flex flex-column ga-2">
                    <v-card v-if="documents?.soap_note?.subjective" variant="tonal" color="primary" rounded="lg">
                      <v-card-text>
                        <p class="text-overline mb-1">Subjetivo</p>
                        <p class="text-body-1" style="white-space: pre-wrap">{{ documents.soap_note.subjective }}</p>
                      </v-card-text>
                    </v-card>
                    <v-card v-if="documents?.soap_note?.objective" variant="tonal" color="info" rounded="lg">
                      <v-card-text>
                        <p class="text-overline mb-1" v-contexto:soap>Objetivo</p>
                        <p class="text-body-1" style="white-space: pre-wrap">{{ documents.soap_note.objective }}</p>
                      </v-card-text>
                    </v-card>
                    <v-card v-if="documents?.soap_note?.assessment" variant="tonal" color="warning" rounded="lg">
                      <v-card-text>
                        <p class="text-overline mb-1">Análisis</p>
                        <p class="text-body-1" style="white-space: pre-wrap">{{ documents.soap_note.assessment }}</p>
                      </v-card-text>
                    </v-card>
                    <v-card v-if="documents?.soap_note?.plan" variant="tonal" color="success" rounded="lg">
                      <v-card-text>
                        <p class="text-overline mb-1">Plan</p>
                        <p class="text-body-1" style="white-space: pre-wrap">{{ documents.soap_note.plan }}</p>
                      </v-card-text>
                    </v-card>
                  </div>
                </v-window-item>

                <v-window-item value="diagnoses">
                  <v-list lines="two" class="pa-0">
                    <v-list-item
                      v-for="(diag, idx) in documents?.diagnoses || []"
                      :key="`diag-${idx}`"
                      class="px-0 mb-2"
                      rounded="lg"
                      border
                    >
                      <template #prepend>
                        <v-icon icon="mdi-stethoscope" color="warning" class="ml-3" />
                      </template>
                      <v-list-item-title class="font-weight-medium">{{ diag.description }}</v-list-item-title>
                      <v-list-item-subtitle>
                        <v-chip v-if="diag.cie11_code" size="x-small" color="primary" variant="tonal" class="mr-1">CIE-11 {{ diag.cie11_code }}</v-chip>
                        <v-chip v-if="diag.cie10_code" size="x-small" color="info" variant="tonal">CIE-10 {{ diag.cie10_code }}</v-chip>
                      </v-list-item-subtitle>
                    </v-list-item>
                  </v-list>
                </v-window-item>

                <v-window-item value="vitals">
                  <v-row dense>
                    <v-col v-for="vital in dictatedVitals" :key="vital.key" cols="6" sm="4">
                      <v-card variant="tonal" color="info" rounded="lg">
                        <v-card-text>
                          <p class="text-caption text-medium-emphasis mb-1">{{ vital.label }}</p>
                          <p class="text-h6 mb-0">{{ vital.value }} <span class="text-caption">{{ vital.unit }}</span></p>
                        </v-card-text>
                      </v-card>
                    </v-col>
                  </v-row>
                </v-window-item>

                <v-window-item value="rx">
                  <div class="d-flex flex-column ga-3">
                    <v-card
                      v-for="(rx, idx) in documents?.prescriptions || []"
                      :key="`rx-${idx}`"
                      variant="outlined"
                      rounded="lg"
                    >
                      <v-card-text>
                        <div class="d-flex align-center ga-2 mb-3">
                          <v-icon icon="mdi-pill" color="primary" />
                          <p class="text-h6 mb-0">{{ rx.medication || rx.name || 'Medicamento' }}</p>
                        </div>
                        <v-row dense>
                          <v-col v-if="rx.dose" cols="6" sm="4">
                            <p class="text-caption text-medium-emphasis">Dosis</p>
                            <p class="text-body-2 font-weight-medium">{{ rx.dose }}</p>
                          </v-col>
                          <v-col v-if="rx.via || rx.route" cols="6" sm="4">
                            <p class="text-caption text-medium-emphasis">Vía</p>
                            <p class="text-body-2 font-weight-medium">{{ rx.via || rx.route }}</p>
                          </v-col>
                          <v-col v-if="rx.frequency" cols="6" sm="4">
                            <p class="text-caption text-medium-emphasis">Frecuencia</p>
                            <p class="text-body-2 font-weight-medium">{{ rx.frequency }}</p>
                          </v-col>
                          <v-col v-if="rx.duration" cols="6" sm="4">
                            <p class="text-caption text-medium-emphasis">Duración</p>
                            <p class="text-body-2 font-weight-medium">{{ rx.duration }}</p>
                          </v-col>
                          <v-col v-if="rx.quantity" cols="6" sm="4">
                            <p class="text-caption text-medium-emphasis">Cantidad</p>
                            <p class="text-body-2 font-weight-medium">{{ rx.quantity }}</p>
                          </v-col>
                        </v-row>
                        <v-alert
                          v-if="rx.instructions || rx.notes"
                          type="info"
                          variant="tonal"
                          density="compact"
                          class="mt-3"
                        >
                          {{ rx.instructions || rx.notes }}
                        </v-alert>
                      </v-card-text>
                    </v-card>
                  </div>
                </v-window-item>

                <v-window-item value="studies">
                  <v-list lines="two" class="pa-0">
                    <v-list-item
                      v-for="(study, idx) in documents?.study_requests || []"
                      :key="`study-${idx}`"
                      class="px-0 mb-2"
                      rounded="lg"
                      border
                    >
                      <template #prepend>
                        <v-icon icon="mdi-flask-outline" color="primary" class="mr-3" />
                      </template>
                      <v-list-item-title class="font-weight-medium">
                        {{ study.type || study.name || study.study || 'Estudio' }}
                      </v-list-item-title>
                      <v-list-item-subtitle v-if="study.rationale || study.justification">
                        {{ study.rationale || study.justification }}
                      </v-list-item-subtitle>
                    </v-list-item>
                  </v-list>
                </v-window-item>

                <v-window-item value="indications">
                  <v-card variant="tonal" color="primary" rounded="lg">
                    <v-card-text>
                      <p class="text-body-1" style="white-space: pre-wrap">{{ documents?.patient_indications }}</p>
                    </v-card-text>
                  </v-card>
                </v-window-item>

                <v-window-item value="transcript">
                  <v-card variant="outlined" rounded="lg">
                    <v-card-text>
                      <p class="text-body-2" style="white-space: pre-wrap">{{ aiTranscription }}</p>
                    </v-card-text>
                  </v-card>
                </v-window-item>
              </v-window>

              <v-divider class="my-4" />

              <div class="d-flex justify-end ga-2 flex-wrap">
                <v-btn variant="text" prepend-icon="mdi-microphone" @click="newDictation">
                  Nuevo dictado
                </v-btn>
                <v-btn color="primary" variant="elevated" append-icon="mdi-arrow-right" @click="goToConsultation">
                  Ir a la consulta
                </v-btn>
              </div>
            </v-card-text>
          </v-card>
        </v-col>
      </v-row>
    </v-container>
  </LayoutV2>
</template>

<style scoped>
.recorder-status {
  width: 56px;
  height: 56px;
  display: flex;
  align-items: center;
  justify-content: center;
}

.wave-animation {
  display: flex;
  align-items: center;
  justify-content: center;
  gap: 3px;
  height: 40px;
}

.wave-bar {
  width: 4px;
  background: rgb(var(--v-theme-error));
  border-radius: 2px;
  animation: wave 1.2s ease-in-out infinite;
}

.wave-bar:nth-child(1) { animation-delay: 0.0s; height: 30%; }
.wave-bar:nth-child(2) { animation-delay: 0.1s; height: 60%; }
.wave-bar:nth-child(3) { animation-delay: 0.2s; height: 90%; }
.wave-bar:nth-child(4) { animation-delay: 0.3s; height: 60%; }
.wave-bar:nth-child(5) { animation-delay: 0.4s; height: 30%; }

@keyframes wave {
  0%, 100% { transform: scaleY(0.4); }
  50% { transform: scaleY(1); }
}

.transcript-box {
  min-height: 80px;
  padding: 12px 16px;
  border-radius: 12px;
  background: rgba(var(--v-theme-on-surface), 0.04);
  border: 1px solid rgba(var(--v-theme-on-surface), 0.12);
  line-height: 1.6;
  transition: border-color 250ms ease;
}

.transcript-box.is-recording {
  border-color: rgb(var(--v-theme-error));
  background: rgba(var(--v-theme-error), 0.04);
}

.transcript-box .interim {
  opacity: 0.6;
  font-style: italic;
}
</style>
