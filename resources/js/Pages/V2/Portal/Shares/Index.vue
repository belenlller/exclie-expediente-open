<script setup>
import { ref, computed } from 'vue'
import { Head, useForm, router } from '@inertiajs/vue3'
import LayoutV2 from '@/Layouts/LayoutV2.vue'
import EmptyState from '@/Components/V2/EmptyState.vue'
import { useSnackbar } from '@/composables/useSnackbar'
import { useConfirmDialog } from '@/composables/useConfirmDialog'
import { useLocale } from '@/composables/useLocale'

const { tr } = useLocale()

const props = defineProps({
  patient: { type: Object, required: true },
  shares: { type: Object, required: true },
  stats: { type: Object, default: () => ({}) },
  categories: { type: Object, default: () => ({}) },
})

const snackbar = useSnackbar()
const confirm = useConfirmDialog()
const showCreateDialog = ref(false)
const showShareDialog = ref(false)
const selectedShare = ref(null)

const form = useForm({
  doctor_email: '',
  doctor_name: '',
  doctor_phone: '',
  shared_categories: [],
  message: '',
  expires_in_days: null,
})

const categoryOptions = computed(() =>
  Object.entries(props.categories).map(([value, label]) => ({ value, label })),
)

function getCategoryLabels(categories) {
  if (!categories || !Array.isArray(categories)) return []
  return categories.map((cat) => props.categories[cat] || cat)
}

function getStatusColor(status) {
  const colors = { pending: 'warning', active: 'success', revoked: 'error', expired: 'default' }
  return colors[status] || 'default'
}

function getStatusLabel(status) {
  const labels = { pending: tr('Pendiente'), active: tr('Activo'), revoked: tr('Revocado'), expired: tr('Expirado') }
  return labels[status] || status
}

function formatDate(date) {
  if (!date) return '-'
  return new Date(date).toLocaleDateString('es-MX', {
    year: 'numeric',
    month: 'short',
    day: 'numeric',
  })
}

function submitShare() {
  form.post(route('portal.patient-shares.store', props.patient.id), {
    onSuccess: (page) => {
      showCreateDialog.value = false
      form.reset()

      const share = page.props?.share
      if (share) {
        selectedShare.value = share
        showShareDialog.value = true
      }

      snackbar.showSuccess(tr('Informacion compartida correctamente'))
    },
  })
}

async function revokeShare(share) {
  const ok = await confirm.open(
    tr('Revocar acceso'),
    tr('¿Estas seguro de revocar este acceso? El medico ya no podra ver tu informacion.'),
  )
  if (!ok) return

  router.delete(route('portal.patient-shares.revoke', share.id), {
    preserveScroll: true,
    onSuccess: () => snackbar.showSuccess(tr('Acceso revocado')),
  })
}

function copyToClipboard(text) {
  navigator.clipboard.writeText(text)
  snackbar.showSuccess(tr('Enlace copiado al portapapeles'))
}

function openWhatsApp(url) {
  window.open(url, '_blank')
}

const statCards = computed(() => [
  { label: tr('Total Compartidos'), value: props.stats.total || 0, color: 'primary', icon: 'mdi-share-variant' },
  { label: tr('Activos'), value: props.stats.active || 0, color: 'success', icon: 'mdi-check-circle' },
  { label: tr('Pendientes'), value: props.stats.pending || 0, color: 'warning', icon: 'mdi-clock-outline' },
  { label: tr('Revocados'), value: props.stats.revoked || 0, color: 'error', icon: 'mdi-cancel' },
])
</script>

