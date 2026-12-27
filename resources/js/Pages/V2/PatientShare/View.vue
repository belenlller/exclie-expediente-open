<script setup>
import { computed } from 'vue'
import { Head } from '@inertiajs/vue3'
import LayoutV2 from '@/Layouts/LayoutV2.vue'
import { useLocale } from '@/composables/useLocale'

const { tr, trEn } = useLocale()

const props = defineProps({
  share: { type: Object, required: true },
  patient: { type: Object, required: true },
  categories: { type: Array, default: () => [] },
  diagnoses: { type: Array, default: () => [] },
  studies: { type: Array, default: () => [] },
  prescriptions: { type: Array, default: () => [] },
  antecedents: { type: Object, default: () => ({}) },
  study_links: { type: Array, default: () => [] },
  orders: { type: Array, default: () => [] },
})

const categoryLabels = {
  diagnoses: tr('Diagnosticos'),
  studies: tr('Estudios y Resultados'),
  prescriptions: trEn('portal')('Recetas'),
  antecedents: tr('Antecedentes Medicos'),
  study_links: tr('Enlaces de Estudios'),
  orders: tr('Solicitudes de Laboratorio/Radiologia'),
}

/**
 * Parsea un string de solo fecha (YYYY-MM-DD) como hora local, no UTC.
 * new Date("1978-07-22") interpreta como UTC medianoche → en CST muestra día anterior.
 */
function parseDateLocal(dateString) {
  if (!dateString) return null
  if (typeof dateString === 'string' && !dateString.includes('T') && !dateString.includes(' ')) {
    return new Date(dateString + 'T00:00:00')
  }
  return new Date(dateString)
}

function formatDate(date) {
  if (!date) return '-'
  const d = parseDateLocal(date)
  if (!d || isNaN(d.getTime())) return '-'
  return d.toLocaleDateString('es-MX', {
    year: 'numeric',
    month: 'long',
    day: 'numeric',
  })
}

function calculateAge(birthDate) {
  if (!birthDate) return '-'
  const today = new Date()
  const birth = parseDateLocal(birthDate)
  if (!birth || isNaN(birth.getTime())) return '-'
  let age = today.getFullYear() - birth.getFullYear()
  const monthDiff = today.getMonth() - birth.getMonth()
  if (monthDiff < 0 || (monthDiff === 0 && today.getDate() < birth.getDate())) {
    age--
  }
  return age + ' años'
}

const openPanels = computed(() => {
  const panels = []
  if (props.diagnoses?.length) panels.push('diagnoses')
  if (props.studies?.length) panels.push('studies')
  if (props.prescriptions?.length) panels.push('prescriptions')
  if (props.antecedents && Object.keys(props.antecedents).length) panels.push('antecedents')
  if (props.study_links?.length) panels.push('study_links')
  if (props.orders?.length) panels.push('orders')
  return panels
})
</script>

