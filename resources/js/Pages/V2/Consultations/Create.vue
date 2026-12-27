<script setup>
import LayoutV2 from '@/Layouts/LayoutV2.vue';
import { Head, Link, useForm, router, usePage } from '@inertiajs/vue3';
import { computed, watch, ref } from 'vue';

import ConsultationFormV2 from '@/Components/V2/ConsultationFormV2.vue';
import PatientProfileCard from '@/Components/V2/PatientProfileCard.vue';
import ConsultationCompletenessDialog from '@/Components/V2/ConsultationCompletenessDialog.vue';
import PatientQuickEditDialog from '@/Components/V2/PatientQuickEditDialog.vue';
import PatientAntecedentsCard from '@/Components/V2/PatientAntecedentsCard.vue';
import PreviousConsultationsCard from '@/Components/V2/PreviousConsultationsCard.vue';
import ConsultationSaveErrors from '@/Components/V2/ConsultationSaveErrors.vue';
import { useConsultationSaveErrors } from '@/composables/useConsultationSaveErrors';
import { useUnsavedChangesGuard } from '@/composables/useUnsavedChangesGuard';
import ProbarConsultaNueva from '@/Components/V2/ConsultaDocumento/ProbarConsultaNueva.vue';
import { useLocale } from '@/composables/useLocale';

const { tr } = useLocale();

// Editar datos de la paciente sin salir de la consulta (una médica usuaria, 2026-10-20).
const patientEditOpen = ref(false);

// Con patient_id explícito: si la paciente se eligió en el selector, la URL no lo trae.
function refreshPatientAntecedents() {
    router.reload({
        data: { patient_id: form.patient_id },
        only: ['patient', 'gynObPrefill'],
        preserveScroll: true,
        preserveState: true,
    });
}

const props = defineProps({
    patients: { type: Array, required: true },
    doctors: { type: Array, required: true },
    patient: { type: Object, default: null },
    is_first_time_prop: { type: Boolean, default: true },
    preselected_patient_id: { type: [Number, String], default: null },
    historicalDiagnoses: { type: Array, default: () => [] },
    services: { type: Array, default: () => [] },
    diets_enabled: { type: Boolean, default: false },
    lastObstetricFum: { type: String, default: null },
    invitationToken: { type: String, default: null },
    initialSpecialtyCode: { type: String, default: null },
    initialSpecialtyData: { type: Object, default: null },
    allergyState: { type: Object, default: null },
    gynObPrefill: { type: Object, default: null },
});

// Solo si la paciente vino preseleccionada (desde su expediente) se oculta el selector; si se elige
// aquí, el selector sigue visible para poder cambiarla.
const hasPreselectedPatient = !!props.patient || !!props.preselected_patient_id;

const now = new Date();
const localIso = `${now.getFullYear()}-${String(now.getMonth() + 1).padStart(2, '0')}-${String(now.getDate()).padStart(2, '0')}T${String(now.getHours()).padStart(2, '0')}:${String(now.getMinutes()).padStart(2, '0')}`;

const form = useForm({
    patient_id: props.preselected_patient_id ? Number(props.preselected_patient_id) : null,
    doctor_id: null,
    consulted_at: localIso,
    visit_kind: props.is_first_time_prop ? 'PRIMERA_VEZ' : 'SUBSECUENTE',
    service_id: null,
    clinic_or_hospital: '',
    consult_charge: null,

    // Advanced Clinical Modules
    diagnoses: [],
    prescriptions: [],
    medical_order: {
        laboratory_studies: [],
        cabinet_studies: [],
        indications: '',
        internal_notes: ''
    },
    vaccines: [],
    surgical_note: {
        surgeon: '',
        anesthesiologist: '',
        assistants: '',
        diagnosis_pre_op: '',
        diagnosis_post_op: '',
        surgery_time: null,
        findings: '',
        procedure_description: ''
    },
    specialty_code: props.initialSpecialtyCode || '',
    specialty_data: props.initialSpecialtyData || {},
    specialty_visual_data: {},

    // Magic link: liga la consulta a la invitación al guardar (la consume).
    invitation_token: props.invitationToken || null,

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
    medical_notes: '',
    photos: [],
    external_pacs_link: '',
    virtual_doctor_notes: '',
});

// Show all services in dropdown, but auto-select the appropriate one
const filteredServices = computed(() => props.services)

// Personalización por médico: sin Servicio ni Costo (ux_overrides.hide_consult_charge, una médica usuaria):
// no se prellena el precio del servicio, para no inflar "por cobrar" en reportes.
const hideConsultCharge = computed(() => usePage().props.userCustomization?.ux_overrides?.hide_consult_charge === true)

