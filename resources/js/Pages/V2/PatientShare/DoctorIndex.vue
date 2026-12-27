<script setup>
import { Head, router } from '@inertiajs/vue3'
import LayoutV2 from '@/Layouts/LayoutV2.vue'
import EmptyState from '@/Components/V2/EmptyState.vue'
import { useSnackbar } from '@/composables/useSnackbar'
import { useLocale } from '@/composables/useLocale'

const { tr, trEn } = useLocale()

const props = defineProps({
  shares: { type: Object, required: true },
  pendingInvitations: { type: Array, default: () => [] },
})

const snackbar = useSnackbar()

const categoryLabels = {
  diagnoses: tr('Diagnosticos'),
  studies: tr('Estudios'),
  prescriptions: trEn('portal')('Recetas'),
  antecedents: tr('Antecedentes'),
  study_links: tr('Enlaces'),
  orders: tr('Solicitudes'),
}

function getCategoryLabels(categories) {
  if (!categories || !Array.isArray(categories)) return []
  return categories.map((cat) => categoryLabels[cat] || cat)
}

function formatDate(date) {
  if (!date) return '-'
  return new Date(date).toLocaleDateString('es-MX', {
    year: 'numeric',
    month: 'short',
    day: 'numeric',
  })
}

function viewPatientInfo(share) {
  router.get(route('patient-share.access', share.share_token))
}

function acceptInvitation(share) {
  router.post(route('patient-share.accept', share.id), {}, {
    preserveScroll: true,
    onSuccess: () => snackbar.showSuccess(tr('Invitacion aceptada correctamente')),
  })
}
</script>

<template>
  <LayoutV2>
    <Head title="Pacientes Compartidos" />
    <template #title>Pacientes Compartidos</template>

    <div class="mb-6">
      <h1 class="text-h5 font-weight-bold">Informacion de Pacientes Compartida</h1>
      <p class="text-body-2 text-medium-emphasis mt-1">
        Pacientes que han compartido su informacion medica contigo
      </p>
    </div>

    <!-- Pending Invitations -->
    <v-card
      v-if="pendingInvitations && pendingInvitations.length > 0"
      rounded="xl"
      elevation="0"
      border
      class="mb-4"
      color="warning"
      variant="tonal"
    >
      <v-card-title class="text-subtitle-1 font-weight-bold">
        <v-icon icon="mdi-email-outline" class="mr-2" />
        Invitaciones Pendientes
      </v-card-title>
      <v-card-text class="pa-4">
        <div class="d-flex flex-column ga-3">
          <v-card
            v-for="invite in pendingInvitations"
            :key="invite.id"
            rounded="lg"
            variant="outlined"
            class="pa-4"
          >
            <div class="d-flex justify-space-between align-center">
              <div>
                <div class="font-weight-medium">
                  {{ invite.patient?.first_name }} {{ invite.patient?.paternal_last_name }}
                </div>
                <div class="text-body-2 text-medium-emphasis mt-1">
                  Quiere compartir: {{ getCategoryLabels(invite.shared_categories).join(', ') }}
                </div>
                <div v-if="invite.message" class="text-body-2 font-italic mt-1">
                  "{{ invite.message }}"
                </div>
              </div>
              <v-btn
                color="success"
                variant="flat"
                prepend-icon="mdi-check"
                @click="acceptInvitation(invite)"
              >
                Aceptar
              </v-btn>
            </div>
          </v-card>
        </div>
      </v-card-text>
    </v-card>

    <!-- Active Shares -->
    <v-card rounded="xl" elevation="0" border>
      <v-card-title class="text-subtitle-1 font-weight-bold">Accesos Activos</v-card-title>
      <v-card-text class="pa-4">
        <EmptyState
          v-if="!shares.data || shares.data.length === 0"
          icon="mdi-inbox-outline"
          title="Sin pacientes compartidos"
          subtitle="No tienes pacientes que hayan compartido su informacion contigo."
        />

        <v-table v-else hover>
          <thead>
            <tr>
              <th>Paciente</th>
              <th>Informacion Compartida</th>
              <th>Compartido Desde</th>
              <th>Expira</th>
              <th>Acciones</th>
            </tr>
          </thead>
          <tbody>
            <tr v-for="share in shares.data" :key="share.id">
              <td>
                <div class="d-flex align-center ga-3 py-2">
                  <v-avatar color="primary" size="40">
                    <span class="text-body-1 font-weight-bold text-white">
                      {{ share.patient?.first_name?.charAt(0) || '?' }}
                    </span>
                  </v-avatar>
                  <div>
                    <div class="font-weight-medium">
                      {{ share.patient?.first_name }} {{ share.patient?.paternal_last_name }}
                    </div>
                    <div class="text-caption text-medium-emphasis">
                      {{ share.patient?.email }}
                    </div>
                  </div>
                </div>
              </td>
              <td>
                <div class="d-flex flex-wrap ga-1">
                  <v-chip
                    v-for="cat in getCategoryLabels(share.shared_categories)"
                    :key="cat"
                    size="small"
                    color="info"
                    variant="tonal"
                  >
                    {{ cat }}
                  </v-chip>
                </div>
              </td>
              <td>{{ formatDate(share.accepted_at) }}</td>
              <td>
                <span v-if="share.expires_at">{{ formatDate(share.expires_at) }}</span>
                <span v-else class="text-medium-emphasis">Sin expiracion</span>
              </td>
              <td>
                <v-btn
                  size="small"
                  variant="flat"
                  color="primary"
                  prepend-icon="mdi-eye"
                  @click="viewPatientInfo(share)"
                >
                  Ver
                </v-btn>
              </td>
            </tr>
          </tbody>
        </v-table>
      </v-card-text>
    </v-card>
  </LayoutV2>
</template>