<template>
  <Head title="Expediente Compartido" />
  <LayoutV2>
    <template #title>Informacion de {{ patient.name }}</template>

    <div style="max-width: 960px; margin: 0 auto">
      <!-- Patient Header -->
      <div class="d-flex align-center ga-4 mb-6">
        <v-avatar color="primary" size="64">
          <span class="text-h5 font-weight-bold text-white">
            {{ patient.name?.charAt(0) || '?' }}
          </span>
        </v-avatar>
        <div>
          <h1 class="text-h5 font-weight-bold">{{ patient.name }}</h1>
          <p class="text-body-2 text-medium-emphasis">Informacion compartida por el paciente</p>
        </div>
      </div>

      <!-- Patient Basic Info -->
      <v-card rounded="xl" elevation="0" border class="mb-4">
        <v-card-title class="text-subtitle-1 font-weight-bold">Datos del Paciente</v-card-title>
        <v-card-text class="pa-4">
          <v-row>
            <v-col cols="6" md="3">
              <div class="text-caption text-medium-emphasis">Sexo</div>
              <div class="font-weight-medium">{{ patient.sex === 'M' ? 'Masculino' : 'Femenino' }}</div>
            </v-col>
            <v-col cols="6" md="3">
              <div class="text-caption text-medium-emphasis">Fecha de Nacimiento</div>
              <div class="font-weight-medium">{{ formatDate(patient.birth_date) }}</div>
            </v-col>
            <v-col cols="6" md="3">
              <div class="text-caption text-medium-emphasis">Edad</div>
              <div class="font-weight-medium">{{ calculateAge(patient.birth_date) }}</div>
            </v-col>
            <v-col cols="6" md="3">
              <div class="text-caption text-medium-emphasis">Tipo de Sangre</div>
              <div class="font-weight-medium">{{ patient.blood_type || 'No especificado' }}</div>
            </v-col>
          </v-row>
        </v-card-text>
      </v-card>

      <!-- Categories -->
      <div class="d-flex flex-wrap align-center ga-2 mb-4">
        <span class="text-body-2 text-medium-emphasis">Informacion compartida:</span>
        <v-chip
          v-for="cat in categories"
          :key="cat"
          size="small"
          color="info"
          variant="tonal"
        >
          {{ categoryLabels[cat] || cat }}
        </v-chip>
      </div>

      <!-- Shared Information Panels -->
      <v-expansion-panels v-model="openPanels" multiple variant="accordion">
        <!-- Diagnoses -->
        <v-expansion-panel v-if="diagnoses" value="diagnoses" rounded="xl">
          <v-expansion-panel-title class="font-weight-bold">
            <v-icon icon="mdi-stethoscope" class="mr-2" />
            Diagnosticos
          </v-expansion-panel-title>
          <v-expansion-panel-text>
            <div v-if="!diagnoses.length" class="text-medium-emphasis text-center py-4">
              No hay diagnosticos registrados
            </div>
            <div v-else class="d-flex flex-column ga-3">
              <v-card
                v-for="(item, index) in diagnoses"
                :key="index"
                rounded="lg"
                variant="outlined"
                class="pa-3"
              >
                <div class="text-caption text-medium-emphasis mb-2">
                  {{ formatDate(item.date) }}
                </div>
                <div class="d-flex flex-wrap ga-1">
                  <v-chip
                    v-for="(diag, i) in item.diagnoses"
                    :key="i"
                    size="small"
                    color="warning"
                    variant="tonal"
                  >
                    {{ diag.code ? `${diag.code} - ${diag.name || diag.description}` : (diag.name || diag.description) }}
                  </v-chip>
                </div>
              </v-card>
            </div>
          </v-expansion-panel-text>
        </v-expansion-panel>

        <!-- Studies -->
        <v-expansion-panel v-if="studies" value="studies" rounded="xl">
          <v-expansion-panel-title class="font-weight-bold">
            <v-icon icon="mdi-flask-outline" class="mr-2" />
            Estudios y Resultados
          </v-expansion-panel-title>
          <v-expansion-panel-text>
            <v-table v-if="studies.length" hover density="compact">
              <thead>
                <tr>
                  <th>Estudio</th>
                  <th>Resultado</th>
                  <th>Fecha</th>
                  <th>Archivo</th>
                </tr>
              </thead>
              <tbody>
                <tr v-for="(study, i) in studies" :key="i">
                  <td>{{ study.name }}</td>
                  <td>{{ study.result }}</td>
                  <td>{{ formatDate(study.created_at) }}</td>
                  <td>
                    <v-btn
                      v-if="study.file_path"
                      size="small"
                      variant="text"
                      color="primary"
                      prepend-icon="mdi-file-pdf-box"
                      :href="study.file_path"
                      target="_blank"
                      tag="a"
                    >
                      Ver
                    </v-btn>
                    <span v-else class="text-medium-emphasis">-</span>
                  </td>
                </tr>
              </tbody>
            </v-table>
            <div v-else class="text-medium-emphasis text-center py-4">
              No hay estudios registrados
            </div>
          </v-expansion-panel-text>
        </v-expansion-panel>

        <!-- Prescriptions -->
        <v-expansion-panel v-if="prescriptions" value="prescriptions" rounded="xl">
          <v-expansion-panel-title class="font-weight-bold">
            <v-icon icon="mdi-pill" class="mr-2" />
            Recetas
          </v-expansion-panel-title>
          <v-expansion-panel-text>
            <v-table v-if="prescriptions.length" hover density="compact">
              <thead>
                <tr>
                  <th>Medicamento</th>
                  <th>Dosis</th>
                  <th>Frecuencia</th>
                  <th>Duracion</th>
                  <th>Instrucciones</th>
                </tr>
              </thead>
              <tbody>
                <tr v-for="(rx, i) in prescriptions" :key="i">
                  <td>{{ rx.medication_name }}</td>
                  <td>{{ rx.dosage }}</td>
                  <td>{{ rx.frequency }}</td>
                  <td>{{ rx.duration }}</td>
                  <td class="text-body-2">{{ rx.instructions || '-' }}</td>
                </tr>
              </tbody>
            </v-table>
            <div v-else class="text-medium-emphasis text-center py-4">
              No hay recetas registradas
            </div>
          </v-expansion-panel-text>
        </v-expansion-panel>

        <!-- Antecedents -->
        <v-expansion-panel v-if="antecedents" value="antecedents" rounded="xl">
          <v-expansion-panel-title class="font-weight-bold">
            <v-icon icon="mdi-clipboard-text-outline" class="mr-2" />
            Antecedentes Medicos
          </v-expansion-panel-title>
          <v-expansion-panel-text>
            <v-row>
              <v-col v-if="antecedents.personal" cols="12" md="6">
                <v-card rounded="lg" variant="tonal" class="pa-4">
                  <div class="text-subtitle-2 font-weight-bold mb-2">Antecedentes Personales</div>
                  <div v-if="Array.isArray(antecedents.personal) && antecedents.personal.length > 0">
                    <v-list density="compact" class="bg-transparent">
                      <v-list-item
                        v-for="(ant, i) in antecedents.personal"
                        :key="i"
                        :title="ant.description || ant"
                        prepend-icon="mdi-circle-small"
                      />
                    </v-list>
                  </div>
                  <p v-else class="text-medium-emphasis text-body-2">Sin antecedentes personales registrados</p>
                </v-card>
              </v-col>

              <v-col v-if="antecedents.family" cols="12" md="6">
                <v-card rounded="lg" variant="tonal" class="pa-4">
                  <div class="text-subtitle-2 font-weight-bold mb-2">Antecedentes Familiares</div>
                  <div v-if="Array.isArray(antecedents.family) && antecedents.family.length > 0">
                    <v-list density="compact" class="bg-transparent">
                      <v-list-item
                        v-for="(ant, i) in antecedents.family"
                        :key="i"
                        :title="ant.description || ant"
                        prepend-icon="mdi-circle-small"
                      />
                    </v-list>
                  </div>
                  <p v-else class="text-medium-emphasis text-body-2">Sin antecedentes familiares registrados</p>
                </v-card>
              </v-col>

              <v-col v-if="antecedents.allergies" cols="12">
                <v-card rounded="lg" variant="tonal" color="error" class="pa-4">
                  <div class="text-subtitle-2 font-weight-bold mb-2">Alergias</div>
                  <div v-if="Array.isArray(antecedents.allergies) && antecedents.allergies.length > 0" class="d-flex flex-wrap ga-2">
                    <v-chip
                      v-for="(allergy, i) in antecedents.allergies"
                      :key="i"
                      color="error"
                      variant="flat"
                      size="small"
                    >
                      {{ allergy.name || allergy }}
                    </v-chip>
                  </div>
                  <p v-else class="text-medium-emphasis text-body-2">Sin alergias registradas</p>
                </v-card>
              </v-col>
            </v-row>
          </v-expansion-panel-text>
        </v-expansion-panel>

        <!-- Study Links -->
        <v-expansion-panel v-if="study_links" value="study_links" rounded="xl">
          <v-expansion-panel-title class="font-weight-bold">
            <v-icon icon="mdi-link-variant" class="mr-2" />
            Enlaces de Estudios
          </v-expansion-panel-title>
          <v-expansion-panel-text>
            <v-table v-if="study_links.length" hover density="compact">
              <thead>
                <tr>
                  <th>Descripcion</th>
                  <th>Enlace</th>
                  <th>Fecha</th>
                </tr>
              </thead>
              <tbody>
                <tr v-for="(link, i) in study_links" :key="i">
                  <td>{{ link.name }}</td>
                  <td>
                    <v-btn
                      size="small"
                      variant="text"
                      color="primary"
                      prepend-icon="mdi-open-in-new"
                      :href="link.url"
                      target="_blank"
                      tag="a"
                    >
                      Abrir
                    </v-btn>
                  </td>
                  <td>{{ formatDate(link.created_at) }}</td>
                </tr>
              </tbody>
            </v-table>
            <div v-else class="text-medium-emphasis text-center py-4">
              No hay enlaces registrados
            </div>
          </v-expansion-panel-text>
        </v-expansion-panel>

        <!-- Orders -->
        <v-expansion-panel v-if="orders" value="orders" rounded="xl">
          <v-expansion-panel-title class="font-weight-bold">
            <v-icon icon="mdi-clipboard-list-outline" class="mr-2" />
            Solicitudes de Laboratorio/Radiologia
          </v-expansion-panel-title>
          <v-expansion-panel-text>
            <v-table v-if="orders.length" hover density="compact">
              <thead>
                <tr>
                  <th>Tipo</th>
                  <th>Descripcion</th>
                  <th>Prioridad</th>
                  <th>Fecha</th>
                </tr>
              </thead>
              <tbody>
                <tr v-for="(order, i) in orders" :key="i">
                  <td>
                    <v-chip size="small" color="info" variant="tonal">{{ order.type }}</v-chip>
                  </td>
                  <td>{{ order.description }}</td>
                  <td>
                    <v-chip
                      size="small"
                      :color="order.priority === 'Urgente' ? 'error' : 'default'"
                      variant="tonal"
                    >
                      {{ order.priority || 'Normal' }}
                    </v-chip>
                  </td>
                  <td>{{ formatDate(order.created_at) }}</td>
                </tr>
              </tbody>
            </v-table>
            <div v-else class="text-medium-emphasis text-center py-4">
              No hay solicitudes registradas
            </div>
          </v-expansion-panel-text>
        </v-expansion-panel>
      </v-expansion-panels>

      <!-- Share Info Footer -->
      <v-alert
        type="info"
        variant="tonal"
        rounded="lg"
        class="mt-4"
        icon="mdi-information-outline"
      >
        <strong>Nota:</strong> Esta informacion fue compartida voluntariamente por el paciente.
        El acceso puede ser revocado en cualquier momento.
        <span v-if="share.expires_at">
          Este acceso expira el {{ formatDate(share.expires_at) }}.
        </span>
      </v-alert>
    </div>
  </LayoutV2>
</template>
