<script setup>
// El Acompañante — espacio de apoyo emocional del paciente.
// Deliberadamente SIN adjuntos, drafts ni voz: solo conversación, consentimiento
// explícito y tarjeta de crisis. La compuerta determinista vive en el backend;
// esta UI garantiza que la tarjeta de líneas SIEMPRE se vea cuando llegue.
import { ref, computed, nextTick, watch } from 'vue';
import { usePage } from '@inertiajs/vue3';
import axios from 'axios';
import { marked } from 'marked';
import DOMPurify from 'dompurify';

marked.setOptions({ breaks: true });
function renderMarkdown(text) {
  return DOMPurify.sanitize(marked.parse(text || ''));
}

import { activeAssistantDrawer } from '@/composables/useAssistantDrawers';
import { useT } from '@/i18n';
import { useLocale } from '@/composables/useLocale';

const { tr } = useLocale();

const page = usePage();
const { t } = useT();
const user = computed(() => page.props.auth?.user || null);
const enabled = computed(() => Boolean(user.value?.acompanante_enabled));

const open = ref(false);
const input = ref('');
const sending = ref(false);
const messages = ref([]);
const credits = ref(null);       // saldo de créditos Exclie (null = desconocido)
const creditsExhausted = ref(false);
const messagesEl = ref(null);

// Consentimiento (el backend responde 428 hasta que exista)
const needsConsent = ref(false);
const consentDisclaimer = ref('');
const consenting = ref(false);
const pendingMessage = ref('');

// localStorage POR USUARIO: el hilo sobrevive refresh, pérdida de señal y
// cierre del navegador (caso transporte público). El historial real vive en
// el servidor; aquí solo persiste el id de conversación.
function storageKey() {
  return `acompanante.cid.${user.value?.id || 'anon'}`;
}

// Disclaimer periódico: la coletilla ya NO viene del modelo; la UI la muestra
// bajo cada 4.º mensaje del asistente (menos intrusivo, determinista).
let assistantReplies = 0;

// Compartir mi chat (enlace firmado 7 días, puede generar varios)
const shareDialog = ref(false);
const shareUrl = ref('');
const shareExpiry = ref('');
const sharing = ref(false);

async function generateShareLink() {
  if (sharing.value || !conversationId()) return;
  sharing.value = true;
  try {
    const { data } = await axios.post(route('v2.acompanante.share'), {
      conversation_id: conversationId(),
    });
    shareUrl.value = data.url;
    shareExpiry.value = data.expires_at;
  } catch (e) {
    shareUrl.value = '';
    shareExpiry.value = '';
    messages.value.push({ role: 'assistant', text: '', error: e.response?.data?.message || t('acomp.err_link') });
  } finally {
    sharing.value = false;
  }
}

async function copyShareLink() {
  try { await navigator.clipboard.writeText(shareUrl.value); } catch { /* sin permiso de clipboard */ }
}

function whatsappShare() {
  const msg = t('acomp.share_wa_msg') + shareUrl.value;
  window.open('https://wa.me/?text=' + encodeURIComponent(msg), '_blank', 'noopener');
}

function conversationId() {
  const current = localStorage.getItem(storageKey());
  if (current) return current;
  // migración: versiones previas guardaban en sessionStorage sin usuario
  const legacy = sessionStorage.getItem('acompanante.cid');
  if (legacy) {
    localStorage.setItem(storageKey(), legacy);
    sessionStorage.removeItem('acompanante.cid');
    return legacy;
  }
  return null;
}

function newConversation() {
  localStorage.removeItem(storageKey());
  messages.value = [];
  assistantReplies = 0;
}

// Restaura el hilo desde el servidor (refresh / reconexión).
const historyLoaded = ref(false);
async function loadHistory() {
  if (historyLoaded.value) return;
  historyLoaded.value = true;
  const cid = conversationId();
  if (!cid || messages.value.length) return;
  try {
    const { data } = await axios.get(route('v2.acompanante.history'), { params: { conversation_id: cid } });
    const msgs = (data.messages || []).map((m) => ({ role: m.role, text: m.text, crisisCard: null, error: null }));
    if (msgs.length) {
      messages.value = msgs;
      assistantReplies = msgs.filter((m) => m.role === 'assistant').length;
      scrollDown();
    }
  } catch {
    // conversación inexistente o ajena: empezar limpio
    localStorage.removeItem(storageKey());
  }
}

// Chats previos: lista simple, sin tecnicismos. Tocar uno = seguir esa plática.
const prevChatsDialog = ref(false);
const prevChats = ref([]);
const loadingPrevChats = ref(false);

