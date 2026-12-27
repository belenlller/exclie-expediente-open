<script setup>
import { ref } from 'vue';
import { useLocale } from '@/composables/useLocale';
import PrescriptionsTab from '@/Pages/V2/Patients/Partials/PrescriptionsTab.vue';
import CieSuggestionChips from '@/Components/Clinical/CieSuggestionChips.vue';

// Tarjeta de Notas Clínicas (SOAP) extraída de ConsultationFormV2 para poder
// renderizarla standalone (layout normal) o embebida en la nota de especialidad
// (layout especialidad-primero, ux_overrides.specialty_first_layout).
const props = defineProps({
    form: { type: Object, required: true },
    patient: { type: Object, default: null },
    hideRevisionSistemas: { type: Boolean, default: false },
    labelExamenFisico: { type: String, default: 'Examen Físico Detallado' },
    // flat: sin marco propio, para usarse dentro de otro card/expansion.
    flat: { type: Boolean, default: false },
});

const soapTab = ref('subjective');
const cieChips = ref(null);
const { tr } = useLocale();
</script>

<template>
    <v-card :variant="flat ? 'flat' : 'outlined'" :rounded="flat ? 0 : 'xl'">
        <v-card-title v-if="!flat" class="text-subtitle-1 font-weight-bold">
            <v-icon class="mr-2" size="small">mdi-stethoscope</v-icon>
            Notas Cl&iacute;nicas (SOAP)
        </v-card-title>
        <v-card-text class="pa-0">
            <v-tabs v-model="soapTab" color="teal" grow v-contexto:soap>
                <v-tab value="subjective">Subjetivo</v-tab>
                <v-tab value="objective">Objetivo</v-tab>
                <v-tab value="assessment">An&aacute;lisis y Plan</v-tab>
                <v-tab v-if="patient" value="historicPrescriptions">
                    <v-icon size="small" class="mr-1">mdi-history</v-icon>Hist&oacute;rico Recetas
                </v-tab>
            </v-tabs>

            <v-tabs-window v-model="soapTab">
                <!-- Subjective Tab -->
                <v-tabs-window-item value="subjective">
                    <div class="pa-4 d-flex flex-column ga-3">
                        <v-textarea
                            v-model="form.reason"
                            label="Motivo de Consulta"
                            variant="outlined"
                            density="compact"
                            :rows="hideRevisionSistemas ? 4 : 3"
                            auto-grow
                            placeholder="&iquest;Por qu&eacute; acude el paciente?"
                            :counter="2000"
                            maxlength="2000"
                            hint="M&aacute;ximo 2000 caracteres"
                            persistent-hint
                            :error-messages="form.errors?.reason"
                        />
                        <v-textarea
                            v-model="form.subjective"
                            label="Padecimiento Actual (Subjetivo)"
                            variant="outlined"
                            density="compact"
                            hide-details="auto"
                            :rows="hideRevisionSistemas ? 7 : 5"
                            auto-grow
                            placeholder="S&iacute;ntomas, historia del padecimiento actual..."
                        />
                        <v-textarea
                            v-if="!hideRevisionSistemas"
                            v-model="form.review_of_systems"
                            label="Revisi&oacute;n por Sistemas"
                            variant="outlined"
                            density="compact"
                            hide-details="auto"
                            rows="4"
                            auto-grow
                            placeholder="Revisi&oacute;n sist&eacute;matica..."
                        />
                    </div>
                </v-tabs-window-item>

                <!-- Objective Tab -->
                <v-tabs-window-item value="objective">
                    <div class="pa-4 d-flex flex-column ga-3">
                        <v-textarea
                            v-model="form.objective"
                            label="Exploraci&oacute;n F&iacute;sica (Objetivo)"
                            variant="outlined"
                            density="compact"
                            hide-details="auto"
                            rows="6"
                            auto-grow
                            placeholder="Hallazgos de la exploraci&oacute;n f&iacute;sica..."
                        />
                        <v-textarea
                            v-model="form.physical_exam"
                            :label="tr(labelExamenFisico)"
                            variant="outlined"
                            density="compact"
                            hide-details="auto"
                            rows="5"
                            auto-grow
                            placeholder="Detalles adicionales del examen f&iacute;sico..."
                        />
                    </div>
                </v-tabs-window-item>

                <!-- Assessment & Plan Tab -->
                <v-tabs-window-item value="assessment">
                    <div class="pa-4 d-flex flex-column ga-3">
                        <v-textarea
                            v-model="form.assessment"
                            label="Evaluaci&oacute;n / An&aacute;lisis"
                            variant="outlined"
                            density="compact"
                            hide-details="auto"
                            rows="4"
                            auto-grow
                            placeholder="Impresi&oacute;n diagn&oacute;stica, an&aacute;lisis..."
                            @blur="cieChips?.request()"
                        />
                        <CieSuggestionChips
                            v-if="form.diagnoses !== undefined"
                            ref="cieChips"
                            :form="form"
                            :text="form.assessment || ''"
                        />
                        <v-textarea
                            v-model="form.plan"
                            label="Plan de Tratamiento"
                            variant="outlined"
                            density="compact"
                            hide-details="auto"
                            rows="6"
                            auto-grow
                            placeholder="Indicaciones, tratamiento, seguimiento..."
                        />
                        <v-textarea
                            v-model="form.extra_notes"
                            label="Notas Adicionales"
                            variant="outlined"
                            density="compact"
                            hide-details="auto"
                            rows="3"
                            auto-grow
                            placeholder="Cualquier nota adicional..."
                        />
                    </div>
                </v-tabs-window-item>

                <!-- Histórico de Recetas Tab -->
                <v-tabs-window-item v-if="patient" value="historicPrescriptions">
                    <PrescriptionsTab :patient="patient" />
                </v-tabs-window-item>

            </v-tabs-window>
        </v-card-text>
    </v-card>
</template>
