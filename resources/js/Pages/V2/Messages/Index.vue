<script setup>
import { ref, onMounted, watch } from 'vue'
import { Head, useForm } from '@inertiajs/vue3'
import LayoutV2 from '@/Layouts/LayoutV2.vue'
import EmptyState from '@/Components/V2/EmptyState.vue'
import { useSnackbar } from '@/composables/useSnackbar'
import { useLocale } from '@/composables/useLocale'

const { tr } = useLocale()

const snackbar = useSnackbar()

const messages = ref([])
const loading = ref(false)
const loadingRecipients = ref(false)
const showComposeDialog = ref(false)
const users = ref([])
const activeTab = ref('inbox')

const form = useForm({
  receiver_id: null,
  subject: '',
  body: '',
})

function resetForm() {
  form.reset()
  form.clearErrors()
}

function refreshBell() {
  window.dispatchEvent(new CustomEvent('messages:refresh-notifications'))
}

async function fetchMessages() {
  loading.value = true
  try {
    const response = await window.axios.get(route('messages.inbox'), {
      params: { tab: activeTab.value === 'sent' ? 'sent' : 'inbox' },
    })
    messages.value = response.data.data
  } catch {
    snackbar.showError(tr('No se pudieron cargar los mensajes'))
  } finally {
    loading.value = false
  }
}

async function markAllAsRead() {
  try {
    await window.axios.post(route('messages.mark-all-read'))
    refreshBell()
  } catch {
    // silent
  }
}

async function openCompose() {
  showComposeDialog.value = true
  if (users.value.length > 0) return

  loadingRecipients.value = true
  try {
    const response = await window.axios.get(route('messages.recipients'))
    users.value = response.data.data ?? []
  } catch {
    snackbar.showError(tr('No se pudo cargar la lista de destinatarios'))
  } finally {
    loadingRecipients.value = false
  }
}

function ensureRecipientOption(message) {
  const recipientId = message?.sender_id ?? message?.sender?.id
  if (!recipientId) return null
  const existing = users.value.find((u) => u.id === recipientId)
  if (existing) return existing

  const fallback = {
    id: recipientId,
    name: message?.sender?.name || tr('Usuario'),
    display_name: message?.sender?.name || tr('Usuario'),
  }
  users.value.push(fallback)
  return fallback
}

async function replyToMessage(msg) {
  await openCompose()
  const isInbox = activeTab.value === 'inbox'
  const recipient = isInbox
    ? ensureRecipientOption(msg)
    : ensureRecipientOption({ sender_id: msg.receiver_id, sender: msg.receiver })
  if (!recipient) {
    snackbar.showWarning(tr('No se pudo identificar el destinatario para responder'))
    return
  }
  resetForm()
  form.receiver_id = recipient.id
  const subj = (msg?.subject || '').trim()
  form.subject = /^re:/i.test(subj) ? subj : `Re: ${subj || 'Mensaje'}`
}

async function composeNew() {
  await openCompose()
  resetForm()
}

function sendMessage() {
  if (!form.receiver_id) {
    snackbar.showWarning(tr('Selecciona un destinatario'))
    return
  }
  form.post(route('messages.store'), {
    onSuccess: () => {
      showComposeDialog.value = false
      fetchMessages()
      resetForm()
      refreshBell()
      snackbar.showSuccess(tr('Mensaje enviado'))
    },
    onError: () => snackbar.showError(tr('No se pudo enviar el mensaje')),
  })
}

function formatDate(dateString) {
  return new Date(dateString).toLocaleDateString('es-MX', {
    year: 'numeric', month: 'short', day: 'numeric', hour: '2-digit', minute: '2-digit',
  })
}

function contactName(msg) {
  if (activeTab.value === 'sent') {
    return msg.receiver?.name || tr('Destinatario')
  }
  return msg.sender?.name || tr('Sistema')
}

watch(activeTab, () => fetchMessages())

onMounted(() => {
  markAllAsRead().finally(() => fetchMessages())
})
</script>

