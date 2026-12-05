<script setup>
defineProps({
  metrics: { type: Object, required: true },
  userName: { type: String, required: true },
})
</script>

<template>
  <v-card flat color="grey-lighten-5" class="pa-4 ma-2">

    <div class="text-overline text-medium-emphasis mb-2">
      Actividad — {{ userName }}
    </div>

    <v-card variant="outlined" class="mb-3">
      <v-card-title class="text-caption text-uppercase pa-3">
        <v-icon size="small" class="mr-1">mdi-cog-outline</v-icon>
        Operaciones
      </v-card-title>

      <v-divider />

      <v-card-text class="pa-3">

        <div class="text-caption text-medium-emphasis mb-1">
          Actividad de sesión
        </div>
        <v-row dense class="mb-3">
          <v-col cols="12" sm="4">
            <div class="text-caption">Último login</div>
            <div class="text-body-2 font-weight-medium">
              {{ metrics.last_login_human || '—' }}
            </div>
          </v-col>
          <v-col cols="12" sm="4">
            <div class="text-caption">Logins 30d</div>
            <div class="text-body-2 font-weight-medium">
              {{ metrics.logins_30d }}
            </div>
          </v-col>
          <v-col cols="12" sm="4">
            <div class="text-caption">Días activos 30d</div>
            <div class="text-body-2 font-weight-medium">
              {{ metrics.active_days_30d }} / 30
            </div>
          </v-col>
        </v-row>

        <v-divider class="my-2" />

        <div class="text-caption text-medium-emphasis mb-1">
          Productividad clínica
        </div>
        <v-row dense>
          <v-col cols="12" sm="4">
            <div class="text-caption">Total consultas</div>
            <div class="text-body-2 font-weight-medium">
              {{ metrics.total_consultations }}
            </div>
          </v-col>
          <v-col cols="12" sm="4">
            <div class="text-caption">Consultas 30d</div>
            <div class="text-body-2 font-weight-medium">
              {{ metrics.consultations_30d }}
            </div>
          </v-col>
          <v-col cols="12" sm="4">
            <div class="text-caption">Primera consulta</div>
            <div class="text-body-2 font-weight-medium">
              {{ metrics.first_consultation_formatted || 'Sin activar' }}
            </div>
          </v-col>
          <v-col cols="12" sm="4">
            <div class="text-caption">Pacientes</div>
            <div class="text-body-2 font-weight-medium">
              {{ metrics.patients_count }}
            </div>
          </v-col>
          <v-col cols="12" sm="4">
            <div class="text-caption">Médicos en red</div>
            <div class="text-body-2 font-weight-medium">
              {{ metrics.team_members_count }}
            </div>
          </v-col>
          <v-col cols="12" sm="4">
            <div class="text-caption">WhatsApp</div>
            <div class="text-body-2 font-weight-medium">
              <v-btn
                v-if="metrics.whatsapp_url"
                :href="metrics.whatsapp_url"
                target="_blank"
                rel="noopener"
                size="x-small"
                variant="tonal"
                color="success"
                prepend-icon="mdi-whatsapp"
                append-icon="mdi-open-in-new"
              >
                {{ metrics.mobile_phone }}
              </v-btn>
              <span v-else class="text-disabled">—</span>
            </div>
          </v-col>
        </v-row>
      </v-card-text>
    </v-card>

  </v-card>
</template>