async function openPrevChats() {
  prevChatsDialog.value = true;
  loadingPrevChats.value = true;
  try {
    const { data } = await axios.get(route('v2.acompanante.conversations'));
    prevChats.value = data.conversations || [];
  } catch {
    prevChats.value = [];
  } finally {
    loadingPrevChats.value = false;
  }
}

async function openPrevChat(id) {
  prevChatsDialog.value = false;
  localStorage.setItem(storageKey(), id);
  messages.value = [];
  assistantReplies = 0;
  historyLoaded.value = false;
  await loadHistory();
}

function fmtChatDate(dt) {
  if (!dt) return '';
  return new Date(dt.replace(' ', 'T') + 'Z').toLocaleString(undefined, { dateStyle: 'medium', timeStyle: 'short' });
}

// FABs ocultos mientras el chat está abierto + restaurar historial al abrir.
watch(open, (v) => {
  if (v) {
    activeAssistantDrawer.value = 'acompanante';
    loadHistory();
  } else if (activeAssistantDrawer.value === 'acompanante') {
    activeAssistantDrawer.value = null;
  }
});

function scrollDown() {
  nextTick(() => {
    if (messagesEl.value) messagesEl.value.scrollTop = messagesEl.value.scrollHeight;
  });
}

const suggestions = computed(() => [t('acomp.sug1'), t('acomp.sug2'), t('acomp.sug3')]);

function suggest(text) {
  input.value = text;
  send();
}

async function acceptConsent() {
  if (consenting.value) return;
  consenting.value = true;
  try {
    await axios.post(route('v2.acompanante.consent'));
    needsConsent.value = false;
    // Reintenta el mensaje que quedó pendiente al topar con el 428
    if (pendingMessage.value) {
      input.value = pendingMessage.value;
      pendingMessage.value = '';
      await send();
    }
  } catch (e) {
    messages.value.push({ role: 'assistant', text: '', error: e.response?.data?.message || t('acomp.err_consent') });
  } finally {
    consenting.value = false;
    scrollDown();
  }
}

async function send() {
  const text = input.value.trim();
  if (!text || sending.value) return;

  input.value = '';
  sending.value = true;
  messages.value.push({ role: 'user', text });
  const assistant = { role: 'assistant', text: '', crisisCard: null, error: null };
  messages.value.push(assistant);
  scrollDown();

  try {
    const xsrf = decodeURIComponent(
      (document.cookie.match(/XSRF-TOKEN=([^;]+)/) || [])[1] || '',
    );

    const res = await fetch(route('v2.residente.chat'), {
      method: 'POST',
      credentials: 'same-origin',
      headers: {
        'Content-Type': 'application/json',
        'Accept': 'text/event-stream, application/json',
        'X-XSRF-TOKEN': xsrf,
      },
      body: JSON.stringify({
        message: text,
        scope: 'psicologico',
        conversation_id: conversationId(),
      }),
    });

    // 402 = créditos agotados (crisis nunca llega aquí)
    if (res.status === 402) {
      const body = await res.json().catch(() => ({}))
      creditsExhausted.value = true
      credits.value = body.balance ?? 0
      assistant.text = ''
      assistant.error = body.message || tr('Se te agotaron tus créditos Exclie.')
      messages.value.splice(messages.value.length - 1, 1) // quita burbuja vacía
      messages.value.push({ role: 'assistant', text: '', error: assistant.error })
      return
    }

    // 428 = falta consentimiento: mostrar pantalla y guardar el mensaje
    if (res.status === 428) {
      const body = await res.json().catch(() => ({}));
      consentDisclaimer.value = body.disclaimer || '';
      needsConsent.value = true;
      pendingMessage.value = text;
      // retira la burbuja vacía del asistente y el mensaje del usuario (se reenviará)
      messages.value.splice(messages.value.length - 2, 2);
      return;
    }

    if (!res.ok) {
      const body = await res.json().catch(() => ({}));
      throw new Error(body.message || tr`Error ${res.status}`);
    }

    const contentType = res.headers.get('Content-Type') || '';

    // CRISIS: respuesta síncrona JSON con la tarjeta de líneas. Se pinta
    // SIEMPRE, venga lo que venga en reply.
    if (contentType.includes('application/json')) {
      const data = await res.json();
      if (data.conversation_id) localStorage.setItem(storageKey(), data.conversation_id);
      assistant.text = data.reply || '';
      if (data.crisis) assistant.crisisCard = data.card || null;
      if (data.credits !== undefined) credits.value = data.credits;
      assistant.showDisclaimer = (++assistantReplies % 4) === 0;
      return;
    }

    // Streaming SSE normal (no crisis)
    const cid = res.headers.get('X-Conversation-Id');
    if (cid) localStorage.setItem(storageKey(), cid);
    const bal = res.headers.get('X-Credits');
    if (bal !== null) credits.value = parseFloat(bal);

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
            assistant.error = event.message || tr('Hubo un problema. Intenta de nuevo.');
          }
        } catch { /* evento no-JSON: ignorar */ }
      }
    }

    if (!assistant.text && !assistant.error) {
      assistant.error = t('acomp.err_no_reply');
    }
    if (assistant.text) assistant.showDisclaimer = (++assistantReplies % 4) === 0;
  } catch (e) {
    assistant.error = e.message || t('acomp.err_connect');
  } finally {
    sending.value = false;
    scrollDown();
  }
}