function selectDefaultService() {
    if (!props.services.length || hideConsultCharge.value) return

    const targetName = props.is_first_time_prop ? 'primera vez' : 'subsecuente'
    let service = props.services.find(s =>
        String(s.name || '').toLowerCase().includes(targetName)
    )

    if (!service) service = props.services[0]

    form.service_id = service?.id ?? null
    form.consult_charge = service?.price != null ? parseFloat(service.price) : null
}

watch(() => form.service_id, (newId) => {
    const service = props.services.find(s => s.id === newId)
    if (service) {
        form.consult_charge = parseFloat(service.price)
    }
})

watch(() => props.is_first_time_prop, (isFirst) => {
    form.visit_kind = isFirst ? 'PRIMERA_VEZ' : 'SUBSECUENTE';
    selectDefaultService();
}, { immediate: true });

const selectedPatient = computed(() => {
    if (props.patient && form.patient_id === props.patient.id) return props.patient;
    if (!form.patient_id) return null;
    return props.patients.find(p => p.id === form.patient_id) ?? null;
});

// El selector es asíncrono (props.patients llega vacío): al elegir paciente se piden al servidor sus
// datos (ficha, antecedentes, primera vez/subsecuente, último FUM, diagnósticos previos) sin perder
// lo ya capturado en el formulario.
watch(() => form.patient_id, (newPatientId) => {
    if (newPatientId && props.patient?.id !== newPatientId) {
        router.reload({
            data: { patient_id: newPatientId },
            only: ['patient', 'is_first_time_prop', 'lastObstetricFum', 'historicalDiagnoses', 'allergyState', 'gynObPrefill'],
            preserveState: true,
            preserveScroll: true,
        });
    }
});

watch(() => selectedPatient.value, (patient) => {
    form.medical_notes = patient?.medical_notes || '';
});

// Motivo de un guardado rechazado, campo por campo (D-12), y aviso al cerrar con cambios sin guardar (D-13).
const { messages: saveErrorMessages, clear: clearSaveErrors, visitOptions: saveVisitOptions } = useConsultationSaveErrors();
// Ya aceptado (éxito o 409 hacia la consulta por un despliegue): no se pregunta al salir ni se vuelve a enviar (B-4).
const { aceptado: guardadoAceptado, visitOptions: guardOptions } = useUnsavedChangesGuard(form);

const errorSnackbar = ref(false);
const errorSnackbarMsg = ref('');

const dictationLoading = ref(false);

const completenessDialog = ref(null);

function submit() {
    // Aviso no bloqueante si faltan Dx / exploración / plan
    if (completenessDialog.value?.check(doSubmit)) return;
    doSubmit();
}

function doSubmit() {
    if (guardadoAceptado.value || form.processing) return;
    form.post(route('v2.consultations.store'), guardOptions(saveVisitOptions({ preserveScroll: true })));
}

async function startDictation() {
    if (!form.patient_id) {
        errorSnackbarMsg.value = tr('Selecciona un paciente para iniciar el Dictado Inteligente.');
        errorSnackbar.value = true;
        return;
    }

    dictationLoading.value = true;
    try {
        const response = await window.axios.post(route('v2.consultations.draft'), {
            patient_id: form.patient_id,
            doctor_id: form.doctor_id,
            visit_kind: form.visit_kind,
        });
        const url = response.data.voice_dictation_url;
        window.open(url, '_blank', 'noopener,noreferrer');
    } catch (error) {
        console.error('Error iniciando dictado:', error);
        errorSnackbarMsg.value = error.response?.data?.message || tr('No se pudo iniciar el Dictado Inteligente.');
        errorSnackbar.value = true;
    } finally {
        dictationLoading.value = false;
    }
}
</script>

