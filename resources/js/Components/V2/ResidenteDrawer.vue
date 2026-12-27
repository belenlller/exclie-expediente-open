<script setup>
import { ref, computed, nextTick, watch } from 'vue';
import { usePage, router } from '@inertiajs/vue3';
import axios from 'axios';
import { marked } from 'marked';
import DOMPurify from 'dompurify';

marked.setOptions({ breaks: true });
function renderMarkdown(text) {
  return DOMPurify.sanitize(marked.parse(text || ''));
}

import { activeAssistantDrawer } from '@/composables/useAssistantDrawers';
import { useLocale } from '@/composables/useLocale';

const { tr } = useLocale();

const page = usePage();

const user = computed(() => page.props.auth?.user || null);
const isPatient = computed(() => (user.value?.roles || []).includes('Paciente'));

// Scope por contexto: dentro de /v2/patients/{id} → expediente; resto → consultorio
const patientId = computed(() => {
  const m = (page.url || '').match(/\/v2\/patients\/(\d+)/);
  return m ? Number(m[1]) : null;
});
// Oposición del paciente a la IA (LFPDPPP 2025 art. 26-II): en su expediente el Residente no se usa.
// El servicio también lo bloquea (PatientAiPermission); esto solo lo explica en la UI.
const aiBlocked = ref(false);
watch(patientId, (id) => {
  aiBlocked.value = false;
  if (!id || isPatient.value || typeof route !== 'function' || !route().has('c26.privacy.patient-ai')) return;
  axios.get(route('c26.privacy.patient-ai', id))
    .then(({ data }) => { if (patientId.value === id) aiBlocked.value = data.allowed === false; })
    .catch(() => {});
}, { immediate: true });

const scope = computed(() => {
  if (isPatient.value) return 'mip';
  return patientId.value ? 'expediente' : 'consultorio';
});