function telHref(phone) {
  return `tel:${String(phone || '').replace(/\s+/g, '')}`;
}
</script>

<template>
  <div v-if="user && enabled">
    <!-- FAB propio, arriba del FAB del MIP -->
    <v-btn
      icon
      size="large"
      color="deep-purple"
      elevation="6"
      v-show="!activeAssistantDrawer"
      class="acompanante-fab"
      aria-label="Abrir Acompañante"
      @click="open = !open"
    >
      <v-icon>mdi-hand-heart</v-icon>
    </v-btn>

    <v-navigation-drawer
      v-model="open"
      location="right"
      temporary
      width="430"
      class="acompanante-drawer"
    >
      <div class="d-flex flex-column fill-height">
        <!-- Header -->
        <div class="d-flex align-center pa-3 ga-2">
          <v-icon color="deep-purple">mdi-hand-heart</v-icon>
          <div class="flex-grow-1">
            <div class="text-subtitle-1 font-weight-bold">{{ t('acomp.name') }}</div>
            <v-chip size="x-small" variant="tonal" color="deep-purple">{{ t('acomp.chip') }}</v-chip>
            <v-chip v-if="credits !== null" size="x-small" variant="text" :color="credits > 20 ? 'success' : 'warning'" :title="t('acomp.credits_hint')">
              <v-icon start size="12">mdi-lightning-bolt</v-icon>{{ Math.max(0, Math.round(credits)) }}
            </v-chip>
          </div>
          <v-btn icon="mdi-history" variant="text" size="small" :title="t('acomp.tooltip_history')" @click="openPrevChats" />
          <v-btn icon="mdi-share-variant" variant="text" size="small" :title="t('acomp.tooltip_share')" :disabled="!messages.length" @click="shareDialog = true; shareUrl = ''" />
          <v-btn icon="mdi-plus" variant="text" size="small" :title="t('acomp.tooltip_new')" @click="newConversation" />
          <v-btn icon="mdi-close" variant="text" size="small" @click="open = false" />
        </div>
        <v-divider />

        <!-- Pantalla de consentimiento (bloquea el chat hasta aceptar) -->
        <div v-if="needsConsent" class="flex-grow-1 overflow-y-auto pa-5">
          <div class="text-center mb-4">
            <v-icon size="44" color="deep-purple" class="mb-2">mdi-hand-heart</v-icon>
            <div class="text-h6">{{ t('acomp.consent_title') }}</div>
          </div>
          <div class="text-body-2 mb-3">
            {{ t('acomp.consent_intro') }}
          </div>
          <ul class="text-body-2 pl-4 mb-3 acompanante-consent-list">
            <li>{{ t('acomp.consent_b1') }}</li>
            <li>{{ t('acomp.consent_b2') }}</li>
            <li>{{ t('acomp.consent_b3') }}</li>
            <li>{{ t('acomp.consent_b4') }}</li>
          </ul>
          <div v-if="consentDisclaimer" class="text-caption text-medium-emphasis mb-4">{{ consentDisclaimer }}</div>
          <v-btn
            block
            color="deep-purple"
            variant="flat"
            :loading="consenting"
            @click="acceptConsent"
          >
            {{ t('acomp.consent_accept') }}
          </v-btn>
          <v-btn block variant="text" class="mt-2" @click="open = false">{{ t('acomp.consent_later') }}</v-btn>
        </div>

        <!-- Mensajes -->
        <div v-else ref="messagesEl" class="flex-grow-1 overflow-y-auto pa-3 acompanante-messages">
          <div v-if="!messages.length" class="text-center text-medium-emphasis mt-8">
            <v-icon size="44" color="deep-purple" class="mb-2">mdi-hand-heart</v-icon>
            <div class="text-body-2 px-6">
              {{ t('acomp.greeting') }}
            </div>
            <div class="text-caption text-medium-emphasis px-6 mt-3">
              {{ t('acomp.connection_note') }}
            </div>
            <div class="d-flex flex-wrap justify-center ga-1 mt-4 px-4">
              <v-chip
                v-for="s in suggestions"
                :key="s"
                size="small"
                variant="tonal"
                color="deep-purple"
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
              :color="m.role === 'user' ? 'deep-purple' : 'surface-variant'"
              :class="m.role === 'user' ? 'text-white' : ''"
              class="pa-3 rounded-lg acompanante-bubble"
              max-width="85%"
            >
              <div v-if="m.text && m.role === 'assistant'" class="text-body-2 acompanante-md" v-html="renderMarkdown(m.text)" />
              <div v-else-if="m.text" class="text-body-2 acompanante-text">{{ m.text }}</div>
              <div v-if="m.role === 'assistant' && sending && i === messages.length - 1 && !m.text && !m.error" class="d-flex ga-1 py-1">
                <v-progress-circular indeterminate size="14" width="2" color="deep-purple" />
                <span class="text-caption text-medium-emphasis">{{ t('acomp.thinking') }}</span>
              </div>

              <!-- TARJETA DE CRISIS: líneas de ayuda humanas, siempre visibles -->
              <v-card
                v-if="m.crisisCard"
                variant="tonal"
                color="deep-purple"
                class="mt-3 acompanante-crisis-card"
                rounded="lg"
              >
                <v-card-text>
                  <div class="d-flex align-center ga-2 mb-2">
                    <v-icon>mdi-heart</v-icon>
                    <span class="text-subtitle-2 font-weight-bold">{{ t('acomp.crisis_title') }}</span>
                  </div>
                  <div class="text-body-2 mb-3">{{ m.crisisCard.message }}</div>
                  <div v-for="(h, j) in m.crisisCard.helplines" :key="j" class="mb-2">
                    <v-btn
                      v-if="h.phone"
                      block
                      size="large"
                      color="deep-purple"
                      variant="flat"
                      :href="telHref(h.phone)"
                      prepend-icon="mdi-phone"
                    >
                      {{ h.name }} · {{ h.phone }}
                    </v-btn>
                    <v-btn
                      v-else-if="h.url"
                      block
                      size="small"
                      variant="outlined"
                      :href="h.url"
                      target="_blank"
                      rel="noopener"
                    >
                      {{ h.name }}
                    </v-btn>
                    <div v-if="h.available" class="text-caption text-center text-medium-emphasis">{{ h.available }}</div>
                  </div>
                </v-card-text>
              </v-card>

              <v-alert v-if="m.error" type="warning" variant="tonal" density="compact" class="mt-2 text-body-2">
                {{ m.error }}
              </v-alert>
              <div v-if="m.showDisclaimer" class="text-caption text-medium-emphasis mt-2">
                {{ t('acomp.periodic_disclaimer') }}
              </div>
            </v-sheet>
          </div>
        </div>

        <!-- Input + disclaimer PERSISTENTE -->
        <template v-if="!needsConsent">
          <v-divider />
          <div class="pa-3">
            <v-textarea
              v-model="input"
              rows="1"
              auto-grow
              max-rows="4"
              variant="outlined"
              density="compact"
              hide-details
              :placeholder="t('acomp.input_placeholder')"
              :disabled="sending"
              @keydown.enter.exact.prevent="send"
            >
              <template #append-inner>
                <v-btn
                  icon="mdi-send"
                  size="small"
                  color="deep-purple"
                  variant="text"
                  :loading="sending"
                  :disabled="!input.trim()"
                  @click="send"
                />
              </template>
            </v-textarea>
            <div class="text-caption text-medium-emphasis text-center mt-1 acompanante-disclaimer">
              {{ t('acomp.footer_line1') }}
              <br>{{ t('acomp.footer_crisis') }} <a href="tel:8009112000" class="text-deep-purple font-weight-medium">Línea de la Vida 800 911 2000</a> · <a href="tel:911" class="text-deep-purple font-weight-medium">911</a>
            </div>
          </div>
        </template>
      </div>

      <!-- Mis pláticas anteriores -->
      <v-dialog v-model="prevChatsDialog" max-width="440">
        <v-card rounded="xl">
          <v-card-title class="d-flex align-center ga-2 text-subtitle-1">
            <v-icon color="deep-purple">mdi-history</v-icon>
            {{ t('acomp.prev_title') }}
          </v-card-title>
          <v-card-text class="pt-0">
            <div v-if="loadingPrevChats" class="text-center py-4">
              <v-progress-circular indeterminate color="deep-purple" size="24" />
            </div>
            <v-list v-else-if="prevChats.length" lines="two" density="compact">
              <v-list-item
                v-for="c in prevChats"
                :key="c.id"
                rounded="lg"
                @click="openPrevChat(c.id)"
              >
                <v-list-item-title class="text-body-2">{{ c.preview || t('acomp.prev_fallback') }}</v-list-item-title>
                <v-list-item-subtitle>{{ fmtChatDate(c.created_at) }} · {{ c.messages }} {{ t('acomp.prev_messages') }}</v-list-item-subtitle>
                <template #append>
                  <v-icon size="18" color="deep-purple">mdi-chevron-right</v-icon>
                </template>
              </v-list-item>
            </v-list>
            <div v-else class="text-body-2 text-medium-emphasis py-2">
              {{ t('acomp.prev_empty') }}
            </div>
            <div class="text-caption text-medium-emphasis mt-2">
              {{ t('acomp.prev_note') }}
            </div>
          </v-card-text>
          <v-card-actions class="pt-0">
            <v-spacer />
            <v-btn variant="text" @click="prevChatsDialog = false">{{ t('acomp.close') }}</v-btn>
          </v-card-actions>
        </v-card>
      </v-dialog>

      <!-- Compartir mi chat -->
      <v-dialog v-model="shareDialog" max-width="480">
        <v-card rounded="xl">
          <v-card-title class="d-flex align-center ga-2 text-subtitle-1">
            <v-icon color="deep-purple">mdi-share-variant</v-icon>
            {{ t('acomp.share_title') }}
          </v-card-title>
          <v-card-text>
            <p class="text-body-2 mb-3">{{ t('acomp.share_body') }}</p>
            <ul class="text-caption text-medium-emphasis pl-4 mb-4">
              <li>{{ t('acomp.share_p1') }}</li>
              <li>{{ t('acomp.share_p2') }}</li>
              <li>{{ t('acomp.share_p3') }}</li>
            </ul>

            <template v-if="shareUrl">
              <v-text-field :model-value="shareUrl" readonly variant="outlined" density="compact" hide-details class="mb-2" @focus="$event.target.select()" />
              <div class="d-flex ga-2">
                <v-btn size="small" variant="tonal" color="deep-purple" prepend-icon="mdi-content-copy" @click="copyShareLink">{{ t('acomp.share_copy') }}</v-btn>
                <v-btn size="small" variant="tonal" color="success" prepend-icon="mdi-whatsapp" @click="whatsappShare">WhatsApp</v-btn>
                <v-spacer />
                <v-btn size="small" variant="text" :loading="sharing" @click="generateShareLink">{{ t('acomp.share_other') }}</v-btn>
              </div>
              <div class="text-caption text-medium-emphasis mt-2">{{ t('acomp.share_valid') }}</div>
            </template>
            <v-btn v-else block color="deep-purple" variant="flat" :loading="sharing" @click="generateShareLink">
              {{ t('acomp.share_generate') }}
            </v-btn>
          </v-card-text>
          <v-card-actions class="pt-0">
            <v-spacer />
            <v-btn variant="text" @click="shareDialog = false">{{ t('acomp.close') }}</v-btn>
          </v-card-actions>
        </v-card>
      </v-dialog>
    </v-navigation-drawer>
  </div>
</template>

<style scoped>
.acompanante-fab {
  position: fixed;
  bottom: 88px; /* arriba del FAB del MIP/Residente (bottom: 24px) */
  right: 24px;
  z-index: 1005;
}

.acompanante-drawer {
  z-index: 1007; /* sobre el drawer del Residente (1006) */
}

.acompanante-text {
  white-space: pre-wrap;
  word-break: break-word;
}

.acompanante-md :deep(p) {
  margin-bottom: 6px;
}

.acompanante-md :deep(ul),
.acompanante-md :deep(ol) {
  padding-left: 18px;
  margin-bottom: 6px;
}

.acompanante-messages {
  min-height: 0;
}

.acompanante-consent-list li {
  margin-bottom: 8px;
}

.acompanante-crisis-card {
  border-left: 4px solid rgb(var(--v-theme-deep-purple, 103, 58, 183));
}

.acompanante-disclaimer a {
  text-decoration: none;
}
</style>