<template>
    <Head title="Nueva Consulta" />

    <LayoutV2 title="Nueva Consulta">
        <template #breadcrumbs>
            <Link :href="route('v2.consultations.index')" style="text-decoration: none; color: inherit;">Consultas</Link>
            <span style="margin: 0 6px; opacity: 0.5;">/</span>
            <span style="font-weight: 500;">Nueva</span>
        </template>

        <div class="v2-create">
            <ProbarConsultaNueva :form="form" />
            <!-- Header Actions -->
            <div class="v2-create__header">
                <p class="v2-create__subtitle">
                    <template v-if="selectedPatient">
                        Consulta para <strong>{{ selectedPatient.first_name }} {{ selectedPatient.paternal_last_name }}</strong>
                    </template>
                    <template v-else>Registra una nueva consulta m&eacute;dica.</template>
                </p>
                <div class="v2-create__actions">
                    <v-btn
                        variant="text"
                        @click="router.visit(selectedPatient ? route('v2.patients.show', selectedPatient.id) : route('v2.consultations.index'))"
                    >
                        Cancelar
                    </v-btn>
                    <v-btn
                        variant="tonal"
                        color="primary"
                        prepend-icon="mdi-microphone"
                        :loading="dictationLoading"
                        :disabled="!form.patient_id"
                        @click="startDictation"
                    >Dictado Inteligente</v-btn>
                    <v-btn variant="flat" color="primary" prepend-icon="mdi-check" :loading="form.processing" :disabled="guardadoAceptado" @click="submit">Guardar Consulta</v-btn>
                </div>
                <ConsultationSaveErrors :messages="saveErrorMessages" @close="clearSaveErrors" />
            </div>

            <!-- Two-column layout: Sidebar + Form -->
            <v-row>
                <!-- Left Sidebar: Patient Info -->
                <v-col cols="12" md="4" lg="3">
                    <div style="position: sticky; top: calc(var(--v-layout-top, 64px) + 72px); max-height: calc(100vh - var(--v-layout-top, 64px) - 88px); overflow-y: auto;" class="d-flex flex-column ga-3">
                        <v-card v-if="selectedPatient" rounded="xl" elevation="0" border>
                            <PatientProfileCard :patient="selectedPatient" size="full" />
                            <div class="px-4 pb-4 text-center">
                                <v-btn variant="tonal" size="small" prepend-icon="mdi-account-edit" @click="patientEditOpen = true">Editar datos</v-btn>
                            </div>
                        </v-card>
                        <PatientQuickEditDialog v-if="selectedPatient" v-model="patientEditOpen" :patient="selectedPatient" @saved="refreshPatientAntecedents" />
                        <v-card v-else rounded="xl" elevation="0" border class="pa-8 text-center">
                            <v-icon icon="mdi-account" size="48" color="grey-lighten-1" class="mb-4" />
                            <p class="text-body-2 text-medium-emphasis">
                                Selecciona un paciente para ver su informaci&oacute;n
                            </p>
                        </v-card>

                        <!-- Antecedentes (Gestionar abre el editor sin perder la consulta) -->
                        <PatientAntecedentsCard v-if="selectedPatient" :patient="selectedPatient" @updated="refreshPatientAntecedents" />
                        <PreviousConsultationsCard v-if="selectedPatient" :patient-id="selectedPatient.id" />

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
                                        {{ new Date(diag.consulted_at.includes('T') ? diag.consulted_at : diag.consulted_at.replace(' ', 'T')).toLocaleDateString('es-MX', { day: '2-digit', month: 'short', year: 'numeric' }) }}
                                    </v-list-item-subtitle>
                                </v-list-item>
                            </v-list>
                            <p v-if="historicalDiagnoses.length > 10" class="text-caption text-medium-emphasis mt-2">
                                y {{ historicalDiagnoses.length - 10 }} m&aacute;s...
                            </p>
                        </v-card>
                    </div>
                </v-col>

                <!-- Right Content: Consultation Form -->
                <v-col cols="12" md="8" lg="9">
                    <ConsultationFormV2
                        :form="form"
                        :patients="patients"
                        :doctors="doctors"
                        :consultation-id="null"
                        :hide-patient-select="hasPreselectedPatient"
                        :patient="selectedPatient"
                        :historical-diagnoses="historicalDiagnoses"
                        :services="filteredServices"
                        :diets-enabled="diets_enabled"
                        :last-obstetric-fum="lastObstetricFum"
                        :allergy-state="allergyState"
                        :gyn-ob-prefill="gynObPrefill"
                    />
                </v-col>
            </v-row>
        </div>

        <ConsultationCompletenessDialog ref="completenessDialog" :form="form" />

        <!-- Error snackbar (reemplaza alert() nativo) -->
        <v-snackbar
            v-model="errorSnackbar"
            color="error"
            :timeout="6000"
            location="bottom center"
            multi-line
        >
            <v-icon icon="mdi-alert-circle-outline" class="mr-2" />
            {{ errorSnackbarMsg }}
            <template #actions>
                <v-btn variant="text" @click="errorSnackbar = false">Cerrar</v-btn>
            </template>
        </v-snackbar>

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
    /* Barra de acciones fija: "Guardar" siempre a la vista aunque se haga scroll largo
       (petición de una médica usuaria, 2026-10-09). Se pega debajo de la barra superior del layout. */
    position: sticky;
    top: var(--v-layout-top, 64px);
    z-index: 5;
    margin: -8px -12px 0;
    padding: 8px 12px;
    background: rgb(var(--v-theme-background));
    border-bottom: 1px solid rgba(var(--v-border-color), var(--v-border-opacity));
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