<template>
  <Head title="Mensajes" />
  <LayoutV2>
    <template #title>Mensajes</template>

    <v-card rounded="xl" elevation="0" border>
      <v-card-title class="d-flex align-center ga-3 pa-4">
        <v-icon icon="mdi-email" color="primary" />
        <span class="text-h6">Mensajes</span>
        <v-spacer />
        <v-btn color="primary" variant="flat" prepend-icon="mdi-plus" rounded="lg" @click="composeNew">
          Nuevo Mensaje
        </v-btn>
      </v-card-title>

      <v-tabs v-model="activeTab" color="primary" class="px-4">
        <v-tab value="inbox" prepend-icon="mdi-inbox">Recibidos</v-tab>
        <v-tab value="sent" prepend-icon="mdi-send">Enviados</v-tab>
      </v-tabs>

      <v-divider />

      <v-card-text class="pa-4">
        <!-- Loading -->
        <div v-if="loading" class="d-flex justify-center py-8">
          <v-progress-circular indeterminate color="primary" />
        </div>

        <!-- Empty -->
        <EmptyState
          v-else-if="!messages.length"
          :icon="activeTab === 'sent' ? 'mdi-send-outline' : 'mdi-email-off-outline'"
          :title="activeTab === 'sent' ? 'No hay mensajes enviados' : 'No hay mensajes recibidos'"
          :subtitle="activeTab === 'sent' ? 'Los mensajes que envies apareceran aqui' : 'Los mensajes de tu equipo apareceran aqui'"
        />

        <!-- Messages List -->
        <div v-else class="d-flex flex-column ga-3">
          <v-card
            v-for="msg in messages"
            :key="msg.id"
            rounded="lg"
            :variant="activeTab === 'inbox' && !msg.read_at ? 'tonal' : 'outlined'"
            :color="activeTab === 'inbox' && !msg.read_at ? 'primary' : undefined"
            border
          >
            <v-card-text class="pa-4">
              <div class="d-flex justify-space-between align-center mb-2">
                <div class="d-flex align-center ga-2">
                  <v-icon size="small" :icon="activeTab === 'sent' ? 'mdi-arrow-right' : 'mdi-arrow-left'" />
                  <span class="font-weight-bold">{{ contactName(msg) }}</span>
                </div>
                <span class="text-caption text-medium-emphasis">{{ formatDate(msg.created_at) }}</span>
              </div>
              <div class="font-weight-medium mb-1">{{ msg.subject || 'Sin asunto' }}</div>
              <p class="text-body-2 text-medium-emphasis" style="white-space: pre-wrap;">{{ msg.body }}</p>
              <div class="d-flex justify-end mt-3">
                <v-btn
                  variant="outlined"
                  size="small"
                  prepend-icon="mdi-reply"
                  @click="replyToMessage(msg)"
                >
                  Responder
                </v-btn>
              </div>
            </v-card-text>
          </v-card>
        </div>
      </v-card-text>
    </v-card>

    <!-- Compose Dialog -->
    <v-dialog v-model="showComposeDialog" max-width="560" persistent>
      <v-card rounded="xl">
        <v-card-title class="text-h6 pa-4">Nuevo Mensaje</v-card-title>
        <v-divider />

        <v-card-text class="pa-4">
          <div class="d-flex flex-column ga-4">
            <v-select
              v-model="form.receiver_id"
              :items="users"
              item-title="display_name"
              item-value="id"
              label="Para"
              variant="outlined"
              :loading="loadingRecipients"
              :error-messages="form.errors.receiver_id"
              hint="Equipo del medico y Soporte."
              persistent-hint
            />

            <v-text-field
              v-model="form.subject"
              label="Asunto"
              variant="outlined"
              :error-messages="form.errors.subject"
            />

            <v-textarea
              v-model="form.body"
              label="Mensaje"
              variant="outlined"
              rows="5"
              :error-messages="form.errors.body"
            />
          </div>
        </v-card-text>

        <v-divider />
        <v-card-actions class="pa-4">
          <v-spacer />
          <v-btn variant="text" @click="showComposeDialog = false">Cancelar</v-btn>
          <v-btn
            color="primary"
            variant="flat"
            prepend-icon="mdi-send"
            :loading="form.processing"
            @click="sendMessage"
          >
            Enviar
          </v-btn>
        </v-card-actions>
      </v-card>
    </v-dialog>
  </LayoutV2>
</template>
