<script setup>
import LayoutV2 from '@/Layouts/LayoutV2.vue'
import { Head, Link, useForm, router } from '@inertiajs/vue3'
import { computed, watch, ref } from 'vue'

import ConsultationFormV2 from '@/Components/V2/ConsultationFormV2.vue'
import PatientProfileCard from '@/Components/V2/PatientProfileCard.vue'
import ConsultationCompletenessDialog from '@/Components/V2/ConsultationCompletenessDialog.vue'
import ConsultationSaveErrors from '@/Components/V2/ConsultationSaveErrors.vue'
import { useConsultationSaveErrors } from '@/composables/useConsultationSaveErrors'

const props = defineProps({
    patient: { type: Object, required: true },
    doctors: { type: Array, required: true },
    appointmentId: { type: [Number, String], default: null },
    historicalDiagnoses: { type: Array, default: () => [] },
    isFirstTime: { type: Boolean, default: true },
    services: { type: Array, default: () => [] },
    allergyState: { type: Object, default: null },
})

const now = new Date()
const localIso = `${now.getFullYear()}-${String(now.getMonth() + 1).padStart(2, '0')}-${String(now.getDate()).padStart(2, '0')}T${String(now.getHours()).padStart(2, '0')}:${String(now.getMinutes()).padStart(2, '0')}`

const form = useForm({
    patient_id: props.patient.id,
    doctor_id: null,
    consulted_at: localIso,
    visit_kind: props.isFirstTime ? 'Primera Vez' : 'Subsecuente',
    service_id: null,
    clinic_or_hospital: '',
    consult_charge: null,
    appointment_id: props.appointmentId,

    // Vital signs
    pulse: null,
    bp_systolic: null,
    bp_diastolic: null,
    respiratory_rate: null,
    temperature_c: null, // sin valor por defecto: 87 % de las consultas guardaba 36.5 no medido (auditoría 2026-10-02)
    oxygen_saturation: null,
    glucose_mg_dl: null,
    weight_kg: null,
    height_m: null,
    bmi: null,

    // Alergias declaradas (AllergyStatusPanel): 'denied' | 'present' | null
    allergy_status: null,
    allergies: [],

    // Clinical notes
    reason: '',
    subjective: '',
    objective: '',
    assessment: '',
    plan: '',
    extra_notes: '',
    review_of_systems: '',
    physical_exam: '',
    medical_notes: props.patient.medical_notes || '',
    photos: [],
    external_pacs_link: '',

    // Missing advanced clinical fields
    diagnoses: [],
    prescriptions: [],
    medical_order: { type: 'Laboratorio', content: '', notes: '' },
    vaccines: [],
    surgical_note: null,
    
    // Dynamic specialty fields
    specialty_code: null,
    specialty_data: {},
    specialty_visual_data: {},
})

const patients = computed(() => [props.patient])

const filteredServices = computed(() => {
    if (props.isFirstTime) {
        const firstTimeServices = props.services.filter(s =>
            String(s.name || '').toLowerCase().includes('primera vez')
        );
        return firstTimeServices.length > 0 ? firstTimeServices : props.services;
    }
    return props.services.filter(s =>
        !String(s.name || '').toLowerCase().includes('primera vez')
    );
})

function selectDefaultService() {
    if (!filteredServices.value.length) return

    const targetName = props.isFirstTime ? 'Consulta de Primera Vez' : 'Consulta Subsecuente'
    let service = filteredServices.value.find(s =>
        String(s.name || '').toLowerCase().includes(targetName.toLowerCase())
    )

    if (!service) service = filteredServices.value[0]

    form.service_id = service?.id ?? null
    form.consult_charge = service?.price != null ? parseFloat(service.price) : null
}

watch(() => form.service_id, (newId) => {
    const service = props.services.find(s => s.id === newId)
    if (service) {
        form.consult_charge = parseFloat(service.price)
    }
})

watch(() => props.isFirstTime, (isFirst) => {
    form.visit_kind = isFirst ? 'Primera Vez' : 'Subsecuente'
    selectDefaultService()
}, { immediate: true })

const completenessDialog = ref(null)

function submit() {
    // Aviso no bloqueante si faltan Dx / exploración / plan
    if (completenessDialog.value?.check(doSubmit)) return
    doSubmit()
}

// Antes un rechazo del servidor solo apagaba el botón: ahora se dice el motivo, campo por campo (D-12).
const { messages: saveErrorMessages, clear: clearSaveErrors, visitOptions: saveVisitOptions } = useConsultationSaveErrors()

function doSubmit() {
    form.post(route('v2.patients.consultations.store', props.patient.id), saveVisitOptions({
        forceFormData: true,
    }))
}
</script>