// Área dentro del consultorio: ajusta saludo, chips y contexto del agente
const AREA_PATTERNS = [
  { area: 'dietas', rx: /\/v2\/(settings\/diets|nutrition|diet)/ },
  { area: 'agenda', rx: /\/v2\/clinical\/agenda/ },
  { area: 'reportes', rx: /\/v2\/admin\/reports/ },
  { area: 'recibos', rx: /\/v2\/admin\/receipts/ },
  { area: 'admin', rx: /\/v2\/admin\// },
];
const AREA_LABELS = { dietas: tr('Dietas'), agenda: tr('Agenda'), reportes: tr('Reportes'), recibos: tr('Recibos'), admin: tr('Administración') };
const area = computed(() => {
  if (scope.value !== 'consultorio') return null;
  return AREA_PATTERNS.find((p) => p.rx.test(page.url || ''))?.area || 'general';
});

const assistantName = computed(() => (isPatient.value ? 'MIP' : tr('Residente')));
const assistantIcon = computed(() => (isPatient.value ? 'mdi-heart-pulse' : 'mdi-stethoscope'));
const scopeLabel = computed(() => {
  if (isPatient.value) return tr('Mi expediente');
  if (patientId.value) return tr`Paciente #${patientId.value}`;
  const a = AREA_LABELS[area.value];
  return a ? tr`Consultorio · ${a}` : tr('Consultorio');
});
// La llave lleva el id del usuario: sessionStorage sobrevive al cerrar sesión en la misma pestaña, y en un equipo
// compartido quien entra después heredaba el id de la plática del anterior (el servidor la rechaza con 404).
const scopeKey = computed(() => `residente.cid.${user.value?.id ?? 'anon'}.${scope.value}.${patientId.value || 'org'}`);

// Saludo y sugerencias del empty state por scope/área
const greeting = computed(() => {
  if (scope.value === 'mip') {
    return tr('Hola 👋 Soy tu MIP. Puedo explicarte tus resultados, tus consultas y tus medicamentos en palabras sencillas.');
  }
  if (scope.value === 'expediente') {
    return tr('Pregúntame sobre este paciente: evolución, resultados, resumen del caso… o pídeme que prepare algo del expediente:');
  }
  switch (area.value) {
    case 'dietas':
      return 'Estás en Dietas. Puedo orientarte sobre el módulo (ingredientes, recetas, plantillas, planes, SMAE) y llevarte a donde necesites… o pregúntame por los números de tu consultorio.';
    case 'agenda':
      return tr('Estás en la Agenda. Pregúntame por tus citas de hoy o de cualquier fecha… o por los números de tu consultorio.');
    case 'reportes':
      return tr('Estás en Reportes. Pregúntame por el corte de hoy, ingresos, consultas sin cobrar… o pídeme un recibo.');
    case 'recibos':
      return tr('Estás en Recibos. Pídeme un recibo o pregúntame por tus cobros del día.');
    default:
      return tr('Pregúntame por los números de tu consultorio: corte de hoy, ingresos, consultas sin cobrar… o pídeme un recibo.');
  }
});

const suggestions = computed(() => {
  if (scope.value === 'mip') {
    return [tr('Explícame mis últimos resultados'), tr('¿Para qué son mis medicamentos?'), tr('Resume mi última consulta')];
  }
  if (scope.value === 'expediente') {
    return [tr('Resumen del caso'), tr('¿Cómo ha evolucionado?'), tr('Prepara la consulta de hoy'), tr('Prepara una receta'), tr('Prepara una orden de estudios'), tr('Quiero un informe de aseguradora'), tr('Registra antecedentes')];
  }
  switch (area.value) {
    case 'dietas':
      return [tr('¿Cómo creo un plan de dieta?'), tr('¿Qué es el catálogo SMAE?'), tr('Llévame a las plantillas de dieta')];
    case 'agenda':
      return [tr('¿Qué citas tengo hoy?'), tr('Agenda de mañana'), tr('Corte de hoy')];
    case 'reportes':
      return [tr('Corte de hoy'), tr('Ingresos del mes'), tr('Hazme un recibo')];
    case 'recibos':
      return [tr('Hazme un recibo'), tr('¿Cuánto cobré hoy?')];
    default:
      return [tr('Corte de hoy'), tr('Ingresos del mes'), tr('¿Qué citas tengo hoy?'), tr('Hazme un recibo')];
  }
});

function suggest(text) {
  input.value = text;
  send();
}

const open = ref(false);

// FABs ocultos mientras cualquier chat de asistente esté abierto.
watch(open, (v) => {
  if (v) activeAssistantDrawer.value = 'residente';
  else if (activeAssistantDrawer.value === 'residente') activeAssistantDrawer.value = null;
});
const input = ref('');
const sending = ref(false);
const messages = ref([]);
const messagesEl = ref(null);

function conversationId(key = scopeKey.value) {
  return sessionStorage.getItem(key) || null;
}

function newConversation() {
  sessionStorage.removeItem(scopeKey.value);
  messages.value = [];
}

function scrollDown() {
  nextTick(() => {
    if (messagesEl.value) messagesEl.value.scrollTop = messagesEl.value.scrollHeight;
  });
}

// Extrae bloques de tarjeta (```receipt-draft``` etc.) del texto del asistente
function extractDraft(message) {
  const rx = /```(receipt-draft|consultation-draft|antecedent-draft|prescription-draft|study-order-draft|navigate)\s*([\s\S]*?)```/;
  // Puede venir más de un bloque (p. ej. texto + navigate): iterar hasta agotar
  for (let match = message.text.match(rx); match; match = message.text.match(rx)) {
    try {
      const parsed = JSON.parse(match[2].trim());
      if (match[1] === 'consultation-draft') message.consultationDraft = parsed;
      else if (match[1] === 'antecedent-draft') message.antecedentDraft = parsed;
      else if (match[1] === 'prescription-draft') message.prescriptionDraft = parsed;
      else if (match[1] === 'study-order-draft') message.studyOrderDraft = parsed;
      else if (match[1] === 'navigate') {
        // Solo rutas internas V2: nada de URLs externas generadas por el modelo
        if (typeof parsed.url === 'string' && parsed.url.startsWith('/v2/')) message.navigate = parsed;
      } else message.draft = parsed;
      message.text = message.text.replace(match[0], '').trim();
    } catch {
      // Bloque malformado: se deja como texto y se corta el loop
      break;
    }
  }
}

function goTo(message) {
  open.value = false;
  router.visit(message.navigate.url);
}

const confirmingConsultation = ref(false);

async function confirmConsultationDraft(message) {
  if (confirmingConsultation.value) return;
  confirmingConsultation.value = true;
  try {
    const d = message.consultationDraft;
    const { data } = await axios.post(route('v2.residente.consultation.confirm'), {
      patient_id: d.patient_id,
      reason: d.reason,
      subjective: d.subjective,
      objective: d.objective,
      assessment: d.assessment,
      plan: d.plan,
      diagnoses: d.diagnoses,
      prescriptions: d.prescriptions,
      study_orders: d.study_orders,
    });
    message.consultation = data;
    message.consultationDraft = null;
  } catch (e) {
    message.error = e.response?.data?.message || 'No se pudo crear el borrador de consulta.';
  } finally {
    confirmingConsultation.value = false;
  }
}

async function send() {
  const text = input.value.trim();
  if (!text || sending.value) return;

  input.value = '';
  sending.value = true;
  messages.value.push({ role: 'user', text });
  const assistant = { role: 'assistant', text: '', draft: null, consultationDraft: null, antecedentDraft: null, prescriptionDraft: null, studyOrderDraft: null, navigate: null, error: null };
  messages.value.push(assistant);
  scrollDown();

  // La llave se fija al enviar: si el usuario cambia de paciente mientras llega la respuesta, el id de esta plática no
  // se guarda en la llave del otro paciente.
  const key = scopeKey.value;
  const sentConversationId = conversationId(key);

  try {
    const xsrf = decodeURIComponent(
      (document.cookie.match(/XSRF-TOKEN=([^;]+)/) || [])[1] || '',
    );

    const res = await fetch(route('v2.residente.chat'), {
      method: 'POST',
      credentials: 'same-origin',
      headers: {
        'Content-Type': 'application/json',
        'Accept': 'text/event-stream',
        'X-XSRF-TOKEN': xsrf,
      },
      body: JSON.stringify({
        message: text,
        scope: scope.value,
        area: area.value,
        patient_id: patientId.value,
        conversation_id: sentConversationId,
      }),
    });

    // 404 con una plática guardada: no existe o no es de este usuario. Se olvida el id y queda lista una plática nueva;
    // el historial en pantalla era de la plática perdida (el agente ya no lo recuerda), así que se limpia, y el mensaje
    // vuelve a la caja para reenviarlo con un clic.
    if (res.status === 404 && sentConversationId) {
      if (sessionStorage.getItem(key) === sentConversationId) sessionStorage.removeItem(key);
      messages.value = [{
        role: 'assistant',
        text: '',
        error: tr('Esa plática ya no existe o no es de tu cuenta. Empezamos una nueva: tu mensaje quedó en la caja, envíalo otra vez.'),
      }];
      if (!input.value) input.value = text;
      return;
    }

    if (!res.ok) {
      const body = await res.json().catch(() => ({}));
      throw new Error(body.message || tr`Error ${res.status}`);
    }

    const cid = res.headers.get('X-Conversation-Id');
    if (cid) sessionStorage.setItem(key, cid);

    const reader = res.body.getReader();
    const decoder = new TextDecoder();
    let buffer = '';

    for (;;) {
      const { done, value } = await reader.read();
      if (done) break;
      buffer += decoder.decode(value, { stream: true });

      const frames = buffer.split('\n\n');
      buffer = frames.pop();

      for (const frame of frames) {
        const line = frame.trim();
        if (!line.startsWith('data:')) continue;
        const payload = line.slice(5).trim();
        if (payload === '[DONE]') continue;
        try {
          const event = JSON.parse(payload);
          if (event.type === 'text_delta' && event.delta) {
            assistant.text += event.delta;
            scrollDown();
          } else if (event.type === 'error') {
            assistant.error = event.message || 'El Residente tuvo un problema.';
          }
        } catch { /* evento no-JSON: ignorar */ }
      }
    }

    extractDraft(assistant);
    if (!assistant.text && !assistant.draft && !assistant.error) {
      assistant.error = tr('Sin respuesta. Intenta de nuevo.');
    }
  } catch (e) {
    assistant.error = e.message || tr('No se pudo contactar al Residente.');
  } finally {
    sending.value = false;
    scrollDown();
  }
}

const confirming = ref(false);

async function confirmDraft(message) {
  if (confirming.value) return;
  confirming.value = true;
  try {
    const { data } = await axios.post(route('v2.residente.receipt.confirm'), {
      patient_id: message.draft.patient_id,
      consultation_id: message.draft.consultation_id,
      payment_method: message.draft.payment_method,
      items: message.draft.items,
    });
    message.receipt = data;
    message.draft = null;
    message.error = null;
  } catch (e) {
    if (e.response?.status === 404) {
      // El paciente o la consulta no está entre los que este usuario puede ver, o la consulta es de otro paciente (el
      // servidor no distingue a propósito). Confirmar otra vez daría lo mismo: se retira el borrador y no se crea nada.
      message.draft = null;
      message.error = tr('No se creó el recibo: ese paciente o esa consulta no está entre los que puedes ver. Pídele al Residente un borrador nuevo.');
    } else {
      message.error = e.response?.data?.message || tr('No se pudo crear el recibo.');
    }
  } finally {
    confirming.value = false;
  }
}

const confirmingPrescriptions = ref(false);

async function confirmPrescriptionDraft(message) {
  if (confirmingPrescriptions.value) return;
  confirmingPrescriptions.value = true;
  try {
    const d = message.prescriptionDraft;
    const { data } = await axios.post(route('v2.residente.prescription.confirm'), {
      patient_id: d.patient_id,
      consultation_id: d.consultation_id,
      prescriptions: d.prescriptions,
    });
    message.prescriptionsSaved = data;
    message.prescriptionDraft = null;
  } catch (e) {
    message.error = e.response?.data?.message || 'No se pudieron ligar las recetas a la consulta.';
  } finally {
    confirmingPrescriptions.value = false;
  }
}

const confirmingStudyOrders = ref(false);

async function confirmStudyOrderDraft(message) {
  if (confirmingStudyOrders.value) return;
  confirmingStudyOrders.value = true;
  try {
    const d = message.studyOrderDraft;
    const { data } = await axios.post(route('v2.residente.study-order.confirm'), {
      patient_id: d.patient_id,
      consultation_id: d.consultation_id,
      study_orders: d.study_orders,
    });
    message.studyOrdersSaved = data;
    message.studyOrderDraft = null;
  } catch (e) {
    message.error = e.response?.data?.message || 'No se pudieron ligar las órdenes a la consulta.';
  } finally {
    confirmingStudyOrders.value = false;
  }
}

const confirmingAntecedents = ref(false);

async function confirmAntecedentDraft(message) {
  if (confirmingAntecedents.value) return;
  confirmingAntecedents.value = true;
  try {
    const d = message.antecedentDraft;
    const { data } = await axios.post(route('v2.residente.antecedent.confirm'), {
      patient_id: d.patient_id,
      antecedents: d.antecedents,
    });
    message.antecedentsSaved = data.count;
    message.antecedentDraft = null;
  } catch (e) {
    message.error = e.response?.data?.message || 'No se pudieron guardar los antecedentes.';
  } finally {
    confirmingAntecedents.value = false;
  }
}

function money(v) {
  return new Intl.NumberFormat('es-MX', { style: 'currency', currency: 'MXN' }).format(v || 0);
}

function prettySize(bytes) {
  if (!bytes) return '';
  const units = ['B', 'KB', 'MB', 'GB'];
  const i = Math.floor(Math.log(bytes) / Math.log(1024));
  return `${(bytes / 1024 ** i).toFixed(1)} ${units[i]}`;
}

// ---- Adjuntos (solo scope expediente) ----
const fileInput = ref(null);
const uploading = ref(false);

function pickFile() {
  fileInput.value?.click();
}

async function onFileSelected(e) {
  const file = e.target.files?.[0];
  e.target.value = '';
  if (!file || uploading.value || !patientId.value) return;

  uploading.value = true;
  const placeholder = { role: 'assistant', text: `Subiendo ${file.name}…`, error: null };
  messages.value.push(placeholder);
  scrollDown();

  try {
    const form = new FormData();
    form.append('patient_id', patientId.value);
    form.append('file', file);
    const { data } = await axios.post(route('v2.residente.attachment.upload'), form);
    placeholder.text = '';
    placeholder.attachment = {
      ...data,
      destination: data.kind,
      consultation_id: null,
      title: data.original_name.replace(/\.[^.]+$/, ''),
    };
  } catch (err) {
    placeholder.text = '';
    placeholder.error = err.response?.data?.message || tr('No se pudo subir el archivo.');
  } finally {
    uploading.value = false;
    scrollDown();
  }
}

const savingAttachment = ref(false);

async function confirmAttachment(message) {
  if (savingAttachment.value) return;
  savingAttachment.value = true;
  try {
    const a = message.attachment;
    const { data } = await axios.post(route('v2.residente.attachment.confirm'), {
      token: a.token,
      destination: a.destination,
      consultation_id: a.consultation_id,
      title: a.title,
    });
    message.attachmentSaved = { ...data, interpretable: a.destination === 'result' && a.interpretable };
    message.attachment = null;
  } catch (err) {
    message.error = err.response?.data?.message || tr('No se pudo guardar el adjunto.');
  } finally {
    savingAttachment.value = false;
    scrollDown();
  }
}

async function interpretResult(message) {
  if (message.interpreting) return;
  message.interpreting = true;
  try {
    const { data } = await axios.post(route('v2.residente.result.interpret'), {
      result_id: message.attachmentSaved.result_id,
    });
    message.attachmentSaved.interpretable = false;
    messages.value.push({ role: 'assistant', text: data.summary, error: null });
  } catch (err) {
    message.error = err.response?.data?.message || tr('No se pudo interpretar el resultado.');
  } finally {
    message.interpreting = false;
    scrollDown();
  }
}

// ---- Voz: grabación + transcripción server-side ----
const recording = ref(false);
const transcribing = ref(false);
let mediaRecorder = null;
let audioChunks = [];

async function toggleMic() {
  if (transcribing.value) return;

  if (recording.value) {
    mediaRecorder?.stop();
    return;
  }

  try {
    const stream = await navigator.mediaDevices.getUserMedia({ audio: true });
    audioChunks = [];
    const mimeType = MediaRecorder.isTypeSupported('audio/webm;codecs=opus') ? 'audio/webm;codecs=opus' : '';
    mediaRecorder = mimeType ? new MediaRecorder(stream, { mimeType }) : new MediaRecorder(stream);
    mediaRecorder.ondataavailable = (ev) => {
      if (ev.data.size) audioChunks.push(ev.data);
    };
    mediaRecorder.onstop = async () => {
      stream.getTracks().forEach((t) => t.stop());
      recording.value = false;
      const blob = new Blob(audioChunks, { type: mediaRecorder.mimeType || 'audio/webm' });
      if (blob.size < 1000) return; // grabación vacía
      transcribing.value = true;
      try {
        const form = new FormData();
        form.append('audio', blob, 'dictado.webm');
        const { data } = await axios.post(route('v2.residente.transcribe'), form);
        if (data.text) input.value = input.value ? `${input.value} ${data.text}` : data.text;
      } catch (err) {
        messages.value.push({ role: 'assistant', text: '', error: err.response?.data?.message || 'No se pudo transcribir el audio.' });
        scrollDown();
      } finally {
        transcribing.value = false;
      }
    };
    mediaRecorder.start();
    recording.value = true;
  } catch {
    messages.value.push({ role: 'assistant', text: '', error: tr('No hay acceso al micrófono. Revisa los permisos del navegador.') });
    scrollDown();
  }
}
</script>

<template>
  <div v-if="user">
    <!-- Botón flotante -->
    <v-btn
      icon
      size="large"
      color="primary"
      elevation="6"
      v-show="!activeAssistantDrawer"
      class="residente-fab"
      aria-label="Abrir asistente"
      @click="open = !open"
    >
      <v-icon>{{ assistantIcon }}</v-icon>
    </v-btn>

    <!-- Drawer -->
    <v-navigation-drawer
      v-model="open"
      location="right"
      temporary
      width="430"
      class="residente-drawer"
    >
      <div class="d-flex flex-column fill-height">
        <!-- Header -->
        <div class="d-flex align-center pa-3 ga-2">
          <v-icon color="primary">{{ assistantIcon }}</v-icon>
          <div class="flex-grow-1">
            <div class="text-subtitle-1 font-weight-bold">{{ assistantName }}</div>
            <v-chip size="x-small" variant="tonal" color="primary">{{ scopeLabel }}</v-chip>
          </div>
          <v-btn icon="mdi-plus" variant="text" size="small" title="Nueva conversación" @click="newConversation" />
          <v-btn icon="mdi-close" variant="text" size="small" @click="open = false" />
        </div>
        <v-divider />

        <!-- Mensajes -->
        <div ref="messagesEl" class="flex-grow-1 overflow-y-auto pa-3 residente-messages">
          <v-alert v-if="aiBlocked" type="info" variant="tonal" density="compact" class="mb-3 text-body-2" icon="mdi-robot-off-outline">
            Este paciente pidió que no se use inteligencia artificial con su expediente. El Residente no está disponible aquí.
          </v-alert>
          <div v-if="!messages.length" class="text-center text-medium-emphasis mt-8">
            <v-icon size="44" class="mb-2">{{ assistantIcon }}</v-icon>
            <div class="text-body-2 px-6">{{ greeting }}</div>
            <div class="d-flex flex-wrap justify-center ga-1 mt-4 px-4">
              <v-chip
                v-for="s in suggestions"
                :key="s"
                size="small"
                variant="tonal"
                color="primary"
                @click="suggest(s)"
              >
                {{ s }}
              </v-chip>
            </div>
          </div>

          <div
            v-for="(m, i) in messages"
            :key="i"
            class="mb-3 d-flex"
            :class="m.role === 'user' ? 'justify-end' : 'justify-start'"
          >
            <v-sheet
              :color="m.role === 'user' ? 'primary' : 'surface-variant'"
              :class="m.role === 'user' ? 'text-white' : ''"
              class="pa-3 rounded-lg residente-bubble"
              max-width="85%"
            >
              <div v-if="m.text && m.role === 'assistant'" class="text-body-2 residente-md" v-html="renderMarkdown(m.text)" />
              <div v-else-if="m.text" class="text-body-2 residente-text">{{ m.text }}</div>
              <div v-if="m.role === 'assistant' && sending && i === messages.length - 1 && !m.text && !m.error" class="d-flex ga-1 py-1">
                <v-progress-circular indeterminate size="14" width="2" />
                <span class="text-caption text-medium-emphasis">pensando…</span>
              </div>

              <!-- Borrador de recibo: confirmación humana -->
              <v-card v-if="m.draft" variant="outlined" class="mt-2" rounded="lg">
                <v-card-title class="text-subtitle-2 d-flex align-center ga-1">
                  <v-icon size="18">mdi-receipt-text</v-icon> Borrador de recibo
                </v-card-title>
                <v-card-text class="pt-0">
                  <div class="text-body-2 font-weight-medium mb-1">{{ m.draft.patient_name }}</div>
                  <div v-for="(it, j) in m.draft.items" :key="j" class="d-flex justify-space-between text-body-2">
                    <span>{{ it.quantity }}× {{ it.description }}</span>
                    <span>{{ money(it.subtotal) }}</span>
                  </div>
                  <v-divider class="my-1" />
                  <div class="d-flex justify-space-between text-body-2">
                    <span>{{ m.draft.payment_method }}</span>
                    <strong>{{ money(m.draft.total) }}</strong>
                  </div>
                </v-card-text>
                <v-card-actions class="pt-0">
                  <v-spacer />
                  <v-btn size="small" variant="text" @click="m.draft = null">Descartar</v-btn>
                  <v-btn size="small" color="primary" variant="flat" :loading="confirming" @click="confirmDraft(m)">
                    Confirmar recibo
                  </v-btn>
                </v-card-actions>
              </v-card>

              <!-- Borrador de consulta: confirmación humana -->
              <v-card v-if="m.consultationDraft" variant="outlined" class="mt-2" rounded="lg">
                <v-card-title class="text-subtitle-2 d-flex align-center ga-1">
                  <v-icon size="18">mdi-file-document-edit</v-icon> Borrador de consulta
                </v-card-title>
                <v-card-text class="pt-0">
                  <div class="text-body-2 font-weight-medium mb-1">{{ m.consultationDraft.patient_name }}</div>
                  <div class="text-body-2 mb-1"><strong>Motivo:</strong> {{ m.consultationDraft.reason }}</div>
                  <div v-if="m.consultationDraft.diagnoses?.length" class="text-caption">
                    <strong>Dx:</strong> {{ m.consultationDraft.diagnoses.map((d) => `${d.code} ${d.description}`).join(' · ') }}
                  </div>
                  <div v-if="m.consultationDraft.prescriptions?.length" class="text-caption">
                    <strong>Rx:</strong> {{ m.consultationDraft.prescriptions.map((p) => p.medication).join(', ') }}
                  </div>
                  <div v-if="m.consultationDraft.study_orders?.length" class="text-caption">
                    <strong>Órdenes:</strong> {{ m.consultationDraft.study_orders.map((o) => o.study_name).join(', ') }}
                  </div>
                  <div class="text-caption text-medium-emphasis mt-1">
                    Se creará SIN FIRMAR, para tu revisión y firma. Quedará marcada como "Borrador asistido por IA, revisado y confirmado por el médico".
                  </div>
                </v-card-text>
                <v-card-actions class="pt-0">
                  <v-spacer />
                  <v-btn size="small" variant="text" @click="m.consultationDraft = null">Descartar</v-btn>
                  <v-btn size="small" color="primary" variant="flat" :loading="confirmingConsultation" @click="confirmConsultationDraft(m)">
                    Crear borrador
                  </v-btn>
                </v-card-actions>
              </v-card>

              <!-- Consulta borrador creada -->
              <v-alert v-if="m.consultation" type="success" variant="tonal" density="compact" class="mt-2">
                <div class="text-body-2 font-weight-medium">Borrador de consulta creado</div>
                <v-btn size="x-small" variant="tonal" class="mt-1" prepend-icon="mdi-draw-pen" :href="m.consultation.review_url">
                  Revisar y firmar
                </v-btn>
              </v-alert>

              <!-- Borrador de recetas ligadas a consulta existente -->
              <v-card v-if="m.prescriptionDraft" variant="outlined" class="mt-2" rounded="lg">
                <v-card-title class="text-subtitle-2 d-flex align-center ga-1">
                  <v-icon size="18">mdi-prescription</v-icon> Recetas para consulta
                </v-card-title>
                <v-card-text class="pt-0">
                  <div class="text-body-2 font-weight-medium mb-1">{{ m.prescriptionDraft.patient_name }}</div>
                  <div class="text-caption text-medium-emphasis mb-1">
                    Consulta: {{ m.prescriptionDraft.consultation_label }}
                  </div>
                  <div v-for="(rx, j) in m.prescriptionDraft.prescriptions" :key="j" class="text-caption">
                    • {{ rx.medication }} — {{ rx.dosage }}, {{ rx.frequency }}, {{ rx.duration }}
                  </div>
                  <div class="text-caption text-medium-emphasis mt-1">
                    Se anexarán a la consulta con versión y bitácora (NOM-024).
                  </div>
                </v-card-text>
                <v-card-actions class="pt-0">
                  <v-spacer />
                  <v-btn size="small" variant="text" @click="m.prescriptionDraft = null">Descartar</v-btn>
                  <v-btn size="small" color="primary" variant="flat" :loading="confirmingPrescriptions" @click="confirmPrescriptionDraft(m)">
                    Ligar a consulta
                  </v-btn>
                </v-card-actions>
              </v-card>

              <v-alert v-if="m.prescriptionsSaved" type="success" variant="tonal" density="compact" class="mt-2">
                <div class="text-body-2 font-weight-medium">{{ m.prescriptionsSaved.count }} receta(s) ligada(s) a la consulta</div>
                <v-btn size="x-small" variant="tonal" class="mt-1" prepend-icon="mdi-file-document" :href="m.prescriptionsSaved.consultation_url">
                  Ver consulta
                </v-btn>
              </v-alert>

              <!-- Borrador de órdenes de estudio ligadas a consulta existente -->
              <v-card v-if="m.studyOrderDraft" variant="outlined" class="mt-2" rounded="lg">
                <v-card-title class="text-subtitle-2 d-flex align-center ga-1">
                  <v-icon size="18">mdi-flask-outline</v-icon> Órdenes para consulta
                </v-card-title>
                <v-card-text class="pt-0">
                  <div class="text-body-2 font-weight-medium mb-1">{{ m.studyOrderDraft.patient_name }}</div>
                  <div class="text-caption text-medium-emphasis mb-1">
                    Consulta: {{ m.studyOrderDraft.consultation_label }}
                  </div>
                  <div v-for="(o, j) in m.studyOrderDraft.study_orders" :key="j" class="text-caption">
                    • {{ o.study_name }}<template v-if="o.instructions"> — {{ o.instructions }}</template>
                  </div>
                  <div class="text-caption text-medium-emphasis mt-1">
                    Se anexarán a la consulta con versión y bitácora (NOM-024).
                  </div>
                </v-card-text>
                <v-card-actions class="pt-0">
                  <v-spacer />
                  <v-btn size="small" variant="text" @click="m.studyOrderDraft = null">Descartar</v-btn>
                  <v-btn size="small" color="primary" variant="flat" :loading="confirmingStudyOrders" @click="confirmStudyOrderDraft(m)">
                    Ligar a consulta
                  </v-btn>
                </v-card-actions>
              </v-card>

              <v-alert v-if="m.studyOrdersSaved" type="success" variant="tonal" density="compact" class="mt-2">
                <div class="text-body-2 font-weight-medium">{{ m.studyOrdersSaved.count }} orden(es) ligada(s) a la consulta</div>
                <v-btn size="x-small" variant="tonal" class="mt-1" prepend-icon="mdi-file-document" :href="m.studyOrdersSaved.consultation_url">
                  Ver consulta
                </v-btn>
              </v-alert>

              <!-- Navegación sugerida por el Residente -->
              <v-btn
                v-if="m.navigate"
                size="small"
                color="primary"
                variant="tonal"
                class="mt-2"
                :prepend-icon="m.navigate.icon || 'mdi-arrow-right-circle'"
                @click="goTo(m)"
              >
                {{ m.navigate.label || 'Ir' }}
              </v-btn>

              <!-- Adjunto: clasificación + destino + consulta (confirmación humana) -->
              <v-card v-if="m.attachment" variant="outlined" class="mt-2" rounded="lg">
                <v-card-title class="text-subtitle-2 d-flex align-center ga-1">
                  <v-icon size="18">mdi-paperclip</v-icon> Adjuntar al expediente
                </v-card-title>
                <v-card-text class="pt-0">
                  <div class="text-body-2 font-weight-medium">{{ m.attachment.original_name }}</div>
                  <div class="text-caption text-medium-emphasis mb-2">{{ prettySize(m.attachment.size_bytes) }} · {{ m.attachment.mime }}</div>
                  <v-radio-group v-model="m.attachment.destination" density="compact" hide-details class="mb-2">
                    <v-radio value="media" label="Multimedia (fotos y videos clínicos)" />
                    <v-radio value="result" label="Resultados (estudios y documentos)" />
                  </v-radio-group>
                  <v-text-field
                    v-if="m.attachment.destination === 'result'"
                    v-model="m.attachment.title"
                    label="Título del resultado"
                    variant="outlined"
                    density="compact"
                    hide-details
                    class="mb-2"
                  />
                  <v-select
                    v-model="m.attachment.consultation_id"
                    :items="[{ id: null, label: tr('Sin consulta') }, ...m.attachment.consultations]"
                    item-title="label"
                    item-value="id"
                    label="Ligar a consulta (trazabilidad)"
                    variant="outlined"
                    density="compact"
                    hide-details
                  />
                </v-card-text>
                <v-card-actions class="pt-0">
                  <v-spacer />
                  <v-btn size="small" variant="text" @click="m.attachment = null">Descartar</v-btn>
                  <v-btn size="small" color="primary" variant="flat" :loading="savingAttachment" @click="confirmAttachment(m)">
                    Guardar
                  </v-btn>
                </v-card-actions>
              </v-card>

              <!-- Adjunto guardado (+ oferta de interpretación bajo demanda) -->
              <v-alert v-if="m.attachmentSaved" type="success" variant="tonal" density="compact" class="mt-2">
                <div class="text-body-2 font-weight-medium">
                  Guardado en {{ m.attachmentSaved.type === 'media' ? 'Multimedia' : 'Resultados' }}
                </div>
                <div class="d-flex flex-wrap ga-2 mt-1">
                  <v-btn size="x-small" variant="tonal" prepend-icon="mdi-eye" :href="m.attachmentSaved.view_url">Ver</v-btn>
                  <v-btn
                    v-if="m.attachmentSaved.interpretable"
                    size="x-small"
                    color="primary"
                    variant="flat"
                    prepend-icon="mdi-creation"
                    :loading="m.interpreting"
                    @click="interpretResult(m)"
                  >
                    ¿Lo interpreto con IA?
                  </v-btn>
                </div>
              </v-alert>

              <!-- Borrador de antecedentes: confirmación humana -->
              <v-card v-if="m.antecedentDraft" variant="outlined" class="mt-2" rounded="lg">
                <v-card-title class="text-subtitle-2 d-flex align-center ga-1">
                  <v-icon size="18">mdi-clipboard-pulse-outline</v-icon> Antecedentes a registrar
                </v-card-title>
                <v-card-text class="pt-0">
                  <div class="text-body-2 font-weight-medium mb-1">{{ m.antecedentDraft.patient_name }}</div>
                  <div v-for="(a, k) in m.antecedentDraft.antecedents" :key="k" class="text-caption">
                    • [{{ a.antecedent_type }}] {{ a.is_denied ? 'NIEGA ' : '' }}{{ a.description }}<template v-if="a.since_text"> ({{ a.since_text }})</template>
                  </div>
                </v-card-text>
                <v-card-actions class="pt-0">
                  <v-spacer />
                  <v-btn size="small" variant="text" @click="m.antecedentDraft = null">Descartar</v-btn>
                  <v-btn size="small" color="primary" variant="flat" :loading="confirmingAntecedents" @click="confirmAntecedentDraft(m)">
                    Guardar antecedentes
                  </v-btn>
                </v-card-actions>
              </v-card>

              <v-alert v-if="m.antecedentsSaved" type="success" variant="tonal" density="compact" class="mt-2 text-body-2">
                {{ m.antecedentsSaved }} antecedente(s) guardado(s) en el expediente.
              </v-alert>

              <!-- Recibo creado -->
              <v-alert v-if="m.receipt" type="success" variant="tonal" density="compact" class="mt-2">
                <div class="text-body-2 font-weight-medium">Recibo {{ m.receipt.folio }} creado</div>
                <div class="d-flex ga-2 mt-1">
                  <v-btn size="x-small" variant="tonal" prepend-icon="mdi-printer" :href="m.receipt.pdf_url" target="_blank">Imprimir PDF</v-btn>
                  <v-btn size="x-small" variant="text" :href="m.receipt.show_url">Ver recibo</v-btn>
                </div>
              </v-alert>

              <v-alert v-if="m.error" type="warning" variant="tonal" density="compact" class="mt-2 text-body-2">
                {{ m.error }}
              </v-alert>
            </v-sheet>
          </div>
        </div>

        <!-- Input -->
        <v-divider />
        <div class="pa-3">
          <input ref="fileInput" type="file" class="d-none" @change="onFileSelected" />
          <v-textarea
            v-model="input"
            rows="1"
            auto-grow
            max-rows="4"
            variant="outlined"
            density="compact"
            hide-details
            :placeholder="recording ? 'Grabando… toca el micrófono para terminar' : (transcribing ? 'Transcribiendo…' : `Escríbele al ${assistantName}…`)"
            :disabled="sending || aiBlocked"
            @keydown.enter.exact.prevent="send"
          >
            <template #prepend-inner>
              <v-btn
                v-if="scope === 'expediente'"
                icon="mdi-paperclip"
                size="small"
                variant="text"
                title="Adjuntar archivo (imágenes/videos → Multimedia, documentos → Resultados)"
                :loading="uploading"
                :disabled="sending"
                @click="pickFile"
              />
              <v-btn
                v-if="!isPatient"
                :icon="recording ? 'mdi-stop-circle' : 'mdi-microphone'"
                size="small"
                variant="text"
                :color="recording ? 'error' : undefined"
                :class="recording ? 'residente-mic-rec' : ''"
                :title="recording ? 'Detener y transcribir' : 'Dictar por voz'"
                :loading="transcribing"
                :disabled="sending"
                @click="toggleMic"
              />
            </template>
            <template #append-inner>
              <v-btn
                icon="mdi-send"
                size="small"
                color="primary"
                variant="text"
                :loading="sending"
                :disabled="!input.trim()"
                @click="send"
              />
            </template>
          </v-textarea>
          <div class="text-caption text-medium-emphasis text-center mt-1">
            <template v-if="isPatient">El MIP es un recurso de apoyo y no sustituye el criterio de tu médico.</template>
            <template v-else>El Residente asiste; el criterio y la firma son del médico.</template>
          </div>
        </div>
      </div>
    </v-navigation-drawer>
  </div>
</template>

<style scoped>
.residente-fab {
  position: fixed;
  bottom: 24px;
  right: 24px;
  z-index: 1005;
}

.residente-drawer {
  z-index: 1006;
}

.residente-text {
  white-space: pre-wrap;
  word-break: break-word;
}

.residente-md :deep(p) {
  margin-bottom: 6px;
}

.residente-md :deep(ul),
.residente-md :deep(ol) {
  padding-left: 18px;
  margin-bottom: 6px;
}

.residente-md :deep(h1),
.residente-md :deep(h2),
.residente-md :deep(h3),
.residente-md :deep(h4) {
  font-size: 0.95rem;
  margin: 8px 0 4px;
}

.residente-md :deep(code) {
  background: rgba(var(--v-theme-on-surface), 0.08);
  padding: 0 4px;
  border-radius: 4px;
}

.residente-md :deep(table) {
  border-collapse: collapse;
  margin: 6px 0;
}

.residente-md :deep(td),
.residente-md :deep(th) {
  border: 1px solid rgba(var(--v-theme-on-surface), 0.15);
  padding: 2px 6px;
  font-size: 0.8rem;
}

.residente-messages {
  min-height: 0;
}

.residente-mic-rec {
  animation: residente-pulse 1.2s ease-in-out infinite;
}

@keyframes residente-pulse {
  0%, 100% { opacity: 1; }
  50% { opacity: 0.45; }
}
</style>