<template>
  <LayoutV2>
    <Head title="Compartidos" />
    <template #title>Compartir Informacion</template>

    <!-- Header -->
    <div class="d-flex justify-space-between align-center mb-6">
      <div>
        <h1 class="text-h5 font-weight-bold">Compartir mi Informacion Medica</h1>
        <p class="text-body-2 text-medium-emphasis mt-1">
          Comparte tu informacion con otros medicos de forma segura
        </p>
      </div>
      <v-btn
        color="primary"
        variant="flat"
        prepend-icon="mdi-share-variant"
        @click="showCreateDialog = true"
      >
        Nuevo Acceso
      </v-btn>
    </div>

    <!-- Info Card -->
    <v-alert type="info" variant="tonal" rounded="lg" class="mb-4" icon="mdi-information-outline">
      <div class="font-weight-bold mb-2">¿Como funciona?</div>
      <ul class="text-body-2" style="padding-left: 20px">
        <li>Selecciona que informacion quieres compartir (diagnosticos, estudios, recetas, etc.)</li>
        <li>Ingresa el correo o telefono del medico</li>
        <li>El medico recibira un enlace para acceder a tu informacion</li>
        <li>Puedes revocar el acceso en cualquier momento</li>
        <li><strong>Nota:</strong> Los datos completos de consultas NO se comparten, solo resumenes.</li>
      </ul>
    </v-alert>

    <!-- Stats Cards -->
    <v-row class="mb-4" dense>
      <v-col v-for="stat in statCards" :key="stat.label" cols="6" md="3">
        <v-card rounded="xl" elevation="0" border class="text-center pa-4">
          <v-avatar :color="stat.color" size="40" class="mb-2" variant="tonal">
            <v-icon :icon="stat.icon" />
          </v-avatar>
          <div class="text-h5 font-weight-bold" :class="`text-${stat.color}`">{{ stat.value }}</div>
          <div class="text-caption text-medium-emphasis">{{ stat.label }}</div>
        </v-card>
      </v-col>
    </v-row>

    <!-- Shares Table -->
    <v-card rounded="xl" elevation="0" border>
      <v-card-title class="text-subtitle-1 font-weight-bold">Accesos Compartidos</v-card-title>
      <v-card-text class="pa-4">
        <EmptyState
          v-if="!shares.data || shares.data.length === 0"
          icon="mdi-share-variant-outline"
          title="Sin accesos compartidos"
          subtitle="Aun no has compartido tu informacion con ningun medico."
        />

        <v-table v-else hover>
          <thead>
            <tr>
              <th>Medico</th>
              <th>Informacion Compartida</th>
              <th v-contexto:estatus>Estado</th>
              <th>Fecha</th>
              <th>Acciones</th>
            </tr>
          </thead>
          <tbody>
            <tr v-for="share in shares.data" :key="share.id">
              <td>
                <div class="py-2">
                  <div class="font-weight-medium">
                    {{ share.doctor?.name || share.doctor_name || 'Sin nombre' }}
                  </div>
                  <div class="text-caption text-medium-emphasis">
                    {{ share.doctor?.email || share.doctor_email || share.doctor_phone }}
                  </div>
                </div>
              </td>
              <td>
                <div class="d-flex flex-wrap ga-1">
                  <v-chip
                    v-for="cat in getCategoryLabels(share.shared_categories)"
                    :key="cat"
                    size="x-small"
                    color="info"
                    variant="tonal"
                  >
                    {{ cat }}
                  </v-chip>
                </div>
              </td>
              <td>
                <v-chip
                  size="small"
                  :color="getStatusColor(share.status)"
                  variant="flat"
                >
                  {{ getStatusLabel(share.status) }}
                </v-chip>
              </td>
              <td>
                <div class="text-body-2">
                  <div>{{ formatDate(share.created_at) }}</div>
                  <div v-if="share.expires_at" class="text-caption text-medium-emphasis">
                    Expira: {{ formatDate(share.expires_at) }}
                  </div>
                </div>
              </td>
              <td>
                <div class="d-flex ga-1">
                  <v-btn
                    v-if="share.status === 'pending'"
                    size="small"
                    variant="flat"
                    color="success"
                    icon="mdi-whatsapp"
                    @click="selectedShare = share; showShareDialog = true"
                  />
                  <v-btn
                    v-if="share.status !== 'revoked'"
                    size="small"
                    variant="outlined"
                    color="error"
                    icon="mdi-cancel"
                    @click="revokeShare(share)"
                  />
                </div>
              </td>
            </tr>
          </tbody>
        </v-table>
      </v-card-text>
    </v-card>

    <!-- Create Share Dialog -->
    <v-dialog v-model="showCreateDialog" max-width="600" persistent>
      <v-card rounded="xl">
        <v-card-title class="text-h6 font-weight-bold">
          Compartir Informacion Medica
        </v-card-title>
        <v-card-text>
          <v-form @submit.prevent="submitShare">
            <div class="d-flex flex-column ga-4">
              <v-row dense>
                <v-col cols="12" md="6">
                  <v-text-field
                    v-model="form.doctor_name"
                    label="Nombre del Medico"
                    placeholder="Dr. Juan Perez"
                    variant="outlined"
                  />
                </v-col>
                <v-col cols="12" md="6">
                  <v-text-field
                    v-model="form.doctor_email"
                    label="Correo Electronico"
                    type="email"
                    placeholder="doctor@ejemplo.com"
                    variant="outlined"
                  />
                </v-col>
              </v-row>

              <v-text-field
                v-model="form.doctor_phone"
                label="Telefono (WhatsApp)"
                placeholder="521234567890"
                variant="outlined"
                hint="Incluye codigo de pais (ej: 52 para Mexico)"
                persistent-hint
              />

              <div>
                <div class="text-subtitle-2 font-weight-medium mb-2">
                  ¿Que informacion deseas compartir?
                </div>
                <v-row dense>
                  <v-col
                    v-for="option in categoryOptions"
                    :key="option.value"
                    cols="12"
                    md="6"
                  >
                    <v-checkbox
                      v-model="form.shared_categories"
                      :label="option.label"
                      :value="option.value"
                      hide-details
                      density="compact"
                      color="primary"
                    />
                  </v-col>
                </v-row>
                <div v-if="form.errors.shared_categories" class="text-error text-caption mt-1">
                  {{ form.errors.shared_categories }}
                </div>
              </div>

              <v-text-field
                v-model.number="form.expires_in_days"
                label="Expiracion (dias)"
                type="number"
                variant="outlined"
                :min="1"
                :max="180"
                hint="Si lo dejas vacío, el acceso vence en 30 días (máximo 180)"
                persistent-hint
              />

              <v-textarea
                v-model="form.message"
                label="Mensaje para el Medico"
                variant="outlined"
                rows="3"
                placeholder="Hola Doctor, me gustaria compartir mi historial medico con usted..."
              />
            </div>
          </v-form>
        </v-card-text>
        <v-card-actions class="pa-4">
          <v-spacer />
          <v-btn variant="text" @click="showCreateDialog = false">Cancelar</v-btn>
          <v-btn
            color="primary"
            variant="flat"
            prepend-icon="mdi-share-variant"
            :loading="form.processing"
            @click="submitShare"
          >
            Compartir
          </v-btn>
        </v-card-actions>
      </v-card>
    </v-dialog>

    <!-- Share Link Dialog -->
    <v-dialog v-model="showShareDialog" max-width="500">
      <v-card v-if="selectedShare" rounded="xl">
        <v-card-title class="text-h6 font-weight-bold">Enlace de Acceso</v-card-title>
        <v-card-text>
          <v-alert type="success" variant="tonal" rounded="lg" class="mb-4">
            <div class="font-weight-medium">¡Acceso creado exitosamente!</div>
            <div class="text-body-2 mt-1">Comparte este enlace con tu medico:</div>
          </v-alert>

          <div class="mb-4">
            <div class="text-subtitle-2 font-weight-medium mb-1">Enlace de Acceso</div>
            <div class="d-flex ga-2">
              <v-text-field
                :model-value="selectedShare.share_url"
                variant="outlined"
                readonly
                density="compact"
                hide-details
              />
              <v-btn
                variant="outlined"
                icon="mdi-content-copy"
                @click="copyToClipboard(selectedShare.share_url)"
              />
            </div>
          </div>

          <div class="d-flex flex-column ga-2">
            <v-btn
              color="success"
              variant="flat"
              block
              prepend-icon="mdi-whatsapp"
              @click="openWhatsApp(selectedShare.whatsapp_url)"
            >
              Compartir por WhatsApp
            </v-btn>
            <v-btn
              variant="outlined"
              block
              prepend-icon="mdi-link"
              @click="copyToClipboard(selectedShare.share_url)"
            >
              Copiar Enlace
            </v-btn>
          </div>

          <v-alert
            v-if="selectedShare.doctor_exists"
            type="info"
            variant="tonal"
            rounded="lg"
            class="mt-4"
            density="compact"
            icon="mdi-check-circle"
          >
            El medico ya tiene cuenta en Exclie. El acceso se activo automaticamente.
          </v-alert>
        </v-card-text>
        <v-card-actions class="pa-4">
          <v-spacer />
          <v-btn variant="text" @click="showShareDialog = false">Cerrar</v-btn>
        </v-card-actions>
      </v-card>
    </v-dialog>
  </LayoutV2>
</template>
