<script setup>
import { Head } from '@inertiajs/vue3'

const props = defineProps({
  patient: Object,
  diagnoses: Array,
  vital_signs: Object,
  medications: Array,
})

function printPage() {
  window.print()
}

const severityColor = {
  mild: 'warning',
  moderate: 'orange',
  severe: 'error',
}
</script>

<template>
  <Head title="Resumen Médico Compartido" />

  <v-app>
    <v-main class="bg-surface">
      <v-container class="py-8" style="max-width: 900px">
        <!-- Header -->
        <div class="d-flex align-center justify-space-between mb-6 no-print">
          <div class="d-flex align-center ga-3">
            <v-avatar color="primary" size="48">
              <v-icon icon="mdi-medical-bag" size="24" />
            </v-avatar>
            <div>
              <h1 class="text-h5 font-weight-bold">Resumen Médico</h1>
              <p class="text-body-2 text-medium-emphasis ma-0">
                Documento generado por Exclie EMR
              </p>
            </div>
          </div>
          <v-btn
            color="primary"
            variant="tonal"
            prepend-icon="mdi-printer"
            @click="printPage"
          >
            Imprimir
          </v-btn>
        </div>

        <!-- Print Header (solo visible al imprimir) -->
        <div class="print-only mb-4">
          <h1 class="text-h5 font-weight-bold">Resumen Médico — Exclie EMR</h1>
          <v-divider class="my-2" />
        </div>

        <!-- Patient Info -->
        <v-card rounded="xl" elevation="0" border class="mb-4">
          <v-card-title class="d-flex align-center ga-3 pa-4">
            <v-icon icon="mdi-account" color="primary" />
            <span class="text-h6">Datos del Paciente</span>
          </v-card-title>
          <v-divider />
          <v-card-text class="pa-4">
            <v-row>
              <v-col cols="12" sm="6" md="3">
                <p class="text-caption text-medium-emphasis mb-1">Nombre</p>
                <p class="text-body-1 font-weight-medium">{{ patient?.full_name || '—' }}</p>
              </v-col>
              <v-col cols="6" sm="3" md="3">
                <p class="text-caption text-medium-emphasis mb-1">Edad</p>
                <p class="text-body-1">{{ patient?.age ?? '—' }} años</p>
              </v-col>
              <v-col cols="6" sm="3" md="3">
                <p class="text-caption text-medium-emphasis mb-1">Sexo</p>
                <p class="text-body-1">{{ patient?.sex || '—' }}</p>
              </v-col>
              <v-col cols="6" sm="3" md="3">
                <p class="text-caption text-medium-emphasis mb-1">Tipo de Sangre</p>
                <p class="text-body-1">{{ patient?.blood_type || '—' }}</p>
              </v-col>
            </v-row>

            <!-- Alergias -->
            <div v-if="patient?.allergies?.length" class="mt-4">
              <p class="text-caption text-medium-emphasis mb-2">Alergias</p>
              <div class="d-flex flex-wrap ga-2">
                <v-chip
                  v-for="(allergy, i) in patient.allergies"
                  :key="i"
                  :color="severityColor[allergy.severity] || 'grey'"
                  variant="tonal"
                  size="small"
                >
                  <v-icon start icon="mdi-alert-circle" size="14" />
                  {{ allergy.allergen }}
                  <span v-if="allergy.allergy_type" class="ml-1 text-caption">({{ allergy.allergy_type }})</span>
                </v-chip>
              </div>
            </div>
            <div v-else class="mt-4">
              <p class="text-caption text-medium-emphasis">Sin alergias registradas</p>
            </div>
          </v-card-text>
        </v-card>

        <!-- Vital Signs -->
        <v-card v-if="vital_signs" rounded="xl" elevation="0" border class="mb-4">
          <v-card-title class="d-flex align-center ga-3 pa-4">
            <v-icon icon="mdi-heart-pulse" color="error" />
            <span class="text-h6">Últimos Signos Vitales</span>
            <v-spacer />
            <v-chip size="small" variant="tonal" color="primary">
              {{ vital_signs.date }}
            </v-chip>
          </v-card-title>
          <v-divider />
          <v-card-text class="pa-4">
            <v-row>
              <v-col cols="6" sm="4" md="3">
                <div class="text-center pa-3 rounded-lg bg-surface-variant">
                  <v-icon icon="mdi-weight-kilogram" color="primary" class="mb-1" />
                  <p class="text-h6 font-weight-bold">{{ vital_signs.weight_kg ?? '—' }}</p>
                  <p class="text-caption text-medium-emphasis">Peso (kg)</p>
                </div>
              </v-col>
              <v-col cols="6" sm="4" md="3">
                <div class="text-center pa-3 rounded-lg bg-surface-variant">
                  <v-icon icon="mdi-human-male-height" color="primary" class="mb-1" />
                  <p class="text-h6 font-weight-bold">{{ vital_signs.height_m ?? '—' }}</p>
                  <p class="text-caption text-medium-emphasis">Altura (m)</p>
                </div>
              </v-col>
              <v-col cols="6" sm="4" md="3">
                <div class="text-center pa-3 rounded-lg bg-surface-variant">
                  <v-icon icon="mdi-calculator" color="primary" class="mb-1" />
                  <p class="text-h6 font-weight-bold">{{ vital_signs.bmi ?? '—' }}</p>
                  <p class="text-caption text-medium-emphasis">IMC</p>
                </div>
              </v-col>
              <v-col cols="6" sm="4" md="3">
                <div class="text-center pa-3 rounded-lg bg-surface-variant">
                  <v-icon icon="mdi-water" color="info" class="mb-1" />
                  <p class="text-h6 font-weight-bold">{{ vital_signs.glucose_mg_dl ?? '—' }}</p>
                  <p class="text-caption text-medium-emphasis">Glucosa (mg/dl)</p>
                </div>
              </v-col>
              <v-col cols="6" sm="4" md="3">
                <div class="text-center pa-3 rounded-lg bg-surface-variant">
                  <v-icon icon="mdi-heart" color="error" class="mb-1" />
                  <p class="text-h6 font-weight-bold">{{ vital_signs.bp || '—' }}</p>
                  <p class="text-caption text-medium-emphasis">Presión Arterial</p>
                </div>
              </v-col>
              <v-col cols="6" sm="4" md="3">
                <div class="text-center pa-3 rounded-lg bg-surface-variant">
                  <v-icon icon="mdi-thermometer" color="warning" class="mb-1" />
                  <p class="text-h6 font-weight-bold">{{ vital_signs.temperature_c ?? '—' }}</p>
                  <p class="text-caption text-medium-emphasis">Temperatura (°C)</p>
                </div>
              </v-col>
              <v-col cols="6" sm="4" md="3">
                <div class="text-center pa-3 rounded-lg bg-surface-variant">
                  <v-icon icon="mdi-pulse" color="success" class="mb-1" />
                  <p class="text-h6 font-weight-bold">{{ vital_signs.pulse ?? '—' }}</p>
                  <p class="text-caption text-medium-emphasis">Pulso (bpm)</p>
                </div>
              </v-col>
            </v-row>
          </v-card-text>
        </v-card>

        <!-- Diagnoses -->
        <v-card rounded="xl" elevation="0" border class="mb-4">
          <v-card-title class="d-flex align-center ga-3 pa-4">
            <v-icon icon="mdi-clipboard-text" color="warning" />
            <span class="text-h6">Diagnósticos</span>
            <v-spacer />
            <v-chip size="small" variant="tonal">
              {{ diagnoses?.length || 0 }} registros
            </v-chip>
          </v-card-title>
          <v-divider />
          <v-card-text v-if="diagnoses?.length" class="pa-0">
            <v-table density="comfortable">
              <thead>
                <tr>
                  <th>Código CIE</th>
                  <th>Diagnóstico</th>
                  <th>Tipo</th>
                  <th>Fecha</th>
                </tr>
              </thead>
              <tbody>
                <tr v-for="(dx, i) in diagnoses" :key="i">
                  <td>
                    <v-chip size="x-small" variant="outlined" color="primary">
                      {{ dx.cie_code || dx.code || '—' }}
                    </v-chip>
                  </td>
                  <td class="font-weight-medium">{{ dx.name || dx.description || '—' }}</td>
                  <td>
                    <v-chip
                      size="x-small"
                      :color="dx.type === 'primary' ? 'primary' : 'secondary'"
                      variant="tonal"
                    >
                      {{ dx.type || '—' }}
                    </v-chip>
                  </td>
                  <td class="text-medium-emphasis">{{ dx.date || '—' }}</td>
                </tr>
              </tbody>
            </v-table>
          </v-card-text>
          <v-card-text v-else class="text-center py-8">
            <v-icon icon="mdi-clipboard-text-outline" size="48" color="disabled" class="mb-2" />
            <p class="text-body-2 text-medium-emphasis">Sin diagnósticos registrados</p>
          </v-card-text>
        </v-card>

        <!-- Active Medications -->
        <v-card rounded="xl" elevation="0" border class="mb-4">
          <v-card-title class="d-flex align-center ga-3 pa-4">
            <v-icon icon="mdi-pill" color="success" />
            <span class="text-h6">Medicamentos Activos</span>
            <v-spacer />
            <v-chip size="small" variant="tonal" color="info">
              Últimos 3 meses
            </v-chip>
          </v-card-title>
          <v-divider />
          <v-card-text v-if="medications?.length" class="pa-0">
            <v-table density="comfortable">
              <thead>
                <tr>
                  <th>Medicamento</th>
                  <th>Dosis</th>
                  <th>Frecuencia</th>
                  <th>Duración</th>
                  <th>Indicaciones</th>
                </tr>
              </thead>
              <tbody>
                <tr v-for="(med, i) in medications" :key="i">
                  <td class="font-weight-medium">{{ med.medication_name }}</td>
                  <td>{{ med.dosage || '—' }}</td>
                  <td>{{ med.frequency || '—' }}</td>
                  <td>{{ med.duration || '—' }}</td>
                  <td class="text-medium-emphasis" style="max-width: 200px">
                    {{ med.instructions || '—' }}
                  </td>
                </tr>
              </tbody>
            </v-table>
          </v-card-text>
          <v-card-text v-else class="text-center py-8">
            <v-icon icon="mdi-pill-off" size="48" color="disabled" class="mb-2" />
            <p class="text-body-2 text-medium-emphasis">Sin medicamentos activos recientes</p>
          </v-card-text>
        </v-card>

        <!-- Footer -->
        <div class="text-center mt-6 text-caption text-medium-emphasis">
          <p>Este documento fue generado automáticamente por Exclie EMR.</p>
          <p>La información contenida es confidencial y solo debe ser utilizada con fines médicos.</p>
        </div>
      </v-container>
    </v-main>
  </v-app>
</template>

<style scoped>
@media print {
  .no-print {
    display: none !important;
  }
  .print-only {
    display: block !important;
  }
  .v-card {
    border: 1px solid #ccc !important;
    break-inside: avoid;
  }
}

.print-only {
  display: none;
}
</style>