<template>
    <Head title="Nueva Consulta" />

    <LayoutV2 title="Nueva Consulta">
        <template #breadcrumbs>
            <Link :href="route('v2.patients.index')" style="text-decoration: none; color: inherit;">Pacientes</Link>
            <span style="margin: 0 6px; opacity: 0.5;">/</span>
            <Link :href="route('v2.patients.show', patient.id)" style="text-decoration: none; color: inherit;">{{ patient.first_name }} {{ patient.paternal_last_name }}</Link>
            <span style="margin: 0 6px; opacity: 0.5;">/</span>
            <span style="font-weight: 500;">Nueva Consulta</span>
        </template>

        <div class="v2-create">
            <!-- Header Actions -->
            <div class="v2-create__header">
                <p class="v2-create__subtitle">
                    Consulta para {{ patient.first_name }} {{ patient.paternal_last_name }}
                    <span v-if="appointmentId" class="text-medium-emphasis"> (desde cita #{{ appointmentId }})</span>
                </p>
                <div class="v2-create__actions">
                    <v-btn variant="text" @click="router.visit(route('v2.patients.show', patient.id))">Cancelar</v-btn>
                    <v-btn variant="flat" color="primary" prepend-icon="mdi-check" :loading="form.processing" @click="submit">Guardar Consulta</v-btn>
                </div>
                <ConsultationSaveErrors :messages="saveErrorMessages" @close="clearSaveErrors" />
            </div>

            <!-- Two-column layout: Sidebar + Form -->
            <v-row>
                <v-col cols="12" md="4" lg="3">
                    <div style="position: sticky; top: 80px;" class="d-flex flex-column ga-3">
                        <v-card rounded="xl" elevation="0" border>
                            <PatientProfileCard :patient="patient" size="full" />
                        </v-card>

                        <!-- Medical Notes / Antecedentes -->
                        <v-card v-if="patient.medical_notes" variant="outlined" rounded="xl" class="pa-3">
                            <p class="text-subtitle-2 font-weight-medium mb-2">
                                <v-icon size="small" class="mr-1">mdi-note-text-outline</v-icon>
                                Antecedentes
                            </p>
                            <p class="text-body-2 text-medium-emphasis" style="white-space: pre-wrap;">{{ patient.medical_notes }}</p>
                        </v-card>

                        <!-- Historical Diagnoses -->
                        <v-card v-if="historicalDiagnoses.length" variant="outlined" rounded="xl" class="pa-3">
                            <p class="text-subtitle-2 font-weight-medium mb-2">
                                <v-icon size="small" class="mr-1">mdi-clipboard-pulse-outline</v-icon>
                                Diagn&oacute;sticos Previos
                            </p>
                            <v-list density="compact" class="pa-0">
                                <v-list-item
                                    v-for="diag in historicalDiagnoses.slice(0, 10)"
                                    :key="diag.id || diag.code"
                                    class="px-0"
                                >
                                    <template #prepend>
                                        <v-chip size="x-small" color="primary" variant="tonal" class="mr-2">{{ diag.code_system === 'custom' ? 'PERS' : diag.code }}</v-chip>
                                    </template>
                                    <v-list-item-title class="text-body-2">{{ diag.description }}</v-list-item-title>
                                    <v-list-item-subtitle v-if="diag.consulted_at" class="text-caption">
                                        {{ new Date(diag.consulted_at).toLocaleDateString('es-MX', { day: '2-digit', month: 'short', year: 'numeric' }) }}
                                    </v-list-item-subtitle>
                                </v-list-item>
                            </v-list>
                            <p v-if="historicalDiagnoses.length > 10" class="text-caption text-medium-emphasis mt-2">
                                y {{ historicalDiagnoses.length - 10 }} m&aacute;s...
                            </p>
                        </v-card>
                    </div>
                </v-col>

                <v-col cols="12" md="8" lg="9">
                    <ConsultationFormV2
                        :form="form"
                        :patients="patients"
                        :doctors="doctors"
                        :consultation-id="null"
                        hide-patient-select
                        :patient="patient"
                        :historical-diagnoses="historicalDiagnoses"
                        :services="filteredServices"
                        :allergy-state="allergyState"
                    />
                </v-col>
            </v-row>
        </div>
        <ConsultationCompletenessDialog ref="completenessDialog" :form="form" />
    </LayoutV2>
</template>

<style scoped>
.v2-create {
    max-width: 1400px;
    margin: 0 auto;
    display: flex;
    flex-direction: column;
    gap: 20px;
}

.v2-create__header {
    display: flex;
    align-items: center;
    justify-content: space-between;
    flex-wrap: wrap;
    gap: 12px;
}

.v2-create__subtitle {
    font-size: 14px;
    color: var(--md3-on-surface-var, #49454F);
    margin: 0;
}

.v2-create__actions {
    display: flex;
    gap: 8px;
}
</style>
