<script setup>
import LayoutV2 from '@/Layouts/LayoutV2.vue';
import { Head, Link, router } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import axios from 'axios';
import { markdownSeguro, htmlOrdenSeguro } from '@/Utils/htmlSeguro';

import PatientProfileCard from '@/Components/V2/PatientProfileCard.vue';
import PatientQuickEditDialog from '@/Components/V2/PatientQuickEditDialog.vue';
import PatientAntecedentsCard from '@/Components/V2/PatientAntecedentsCard.vue';
import PreviousConsultationsCard from '@/Components/V2/PreviousConsultationsCard.vue';
import ReportCreationModal from '@/Components/V2/ReportCreationModal.vue';
import NutritionTabV2 from '@/Components/V2/Nutrition/NutritionTabV2.vue';
import PhotoUploaderV2 from '@/Components/V2/PhotoUploaderV2.vue';
import DermatomesTab from '@/Components/V2/Dermatomes/DermatomesTab.vue';
import { byCode as specialtyCatalog } from '@/Modules/Specialties/catalog.js';
import QuestionnaireResultView from '@/Components/V2/Questionnaire/QuestionnaireResultView.vue';
import SignPrescriptionButton from '@/Components/V2/Signing/SignPrescriptionButton.vue';
import ConsultationSignedDocuments from '@/Components/V2/Signing/ConsultationSignedDocuments.vue';
import CierreConsulta from '@/Components/V2/ConsultaDocumento/CierreConsulta.vue';
import { useLocale } from '@/composables/useLocale';

const { tr, trEn } = useLocale();

const props = defineProps({
    consultation: { type: Object, required: true },
    historicalDiagnoses: { type: Array, default: () => [] },
    insuranceReportTemplates: { type: Array, default: () => [] },
    prescriptionTemplates: { type: Array, default: () => [] },
    studyOrderTemplates: { type: Array, default: () => [] },
    allPatientImages: { type: Array, default: () => [] },
    diets_enabled: { type: Boolean, default: false },
    dermatomes_enabled: { type: Boolean, default: false },
    // Ventana de edición NOM (3 días post-creación) + historial de versiones
    editWindow: { type: Object, default: null },
    consultationVersions: { type: Array, default: () => [] },
    // Procedencia "redactado con IA" (borrador del Residente confirmado por el médico)
    aiProvenance: { type: Object, default: null },
    // Cuando el portal del paciente renderiza esta página, pasa 'patient'
    // y se ocultan acciones del médico (Receta, Orden, Recibo, etc.).
    viewerRole: { type: String, default: 'doctor' },
});

const isPatientView = computed(() => props.viewerRole === 'patient');

// Editar datos de la paciente y antecedentes sin salir de la consulta (una médica usuaria, 2026-10-20).
const patientEditOpen = ref(false);
function reloadPatient() {
    router.reload({ only: ['consultation'], preserveScroll: true, preserveState: true });
}

// Modal state for insurance reports
const showReportModal = ref(false);

// Template selector dialog
const templateDialog = ref(false);
const templateDialogType = ref('prescription'); // 'prescription' | 'study_order'

// Plantillas de hoja pre-impresa (carta / media carta / formatos de laboratorio) traen paper_label:
// el selector pregunta por la hoja, no por la "plantilla".
const templateDialogTitle = computed(() => {
    const isPaper = templateDialogItems.value.some((t) => t.paper_label);
    if (templateDialogType.value === 'prescription') return isPaper ? tr('¿En qué hoja imprimes la receta?') : tr('Seleccionar plantilla de receta');
    return isPaper ? tr('¿En qué formato imprimes la orden?') : tr('Seleccionar plantilla de orden');
});

const templateDialogItems = computed(() =>
    templateDialogType.value === 'prescription' ? props.prescriptionTemplates : props.studyOrderTemplates
);

function openTemplateSelector(type) {
    templateDialogType.value = type;
    const items = type === 'prescription' ? props.prescriptionTemplates : props.studyOrderTemplates;
    if (items.length === 0) {
        // Sin plantillas: abrir PDF directo con template por defecto
        openPdfWithTemplate(type, null);
    } else if (items.length === 1) {
        // Una sola: abrir directo con esa
        openPdfWithTemplate(type, items[0].id);
    } else {
        // Varias: mostrar diálogo
        templateDialog.value = true;
    }
}

// download: baja el PDF para imprimirlo desde Vista Previa / Acrobat. En hoja media carta
// horizontal, imprimir desde el visor del navegador la giraba (una médica usuaria, 2026-10-20).
function openPdfWithTemplate(type, templateId, download = false) {
    templateDialog.value = false;
    const routeName = type === 'prescription'
        ? 'clinical.consultations.print-prescription'
        : 'clinical.consultations.print-study-order';
    const params = new URLSearchParams();
    if (templateId) params.set('template_id', templateId);
    if (download) params.set('download', '1');
    const url = route(routeName, props.consultation.id) + (params.toString() ? `?${params}` : '');
    if (download) {
        window.location.href = url;
    } else {
        window.open(url, '_blank');
    }
}

// Cuestionarios clínicos: el resultado vive en la pestaña de especialidad.
// Ocultamos las pestañas médicas (vacías) y abrimos esa por defecto.
const isQuestionnaire = computed(() => props.consultation.specialty_code === 'questionnaires');

// Active tab state for Vuetify tabs
const activeTab = ref(props.consultation.specialty_code === 'questionnaires' ? 'especialidad' : 'resumen');

// Check if there are insurance report templates available
const hasInsuranceTemplates = computed(() => {
    return props.insuranceReportTemplates && props.insuranceReportTemplates.length > 0;
});

const patientName = computed(() => {
    const p = props.consultation.patient;
    if (!p) return tr('Patient');
    return `${p.first_name} ${p.paternal_last_name}${p.maternal_last_name ? ' ' + p.maternal_last_name : ''}`;
});

const doctorName = computed(() => {
    const d = props.consultation.doctor;
    if (!d) return '—';
    return `${d.first_name} ${d.paternal_last_name}${d.maternal_last_name ? ' ' + d.maternal_last_name : ''}`;
});

// Format date for display
const formattedDate = computed(() => {
    if (!props.consultation.consulted_at) return '—';
    const date = new Date(props.consultation.consulted_at);
    return date.toLocaleString('es-MX', {
        year: 'numeric',
        month: 'long',
        day: 'numeric',
        hour: '2-digit',
        minute: '2-digit'
    });
});

// Specialty label for the tab header
const specialtyLabel = computed(() => {
    const code = props.consultation.specialty_code;
    if (!code) return tr('Especialidad');
    return tr(specialtyCatalog[code]?.label) || code;
});

// Utility to format JSON keys to human-readable labels
function formatKey(key) {
    return key.replace(/_/g, ' ').replace(/\b\w/g, c => c.toUpperCase());
}

function formatValue(val) {
    if (val === true) return tr('Sí');
    if (val === false) return tr('No');
    if (val === null || val === undefined) return '—';
    return String(val);
}

// BMI category for visual feedback
const bmiCategory = computed(() => {
    const bmi = props.consultation.bmi;
    if (!bmi) return null;
    if (bmi < 18.5) return { label: tr('Bajo peso'), severity: 'secondary' };
    if (bmi < 25) return { label: tr('Normal'), severity: 'success' };
    if (bmi < 30) return { label: tr('Sobrepeso'), severity: 'warning' };
    return { label: tr('Obesidad'), severity: 'error' };
});

// Format currency
const formattedCost = computed(() => {
    if (!props.consultation.consult_charge) return '—';
    return new Intl.NumberFormat('es-MX', {
        style: 'currency',
        currency: 'MXN'
    }).format(props.consultation.consult_charge);
});

// Lo capturado que la vista no enseñaba (D-14, auditoría 2026-11-28). Todo se pinta como texto.
// Fechas sin hora (vacunas): se toma AAAA-MM-DD tal cual; new Date() las leía en UTC y en México salía el día anterior.
function formatDateOnly(value) {
    const m = String(value || '').match(/^(\d{4})-(\d{2})-(\d{2})/);
    return m ? `${m[3]}/${m[2]}/${m[1]}` : '—';
}
const ALLERGY_STATUS_LABELS = { denied: tr('Niega alergias'), present: tr('Refiere alergias') };
const allergyStatusLabel = computed(() => ALLERGY_STATUS_LABELS[props.consultation.allergy_status] || props.consultation.allergy_status || '');

// Insurance Reports (Informes Aseguradoras)
const showInformesDialog = ref(false);
const informesLoading = ref(false);
const informesError = ref(null);
const aseguradoras = ref([]);
const selectedAseguradora = ref(null);
const generatedReports = ref([]);
const deletingReport = ref(null);

async function openInformesDialog() {
    showInformesDialog.value = true;
    informesError.value = null;
    selectedAseguradora.value = null;
    try {
        const res = await axios.get(route('clinical.consultations.informes.index', props.consultation.id));
        aseguradoras.value = res.data.aseguradoras || [];
        generatedReports.value = res.data.generated || [];
    } catch { informesError.value = tr('No se pudieron cargar las aseguradoras.'); }
}

async function generateInforme() {
    if (!selectedAseguradora.value) return;
    informesLoading.value = true;
    informesError.value = null;
    try {
        const res = await axios.post(
            route('clinical.consultations.informes.generate', props.consultation.id),
            { aseguradora: selectedAseguradora.value },
            { responseType: 'blob' }
        );
        const url = URL.createObjectURL(new Blob([res.data], { type: 'application/pdf' }));
        const a = document.createElement('a');
        a.href = url;
        a.download = `informe_${selectedAseguradora.value}_${props.consultation.id}.pdf`;
        a.click();
        URL.revokeObjectURL(url);
        // Reload generated list
        const listRes = await axios.get(route('clinical.consultations.informes.index', props.consultation.id));
        generatedReports.value = listRes.data.generated || [];
    } catch (e) {
        if (e.response?.data instanceof Blob) {
            const text = await e.response.data.text();
            try { informesError.value = JSON.parse(text).error; } catch { informesError.value = 'Error al generar el informe.'; }
        } else {
            informesError.value = e.response?.data?.error || tr('Error al generar el informe.');
        }
    } finally { informesLoading.value = false; }
}

async function regenerateReport(report) {
    deletingReport.value = report.id;
    try {
        await axios.delete(route('clinical.consultations.informes.destroy', report.id));
        generatedReports.value = generatedReports.value.filter(r => r.id !== report.id);
        selectedAseguradora.value = report.aseguradora_key;
        await generateInforme();
    } catch { informesError.value = tr('Error al regenerar el informe.'); }
    finally { deletingReport.value = null; }
}

// Virtual Doctor (Gemini chat-lite)
const virtualDoctorQuestion = ref('');
const virtualDoctorLoading = ref(false);
const virtualDoctorAnswer = ref('');
const virtualDoctorError = ref(null);

async function askVirtualDoctor() {
    const question = String(virtualDoctorQuestion.value || '').trim();
    if (!question) {
        virtualDoctorError.value = tr('Escribe una pregunta para el Médico Virtual.');
        virtualDoctorAnswer.value = '';
        return;
    }

    virtualDoctorLoading.value = true;
    virtualDoctorError.value = null;
    virtualDoctorAnswer.value = '';

    try {
        const response = await axios.post(route('clinical.consultations.virtual-doctor', props.consultation.id), {
            question,
            include_context: true,
        });

        if (response?.data?.success) {
            virtualDoctorAnswer.value = response.data.answer || '';
        } else {
            virtualDoctorError.value = response?.data?.error || tr('No se pudo obtener respuesta del Médico Virtual.');
        }
    } catch (error) {
        virtualDoctorError.value = error?.response?.data?.error || 'Error al comunicarse con el Médico Virtual.';
    } finally {
        virtualDoctorLoading.value = false;
    }
}

function clearVirtualDoctor() {
    virtualDoctorQuestion.value = '';
    virtualDoctorAnswer.value = '';
    virtualDoctorError.value = null;
}

// ── Ventana de edición (NOM-004/024): editable 3 días post-creación ──
const canEditNow = computed(() =>
    !isPatientView.value && !!props.editWindow?.is_open && !!props.editWindow?.can_edit
);

const editableUntilLabel = computed(() => {
    if (!props.editWindow?.editable_until) return '';
    return new Date(props.editWindow.editable_until).toLocaleString('es-MX', {
        year: 'numeric', month: 'long', day: 'numeric', hour: '2-digit', minute: '2-digit',
    });
});

const wasEdited = computed(() => (props.consultationVersions?.length || 0) > 0);
const versionsDialog = ref(false);

function formatAuditDate(value) {
    if (!value) return '—';
    return new Date(value).toLocaleString('es-MX', {
        year: 'numeric', month: 'short', day: 'numeric', hour: '2-digit', minute: '2-digit',
    });
}

// ── Addendums: corrección post-ventana (la consulta original no se toca) ──
const addendumDialog = ref(false);
const addendumContent = ref('');
const addendumSubmitting = ref(false);

const canAddAddendum = computed(() =>
    !isPatientView.value && !!props.editWindow?.can_addendum
);

function submitAddendum() {
    const content = addendumContent.value?.trim() || '';
    if (content.length < 5) return;
    addendumSubmitting.value = true;
    router.post(route('v2.consultations.addendums.store', props.consultation.id), { content }, {
        preserveScroll: true,
        onSuccess: () => {
            addendumDialog.value = false;
            addendumContent.value = '';
        },
        onFinish: () => { addendumSubmitting.value = false; },
    });
}
</script>

<template>
    <Head :title="`Consulta - ${patientName}`" />

    <LayoutV2 :title="`Consulta - ${patientName}`">
        <template #breadcrumbs>
            <Link :href="route('v2.consultations.index')" style="text-decoration: none; color: inherit;">Consultas</Link>
            <span style="margin: 0 6px; opacity: 0.5;">/</span>
            <span style="font-weight: 500;">{{ patientName }}</span>
        </template>

        <div class="v2-show">
            <!-- Action Buttons -->
            <div class="v2-show__actions">
                <Link
                    :href="isPatientView ? route('v2.portal.index') : route('v2.patients.show', consultation.patient_id)"
                    class="v2-show__back-link"
                >
                    <v-icon size="small">mdi-arrow-left</v-icon>
                    {{ isPatientView ? 'Volver a Mi Expediente' : 'Volver al Expediente' }}
                </Link>

                <div v-if="!isPatientView" class="v2-show__action-group">
                    <v-btn
                        v-if="canEditNow"
                        prepend-icon="mdi-pencil"
                        variant="tonal"
                        color="secondary"
                        size="small"
                        @click="router.visit(route('v2.consultations.edit', consultation.id))"
                    >Editar</v-btn>
                    <v-btn
                        prepend-icon="mdi-printer"
                        variant="flat" color="primary"
                        size="small"
                        @click="openTemplateSelector('prescription')"
                    >Receta</v-btn>
                    <SignPrescriptionButton
                        v-if="$page.props.abilities?.signedDocuments && consultation.prescriptions?.length"
                        :consultation-id="consultation.id"
                    />
                    <v-btn
                        prepend-icon="mdi-file"
                        variant="outlined"
                        size="small"
                        @click="openTemplateSelector('study_order')"
                    >Orden</v-btn>
                    <ConsultationSignedDocuments
                        v-if="$page.props.abilities?.signedDocuments"
                        :consultation="consultation"
                    />
                    <v-btn
                        prepend-icon="mdi-currency-usd"
                        variant="tonal"
                        color="success"
                        size="small"
                        @click="router.visit(route('v2.admin.receipts.create', { consultation_id: consultation.id }))"
                    >Recibo</v-btn>
                    <v-btn
                        v-if="hasInsuranceTemplates"
                        prepend-icon="mdi-file-pdf-box"
                        variant="tonal"
                        size="small"
                        @click="showReportModal = true"
                    >Informe</v-btn>
                    <v-btn
                        prepend-icon="mdi-shield-check"
                        variant="tonal"
                        color="warning"
                        size="small"
                        @click="openInformesDialog"
                    >Aseguradora</v-btn>
                    <v-btn
                        prepend-icon="mdi-microphone"
                        variant="tonal"
                        color="primary"
                        size="small"
                        @click="router.visit(route('voice-dictation.start', { consultation: consultation.id }))"
                    >Dictado</v-btn>
                </div>
            </div>

            <!-- Procedencia IA: discreta, solo si algo vino de un borrador confirmado -->
            <div v-if="aiProvenance && !isPatientView" class="text-caption text-medium-emphasis d-flex align-center ga-1 mb-2">
                <v-icon icon="mdi-robot-outline" size="x-small" />
                <span>{{ tr(aiProvenance.text) }}<template v-if="aiProvenance.confirmed_by"> ({{ aiProvenance.confirmed_by }})</template></span>
            </div>

            <!-- Edit Window / Legal Notice Banner -->
            <v-card v-if="canEditNow" variant="outlined" class="v2-show__legal-banner">
                <div class="v2-show__legal-content">
                    <v-icon size="small" color="primary">mdi-lock-open-variant</v-icon>
                    <p>
                        <strong>Edición con historial:</strong> esta consulta puede corregirse. Cada cambio guarda la versión anterior completa, quién lo hizo, cuándo y{{ editWindow?.requires_edit_reason ? ' el motivo' : '' }} (NOM-004/NOM-024); nada se borra.
                    </p>
                    <v-chip
                        v-if="wasEdited"
                        size="small"
                        variant="tonal"
                        prepend-icon="mdi-history"
                        @click="versionsDialog = true"
                    >Editada · ver historial</v-chip>
                </div>
            </v-card>
            <v-card v-else variant="outlined" class="v2-show__legal-banner">
                <div class="v2-show__legal-content">
                    <v-icon size="small">mdi-lock</v-icon>
                    <p>
                        <strong>Solo lectura:</strong> esta consulta solo la puede editar quien la creó o el médico titular. Puedes agregar un addendum (nota complementaria con fecha y autor propios).
                    </p>
                    <v-chip
                        v-if="wasEdited"
                        size="small"
                        variant="tonal"
                        prepend-icon="mdi-history"
                        @click="versionsDialog = true"
                    >Editada · ver historial</v-chip>
                </div>
            </v-card>

            <!-- Addendums (NOM-004: corrección post-cierre sin tocar el original) -->
            <v-card
                v-if="(consultation.addendums && consultation.addendums.length) || canAddAddendum"
                variant="outlined"
                rounded="xl"
                class="pa-4 mb-4"
            >
                <div class="d-flex align-center mb-2">
                    <v-icon size="small" class="mr-2">mdi-note-plus-outline</v-icon>
                    <span class="text-subtitle-2 font-weight-medium">Addendums</span>
                    <v-spacer />
                    <v-btn
                        v-if="canAddAddendum"
                        size="small"
                        variant="tonal"
                        color="primary"
                        prepend-icon="mdi-plus"
                        @click="addendumDialog = true"
                    >Agregar addendum</v-btn>
                </div>
                <div v-if="consultation.addendums && consultation.addendums.length" class="d-flex flex-column ga-3">
                    <v-card
                        v-for="ad in consultation.addendums"
                        :key="ad.id"
                        variant="tonal"
                        rounded="lg"
                        class="pa-3"
                    >
                        <p class="text-body-2 mb-2" style="white-space: pre-wrap;">{{ ad.content }}</p>
                        <p class="text-caption text-medium-emphasis mb-0">
                            {{ ad.created_by?.name || '—' }} · {{ formatAuditDate(ad.created_at) }}
                        </p>
                    </v-card>
                </div>
                <p v-else class="text-body-2 text-medium-emphasis mb-0">
                    Sin addendums. Use un addendum para aclarar o corregir esta consulta sin alterar el documento original.
                </p>
            </v-card>

            <!-- Diálogo: historial de versiones -->
            <v-dialog v-model="versionsDialog" max-width="480">
                <v-card rounded="xl">
                    <v-card-title class="text-subtitle-1">
                        <v-icon size="small" class="mr-2">mdi-history</v-icon>
                        Historial de cambios
                    </v-card-title>
                    <v-card-text>
                        <p class="text-caption text-medium-emphasis mb-3">
                            Cada edición conserva la versión previa completa de la consulta (NOM-024).
                        </p>
                        <v-list density="compact">
                            <v-list-item
                                v-for="v in consultationVersions"
                                :key="v.id"
                                :title="`Versión ${v.version} (estado previo)`"
                                :subtitle="`Editada por ${v.edited_by?.name || '—'} · ${formatAuditDate(v.created_at)}`"
                                prepend-icon="mdi-file-restore-outline"
                            >
                                <div v-if="v.edit_reason" class="text-body-2 mt-1">Motivo: {{ v.edit_reason }}</div>
                            </v-list-item>
                        </v-list>
                    </v-card-text>
                    <v-card-actions>
                        <v-spacer />
                        <v-btn variant="text" @click="versionsDialog = false">Cerrar</v-btn>
                    </v-card-actions>
                </v-card>
            </v-dialog>

            <!-- Diálogo: nuevo addendum -->
            <v-dialog v-model="addendumDialog" max-width="560" persistent>
                <v-card rounded="xl">
                    <v-card-title class="text-subtitle-1">
                        <v-icon size="small" class="mr-2">mdi-note-plus-outline</v-icon>
                        Agregar addendum
                    </v-card-title>
                    <v-card-text>
                        <p class="text-caption text-medium-emphasis mb-3">
                            El addendum se agrega como nota complementaria con su fecha y autor. No modifica la consulta original y no podrá editarse ni eliminarse.
                        </p>
                        <v-textarea
                            v-model="addendumContent"
                            label="Contenido del addendum"
                            rows="5"
                            counter="5000"
                            maxlength="5000"
                            auto-grow
                            variant="outlined"
                        />
                    </v-card-text>
                    <v-card-actions>
                        <v-spacer />
                        <v-btn variant="text" :disabled="addendumSubmitting" @click="addendumDialog = false">Cancelar</v-btn>
                        <v-btn
                            color="primary"
                            variant="flat"
                            :loading="addendumSubmitting"
                            :disabled="(addendumContent?.trim().length || 0) < 5"
                            @click="submitAddendum"
                        >Guardar addendum</v-btn>
                    </v-card-actions>
                </v-card>
            </v-dialog>

            <div class="v2-show__grid">
                <!-- Left Sidebar -->
                <div class="v2-show__sidebar">
                    <div v-if="consultation.patient" class="d-flex flex-column ga-3">
                        <v-card rounded="xl" elevation="0" border>
                            <PatientProfileCard :patient="consultation.patient" size="full" />
                            <div v-if="!isPatientView" class="px-4 pb-4 text-center">
                                <v-btn variant="tonal" size="small" prepend-icon="mdi-account-edit" @click="patientEditOpen = true">Editar datos</v-btn>
                            </div>
                        </v-card>
                        <PatientQuickEditDialog v-if="!isPatientView" v-model="patientEditOpen" :patient="consultation.patient" />

                        <PatientAntecedentsCard v-if="!isPatientView" :patient="consultation.patient" @updated="reloadPatient" />
                        <PreviousConsultationsCard v-if="!isPatientView" :patient-id="consultation.patient.id" :exclude-id="consultation.id" />

                        <!-- Notas generales del paciente (patients.medical_notes) -->
                        <v-card v-if="consultation.patient.medical_notes" variant="outlined" rounded="xl" class="pa-3">
                            <p class="text-subtitle-2 font-weight-medium mb-2">
                                <v-icon size="small" class="mr-1">mdi-note-text-outline</v-icon>
                                Notas del paciente
                            </p>
                            <p class="text-body-2 text-medium-emphasis" style="white-space: pre-wrap;">{{ consultation.patient.medical_notes }}</p>
                        </v-card>

                        <!-- Historical Diagnoses -->
                        <v-card v-if="historicalDiagnoses && historicalDiagnoses.length" variant="outlined" rounded="xl" class="pa-3">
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
                                        <v-chip
                                            size="x-small"
                                            color="primary"
                                            variant="tonal"
                                            class="mr-2"
                                        >{{ diag.code_system === 'custom' ? 'PERS' : diag.code }}</v-chip>
                                    </template>
                                    <v-list-item-title class="text-body-2" style="white-space: normal;">{{ diag.name || diag.description }}</v-list-item-title>
                                    <v-list-item-subtitle v-if="diag.date || diag.consulted_at" class="text-caption mt-1">
                                        {{ new Date(diag.date || diag.consulted_at).toLocaleDateString('es-MX', { day: '2-digit', month: 'short', year: 'numeric' }) }}
                                    </v-list-item-subtitle>
                                </v-list-item>
                            </v-list>
                            <p v-if="historicalDiagnoses.length > 10" class="text-caption text-medium-emphasis mt-2">
                                y {{ historicalDiagnoses.length - 10 }} m&aacute;s...
                            </p>
                        </v-card>
                    </div>
                </div>

                <!-- Right Content -->
                <div class="v2-show__content">
                    <v-card variant="elevated">
                        <v-tabs v-model="activeTab" color="primary">
                            <v-tab v-if="!isQuestionnaire" value="resumen">Resumen</v-tab>
                            <v-tab v-if="!isQuestionnaire" value="diagnosticos">Diagnósticos</v-tab>
                            <v-tab v-if="!isQuestionnaire" value="receta">Receta</v-tab>
                            <v-tab v-if="!isQuestionnaire" value="ordenes">Órdenes</v-tab>
                            <v-tab v-if="!isQuestionnaire" value="vacunas">Vacunas</v-tab>
                            <v-tab v-if="!isQuestionnaire && !isPatientView" value="nota_quirurgica">Nota Quirúrgica</v-tab>
                            <v-tab v-if="consultation.specialty_code" :value="'especialidad'">{{ specialtyLabel }}</v-tab>
                            <v-tab v-if="dermatomes_enabled && !isQuestionnaire" value="dermatomas">Dermatomas</v-tab>
                            <v-tab v-if="!isQuestionnaire && !isPatientView" value="medico_virtual">Médico Virtual</v-tab>
                        </v-tabs>
                        <v-tabs-window v-model="activeTab">
                            <!-- Tab 1: Resumen -->
                            <v-tabs-window-item value="resumen">
                                <div class="v2-tab-content">
                                    <!-- General Info Grid -->
                                    <div class="v2-info-grid">
                                        <div class="v2-info-card">
                                            <span class="v2-info-card__label">Fecha</span>
                                            <span class="v2-info-card__value">{{ formattedDate }}</span>
                                        </div>
                                        <div class="v2-info-card">
                                            <span class="v2-info-card__label">Tipo de Visita</span>
                                            <span class="v2-info-card__value">{{ consultation.visit_kind || '—' }}</span>
                                        </div>
                                        <div class="v2-info-card">
                                            <span class="v2-info-card__label">Costo</span>
                                            <span class="v2-info-card__value">{{ formattedCost }}</span>
                                        </div>
                                        <div v-if="consultation.service" class="v2-info-card">
                                            <span class="v2-info-card__label">Servicio</span>
                                            <span class="v2-info-card__value">{{ consultation.service.name }}</span>
                                        </div>
                                        <div v-if="consultation.clinic_or_hospital" class="v2-info-card">
                                            <span class="v2-info-card__label">Clínica u hospital</span>
                                            <span class="v2-info-card__value">{{ consultation.clinic_or_hospital }}</span>
                                        </div>
                                        <div v-if="consultation.allergy_status" class="v2-info-card">
                                            <span class="v2-info-card__label">Alergias</span>
                                            <span class="v2-info-card__value">{{ allergyStatusLabel }}</span>
                                        </div>
                                    </div>

                                    <!-- Vitals -->
                                    <div>
                                        <h3 class="v2-section-title">Signos Vitales</h3>
                                        <div class="v2-vitals-grid">
                                            <div class="v2-info-card">
                                                <span class="v2-info-card__label">Peso (kg)</span>
                                                <span class="v2-info-card__value">{{ consultation.weight_kg ?? '—' }}</span>
                                            </div>
                                            <div class="v2-info-card">
                                                <span class="v2-info-card__label">Talla (m)</span>
                                                <span class="v2-info-card__value">{{ consultation.height_m ?? '—' }}</span>
                                            </div>
                                            <div class="v2-info-card">
                                                <span class="v2-info-card__label">IMC</span>
                                                <span class="v2-info-card__value">
                                                    {{ consultation.bmi ?? '—' }}
                                                    <v-chip v-if="bmiCategory" :color="bmiCategory.severity" variant="flat" size="small" style="margin-left: 8px;">{{ bmiCategory.label }}</v-chip>
                                                </span>
                                            </div>
                                            <div class="v2-info-card">
                                                <span class="v2-info-card__label">Temp (°C)</span>
                                                <span class="v2-info-card__value">{{ consultation.temperature_c ?? '—' }}</span>
                                            </div>
                                            <div class="v2-info-card">
                                                <span class="v2-info-card__label">Glucosa</span>
                                                <span class="v2-info-card__value">{{ consultation.glucose_mg_dl ?? '—' }}</span>
                                            </div>
                                            <div class="v2-info-card v2-info-card--wide">
                                                <span class="v2-info-card__label">T.A. (mmHg)</span>
                                                <span class="v2-info-card__value">
                                                    <template v-if="consultation.bp_systolic && consultation.bp_diastolic">
                                                        {{ consultation.bp_systolic }}/{{ consultation.bp_diastolic }}
                                                    </template>
                                                    <template v-else>—</template>
                                                </span>
                                            </div>
                                            <div class="v2-info-card">
                                                <span class="v2-info-card__label">FC / FR / SatO2</span>
                                                <span class="v2-info-card__value">
                                                    {{ consultation.pulse ?? '-' }} / {{ consultation.respiratory_rate ?? '-' }} / {{ consultation.oxygen_saturation ?? '-' }}%
                                                </span>
                                            </div>
                                        </div>
                                    </div>

                                    <!-- SOAP Sections — SOLO médico: la nota clínica no se
                                         muestra en el portal del paciente (regla 2026-07-13) -->
                                    <div v-if="!isPatientView">
                                        <h3 class="v2-section-title">Nota Médica</h3>

                                        <div v-if="consultation.reason" class="v2-soap-card v2-soap-card--reason">
                                            <span class="v2-soap-card__label">Motivo:</span>
                                            {{ consultation.reason }}
                                        </div>

                                        <div class="v2-soap-grid">
                                            <div class="v2-soap-card">
                                                <span class="v2-soap-card__label">Subjetivo (S):</span>
                                                <span class="whitespace-pre-wrap">{{ consultation.subjective || '—' }}</span>
                                            </div>
                                            <div class="v2-soap-card">
                                                <span class="v2-soap-card__label">Objetivo (O):</span>
                                                <span class="whitespace-pre-wrap">{{ consultation.objective || '—' }}</span>
                                            </div>
                                            <div class="v2-soap-card">
                                                <span class="v2-soap-card__label">Análisis (A):</span>
                                                <span class="whitespace-pre-wrap">{{ consultation.assessment || '—' }}</span>
                                            </div>
                                            <div class="v2-soap-card">
                                                <span class="v2-soap-card__label">Plan (P):</span>
                                                <span class="whitespace-pre-wrap">{{ consultation.plan || '—' }}</span>
                                            </div>
                                        </div>

                                        <div class="d-flex flex-column ga-3 mt-3">
                                            <div v-if="consultation.review_of_systems" class="v2-soap-card">
                                                <span class="v2-soap-card__label">Revisión por sistemas:</span>
                                                <span style="white-space: pre-wrap;">{{ consultation.review_of_systems }}</span>
                                            </div>
                                            <div v-if="consultation.physical_exam" class="v2-soap-card">
                                                <span class="v2-soap-card__label">{{ $page.props.userCustomization?.custom_texts?.label_examen_fisico_detallado || 'Examen físico detallado' }}:</span>
                                                <span style="white-space: pre-wrap;">{{ consultation.physical_exam }}</span>
                                            </div>
                                            <div v-if="consultation.extra_notes" class="v2-soap-card">
                                                <span class="v2-soap-card__label">Notas adicionales:</span>
                                                <span style="white-space: pre-wrap;">{{ consultation.extra_notes }}</span>
                                            </div>
                                        </div>
                                    </div>

                                    <!-- Clinical Photos -->
                                    <div>
                                        <h3 class="v2-section-title">Fotografías Clínicas</h3>
                                        <PhotoUploaderV2
                                            :consultation-id="consultation.id"
                                            :patient-id="consultation.patient_id"
                                            :readonly="!!consultation.approved_at"
                                        />
                                    </div>
                                </div>
                            </v-tabs-window-item>

                            <!-- Tab 2: Diagnósticos -->
                            <v-tabs-window-item value="diagnosticos">
                                <div v-if="consultation.diagnoses && consultation.diagnoses.length > 0" class="v2-diagnoses">
                                    <div
                                        v-for="diag in consultation.diagnoses"
                                        :key="diag.id"
                                        class="v2-diagnosis-row"
                                    >
                                        <v-chip color="primary" variant="flat" size="small">{{ diag.code_system === 'custom' ? 'PERSONAL' : diag.code }}</v-chip>
                                        <span class="v2-diagnosis-row__desc">
                                            {{ diag.description }}
                                            <span v-if="diag.notes" class="d-block text-caption text-medium-emphasis" style="white-space: pre-wrap;">{{ diag.notes }}</span>
                                        </span>
                                        <v-chip v-if="diag.is_primary" color="warning" variant="flat" size="small">Principal</v-chip>
                                    </div>
                                </div>
                                <div v-else class="v2-empty-tab">No hay diagnósticos registrados.</div>
                            </v-tabs-window-item>

                            <!-- Tab 3: Receta -->
                            <v-tabs-window-item value="receta">
                                <v-data-table
                                    :items="consultation.prescriptions || []"
                                    :headers="[
                                        { title: tr('Medicamento'), key: 'medication', sortable: true },
                                        { title: tr('Vía'), key: 'route' },
                                        { title: tr('Presentación'), key: 'presentation' },
                                        { title: tr('Dosis'), key: 'dosage' },
                                        { title: tr('Frecuencia'), key: 'frequency' },
                                        { title: tr('Duración'), key: 'duration' },
                                        { title: tr('Grupo controlado'), key: 'controlled_group' },
                                        { title: tr('Notas'), key: 'notes' },
                                    ]"
                                    density="comfortable"
                                    hover
                                >
                                    <template #item.controlled_group="{ item }">{{ item.controlled_group ? `Grupo ${item.controlled_group}` : '—' }}</template>
                                    <template #item.medication="{ item }">
                                        <div>
                                            <span class="v2-cell-primary">{{ item.medication }}</span>
                                            <span v-if="item.medication_id" class="v2-cell-catalog">
                                                <v-icon size="x-small">mdi-link</v-icon> Catálogo
                                            </span>
                                        </div>
                                    </template>
                                    <template #no-data>No hay medicamentos prescritos.</template>
                                </v-data-table>
                            </v-tabs-window-item>

                            <!-- Tab 5: Órdenes -->
                            <v-tabs-window-item value="ordenes">
                                <div v-if="consultation.orders && consultation.orders.length > 0" class="v2-orders">
                                    <v-card
                                        v-for="o in consultation.orders"
                                        :key="o.id"
                                        variant="outlined"
                                    >
                                        <div class="v2-order-item">
                                            <v-chip :text="o.type" color="secondary" variant="flat" size="small" />
                                            <div class="v2-order-item__content" v-html="htmlOrdenSeguro(o.content)"></div>
                                            <p v-if="o.notes" class="v2-order-item__notes">Nota: {{ o.notes }}</p>
                                        </div>
                                    </v-card>
                                </div>
                                <div v-else class="v2-empty-tab">No hay órdenes médicas.</div>

                                <!-- Estudios solicitados (Residente, dictado): el controlador ya los cargaba y no se pintaban (D-14). -->
                                <div v-if="consultation.study_orders?.length" class="v2-orders mt-4">
                                    <h3 class="v2-section-title">Estudios solicitados</h3>
                                    <v-card v-for="s in consultation.study_orders" :key="s.id" variant="outlined">
                                        <div class="v2-order-item">
                                            <v-chip :text="s.type" color="secondary" variant="flat" size="small" />
                                            <div class="text-body-2 font-weight-medium">{{ s.study_name }}</div>
                                            <p v-if="s.instructions" class="v2-order-item__notes" style="white-space: pre-wrap;">Indicaciones: {{ s.instructions }}</p>
                                        </div>
                                    </v-card>
                                </div>
                            </v-tabs-window-item>

                            <!-- Tab 6: Vacunas -->
                            <v-tabs-window-item value="vacunas">
                                <v-data-table
                                    :items="consultation.vaccines || []"
                                    :headers="[
                                        { title: tr('Vacuna'), key: 'vaccine_name', sortable: true },
                                        { title: trEn('vacuna')('Dosis'), key: 'dose_type' },
                                        { title: tr('Fecha'), key: 'application_date' },
                                        { title: tr('Lote'), key: 'lot_number' },
                                        { title: tr('Caducidad'), key: 'expiry_date' },
                                        { title: tr('Fabricante'), key: 'manufacturer' },
                                        { title: tr('Código'), key: 'vaccine_code' },
                                        { title: tr('Notas'), key: 'notes' },
                                    ]"
                                    density="comfortable"
                                    hover
                                >
                                    <template #item.application_date="{ item }">{{ formatDateOnly(item.application_date) }}</template>
                                    <template #item.expiry_date="{ item }">{{ formatDateOnly(item.expiry_date) }}</template>
                                    <template #item.vaccine_code="{ item }">{{ item.vaccine_code || '-' }}</template>
                                    <template #item.lot_number="{ item }">{{ item.lot_number || '-' }}</template>
                                    <template #item.manufacturer="{ item }">{{ item.manufacturer || '-' }}</template>
                                    <template #no-data>No hay vacunas registradas.</template>
                                </v-data-table>
                            </v-tabs-window-item>

                            <!-- Tab 7: Nota Quirúrgica -->
                            <v-tabs-window-item value="nota_quirurgica">
                                <!-- Columnas reales de consultation_surgical_notes (antes leía procedure_name, start_time, end_time,
                                     description y notes, que no existen, y solo se veía el cirujano; D-14). -->
                                <div v-if="consultation.surgical_note" class="v2-tab-content">
                                    <div class="v2-info-grid">
                                        <div class="v2-info-card">
                                            <span class="v2-info-card__label">Cirujano</span>
                                            <span class="v2-info-card__value">{{ consultation.surgical_note.surgeon || '—' }}</span>
                                        </div>
                                        <div class="v2-info-card">
                                            <span class="v2-info-card__label">Anestesiólogo</span>
                                            <span class="v2-info-card__value">{{ consultation.surgical_note.anesthesiologist || '—' }}</span>
                                        </div>
                                        <div class="v2-info-card">
                                            <span class="v2-info-card__label">Ayudantes</span>
                                            <span class="v2-info-card__value">{{ consultation.surgical_note.assistants || '—' }}</span>
                                        </div>
                                        <div class="v2-info-card">
                                            <span class="v2-info-card__label">Tiempo quirúrgico</span>
                                            <span class="v2-info-card__value">{{ consultation.surgical_note.surgery_time != null ? `${consultation.surgical_note.surgery_time} min` : '—' }}</span>
                                        </div>
                                    </div>
                                    <div class="v2-soap-grid">
                                        <div class="v2-soap-card">
                                            <span class="v2-soap-card__label">Diagnóstico preoperatorio</span>
                                            <span style="white-space: pre-wrap;">{{ consultation.surgical_note.diagnosis_pre_op || '—' }}</span>
                                        </div>
                                        <div class="v2-soap-card">
                                            <span class="v2-soap-card__label">Diagnóstico posoperatorio</span>
                                            <span style="white-space: pre-wrap;">{{ consultation.surgical_note.diagnosis_post_op || '—' }}</span>
                                        </div>
                                    </div>
                                    <div class="v2-soap-card">
                                        <span class="v2-soap-card__label">Hallazgos</span>
                                        <span style="white-space: pre-wrap;">{{ consultation.surgical_note.findings || '—' }}</span>
                                    </div>
                                    <div class="v2-soap-card">
                                        <span class="v2-soap-card__label">Descripción del procedimiento</span>
                                        <span style="white-space: pre-wrap;">{{ consultation.surgical_note.procedure_description || '—' }}</span>
                                    </div>
                                </div>
                                <div v-else class="v2-empty-tab">No hay nota quirúrgica.</div>
                            </v-tabs-window-item>

                            <!-- Tab: Especialidad (si aplica) -->
                            <v-tabs-window-item v-if="consultation.specialty_code" value="especialidad">
                                <div class="v2-tab-content">
                                    <div class="flex items-center gap-2 mb-4">
                                        <v-chip color="primary" variant="flat" size="small">{{ specialtyLabel }}</v-chip>
                                        <span class="v2-cell-secondary">v{{ consultation.specialty_version || 1 }}</span>
                                    </div>

                                    <!-- Cuestionario clínico: vista dedicada de puntaje BRUTO -->
                                    <QuestionnaireResultView
                                        v-if="consultation.specialty_code === 'questionnaires'"
                                        :application="consultation.questionnaire_application"
                                    />

                                    <!-- specialty_data (genérico, otras especialidades) -->
                                    <div v-else-if="consultation.specialty_data && Object.keys(consultation.specialty_data).length > 0">
                                        <h3 class="v2-section-title">Datos Clínicos de Especialidad</h3>
                                        <div v-for="(section, sectionKey) in consultation.specialty_data" :key="sectionKey" class="mb-4">
                                            <h4 class="v2-subsection-title">{{ formatKey(sectionKey) }}</h4>
                                            <div v-if="typeof section === 'object' && !Array.isArray(section)" class="v2-info-grid">
                                                <div v-for="(val, key) in section" :key="key" class="v2-info-card">
                                                    <span class="v2-info-card__label">{{ formatKey(key) }}</span>
                                                    <span class="v2-info-card__value">{{ formatValue(val) }}</span>
                                                </div>
                                            </div>
                                            <div v-else-if="Array.isArray(section)" class="space-y-2">
                                                <div v-for="(item, idx) in section" :key="idx" class="v2-info-card">
                                                    <template v-if="typeof item === 'object'">
                                                        <span v-for="(v, k) in item" :key="k" class="mr-3">
                                                            <span class="v2-cell-secondary">{{ formatKey(k) }}:</span> {{ v }}
                                                        </span>
                                                    </template>
                                                    <template v-else>{{ item }}</template>
                                                </div>
                                            </div>
                                            <div v-else class="text-sm">{{ section }}</div>
                                        </div>
                                    </div>
                                    <div v-else class="v2-empty-tab">No hay datos de especialidad registrados.</div>

                                    <!-- specialty_visual_data -->
                                    <div v-if="consultation.specialty_visual_data && Object.keys(consultation.specialty_visual_data).length > 0" class="mt-6">
                                        <h3 class="v2-section-title">Datos Visuales</h3>
                                        <div v-for="(section, sectionKey) in consultation.specialty_visual_data" :key="sectionKey" class="mb-4">
                                            <h4 class="v2-subsection-title">{{ formatKey(sectionKey) }}</h4>
                                            <div v-if="Array.isArray(section)">
                                                <div v-for="(item, idx) in section" :key="idx" class="v2-info-card mb-1">
                                                    <span v-for="(v, k) in item" :key="k" class="mr-3">
                                                        <span class="v2-cell-secondary">{{ formatKey(k) }}:</span> {{ v }}
                                                    </span>
                                                </div>
                                            </div>
                                            <div v-else-if="typeof section === 'object'" class="v2-info-grid">
                                                <div v-for="(val, key) in section" :key="key" class="v2-info-card">
                                                    <span class="v2-info-card__label">{{ formatKey(key) }}</span>
                                                    <span class="v2-info-card__value">{{ formatValue(val) }}</span>
                                                </div>
                                            </div>
                                            <div v-else class="text-sm">{{ section }}</div>
                                        </div>
                                    </div>
                                </div>
                            </v-tabs-window-item>

                            <!-- Tab: Dermatomas (Fase E — solo médicos con permiso 'dermatomas') -->
                            <v-tabs-window-item v-if="dermatomes_enabled" value="dermatomas">
                                <div class="v2-tab-content">
                                    <DermatomesTab
                                        :consultation-id="consultation.id"
                                        :patient-gender="consultation.patient?.sex || consultation.patient?.gender || null"
                                    />
                                </div>
                            </v-tabs-window-item>

                            <!-- Tab: Médico Virtual -->
                            <v-tabs-window-item value="medico_virtual">
                                <div class="v2-tab-content">
                                    <v-card variant="outlined" class="v2-virtual-doctor__notice">
                                        <div class="v2-virtual-doctor__notice-content">
                                            <v-icon size="small">mdi-alert</v-icon>
                                            Este módulo es un apoyo: no da diagnósticos automáticos ni sustituye el juicio clínico. La decisión es del médico tratante.
                                        </div>
                                    </v-card>

                                    <v-card variant="flat" class="v2-virtual-doctor__context">
                                        <div class="v2-virtual-doctor__notice-content">
                                            <v-icon size="small">mdi-information</v-icon>
                                            Contexto clínico automático: consulta actual, consultas previas, laboratorios previos,
                                            antecedentes, edad y sexo del paciente.
                                        </div>
                                    </v-card>

                                    <div>
                                        <label class="v2-label">Pregunta</label>
                                        <v-textarea
                                            v-model="virtualDoctorQuestion"
                                            rows="4"
                                            variant="outlined"
                                            class="w-full"
                                            placeholder="Ej: Con base en esta consulta, ¿qué diagnósticos diferenciales consideras?"
                                        />
                                    </div>

                                    <div class="v2-virtual-doctor__actions">
                                        <v-btn
                                            prepend-icon="mdi-creation"
                                            variant="flat" color="primary"
                                            :loading="virtualDoctorLoading"
                                            :disabled="virtualDoctorLoading"
                                            @click="askVirtualDoctor"
                                        >Consultar</v-btn>
                                        <v-btn
                                            prepend-icon="mdi-delete"
                                            variant="outlined"
                                            @click="clearVirtualDoctor"
                                        >Limpiar</v-btn>
                                    </div>

                                    <!-- Loading state with skeleton -->
                                    <div v-if="virtualDoctorLoading" class="v2-virtual-doctor__loading">
                                        <v-skeleton-loader type="paragraph" />
                                    </div>

                                    <div v-else-if="virtualDoctorError" class="v2-virtual-doctor__error">
                                        {{ virtualDoctorError }}
                                    </div>

                                    <div v-else-if="virtualDoctorAnswer" class="prose prose-sm max-w-none">
                                        <div v-html="markdownSeguro(virtualDoctorAnswer)"></div>
                                    </div>

                                    <div v-else-if="!consultation.virtual_doctor_notes" class="v2-cell-secondary">
                                        Escribe una pregunta y presiona "Consultar".
                                    </div>

                                    <!-- Saved AI notes from previous queries -->
                                    <div v-if="consultation.virtual_doctor_notes && !virtualDoctorAnswer && !virtualDoctorLoading" class="mt-4">
                                        <v-divider class="mb-3" />
                                        <div class="text-caption font-weight-bold text-medium-emphasis mb-2">Consultas previas al Médico Virtual</div>
                                        <div class="prose prose-sm max-w-none" v-html="markdownSeguro(consultation.virtual_doctor_notes)"></div>
                                    </div>
                                </div>
                            </v-tabs-window-item>
                        </v-tabs-window>
                    </v-card>
                </div>
            </div>
        </div>

        <ReportCreationModal
            :show="showReportModal"
            :consultation-id="consultation.id"
            :patient-id="consultation.patient_id"
            :consultation="consultation"
            :templates="insuranceReportTemplates"
            @close="showReportModal = false"
        />

        <!-- Template selector dialog -->
        <v-dialog v-model="templateDialog" max-width="520">
            <v-card rounded="xl">
                <v-card-title class="text-h6 pa-4">{{ templateDialogTitle }}</v-card-title>
                <v-card-text class="pa-4 pt-0">
                    <v-list>
                        <v-list-item
                            v-for="t in templateDialogItems"
                            :key="t.id"
                            @click="openPdfWithTemplate(templateDialogType, t.id)"
                            rounded="lg"
                            class="mb-2"
                            border
                        >
                            <template #prepend>
                                <v-icon :color="t.is_active ? 'primary' : 'grey'">{{ t.paper_label ? 'mdi-printer-outline' : 'mdi-file-document-outline' }}</v-icon>
                            </template>
                            <v-list-item-title>{{ t.name }}</v-list-item-title>
                            <v-list-item-subtitle v-if="t.paper_label || t.is_active">
                                {{ [t.paper_label, t.is_active ? tr('Predeterminada') : null].filter(Boolean).join(' · ') }}
                            </v-list-item-subtitle>
                            <template #append>
                                <div class="d-flex ga-1">
                                    <v-btn
                                        v-if="t.paper_label"
                                        size="small"
                                        variant="text"
                                        prepend-icon="mdi-download"
                                        title="Descargar el PDF e imprimirlo desde Vista Previa"
                                        @click.stop="openPdfWithTemplate(templateDialogType, t.id, true)"
                                    >Descargar</v-btn>
                                    <v-btn size="small" variant="tonal" color="primary">Usar</v-btn>
                                </div>
                            </template>
                        </v-list-item>
                    </v-list>
                    <p v-if="templateDialogItems.some((t) => t.paper_label)" class="text-caption text-medium-emphasis mb-0">
                        Media carta: en el cuadro de impresión elige papel «Media carta» y escala 100 %. Si el texto sale
                        atravesado, ajusta una sola vez «Girar para la impresora» en Plantillas → Hoja; mientras, usa «Descargar».
                    </p>
                </v-card-text>
                <v-card-actions class="pa-4 pt-0">
                    <v-spacer />
                    <v-btn variant="text" @click="templateDialog = false">Cancelar</v-btn>
                    <v-btn variant="text" color="primary" @click="openPdfWithTemplate(templateDialogType, null)">Usar sin plantilla</v-btn>
                </v-card-actions>
            </v-card>
        </v-dialog>

        <!-- Insurance Reports Dialog -->
        <v-dialog v-model="showInformesDialog" max-width="550">
            <v-card rounded="xl">
                <v-card-title class="d-flex align-center ga-3 pa-4">
                    <v-avatar color="warning" size="40"><v-icon icon="mdi-shield-check" /></v-avatar>
                    <div>
                        <div class="text-h6 font-weight-bold">Informe para Aseguradora</div>
                        <div class="text-caption text-medium-emphasis">La IA llenara el formulario con los datos del expediente</div>
                    </div>
                </v-card-title>
                <v-card-text>
                    <v-alert v-if="informesError" type="error" variant="tonal" density="compact" class="mb-3" closable @click:close="informesError = null">{{ informesError }}</v-alert>

                    <!-- Generated reports -->
                    <div v-if="generatedReports.length" class="mb-4">
                        <div class="text-subtitle-2 text-medium-emphasis mb-2">Informes generados</div>
                        <v-card v-for="report in generatedReports" :key="report.id" variant="tonal" color="success" rounded="lg" class="pa-3 mb-2">
                            <div class="d-flex align-center justify-space-between">
                                <div>
                                    <div class="text-body-2 font-weight-bold">{{ report.aseguradora_name }}</div>
                                    <div class="text-caption">{{ report.fields_filled }}/{{ report.fields_total }} campos · {{ report.created_at }}</div>
                                </div>
                                <div class="d-flex ga-1">
                                    <v-btn icon="mdi-download" variant="text" size="small" color="success" :href="route('clinical.consultations.informes.download', report.id)" target="_blank" />
                                    <v-btn icon="mdi-refresh" variant="text" size="small" color="warning" title="Regenerar" :loading="deletingReport === report.id" @click="regenerateReport(report)" />
                                </div>
                            </div>
                        </v-card>
                    </div>

                    <v-divider v-if="generatedReports.length" class="mb-3" />
                    <div v-if="generatedReports.length" class="text-subtitle-2 text-medium-emphasis mb-2">Generar nuevo informe</div>

                    <div v-if="aseguradoras.length" class="d-flex flex-column ga-2">
                        <v-card
                            v-for="aseg in aseguradoras"
                            :key="aseg.key"
                            :variant="selectedAseguradora === aseg.key ? 'tonal' : 'outlined'"
                            :color="selectedAseguradora === aseg.key ? 'primary' : undefined"
                            :class="selectedAseguradora === aseg.key ? 'border-thin border-opacity-100' : ''"
                            :style="selectedAseguradora === aseg.key ? 'border-color: rgb(29,158,117)' : ''"
                            rounded="lg"
                            class="pa-3 cursor-pointer"
                            @click="selectedAseguradora = aseg.key"
                        >
                            <div class="d-flex align-center justify-space-between">
                                <div>
                                    <div class="text-body-1 font-weight-bold">{{ aseg.name }}</div>
                                    <div class="text-caption" :class="selectedAseguradora === aseg.key ? '' : 'text-medium-emphasis'">{{ aseg.fields_count }} campos en formulario</div>
                                </div>
                                <v-icon v-if="selectedAseguradora === aseg.key" icon="mdi-check-circle" color="primary" />
                            </div>
                        </v-card>
                    </div>
                    <div v-else-if="!informesError" class="text-center pa-4">
                        <v-progress-circular indeterminate size="24" />
                    </div>
                </v-card-text>
                <v-card-actions class="pa-4">
                    <v-spacer />
                    <v-btn variant="text" @click="showInformesDialog = false">Cancelar</v-btn>
                    <v-btn
                        color="warning"
                        variant="flat"
                        prepend-icon="mdi-creation"
                        :loading="informesLoading"
                        :disabled="!selectedAseguradora || informesLoading"
                        @click="generateInforme"
                    >Generar con IA</v-btn>
                </v-card-actions>
            </v-card>
        </v-dialog>
        <CierreConsulta v-if="!isPatientView" :consultation="consultation" @imprimir-receta="openTemplateSelector('prescription')" />
    </LayoutV2>
</template>

<style scoped>
.v2-show {
    max-width: 1400px;
    margin: 0 auto;
    display: flex;
    flex-direction: column;
    gap: 16px;
}

/* ── Actions bar ── */
.v2-show__actions {
    display: flex;
    align-items: center;
    justify-content: space-between;
    flex-wrap: wrap;
    gap: 12px;
}

.v2-show__back-link {
    display: inline-flex;
    align-items: center;
    gap: 8px;
    font-size: 14px;
    color: var(--md3-on-surface-var, #49454F);
    text-decoration: none;
    padding: 8px 12px;
    border-radius: 8px;
    transition: background 150ms;
}
.v2-show__back-link:hover {
    background: var(--md3-surface-cont-high, #EEEEEE);
}

.v2-show__action-group {
    display: flex;
    flex-wrap: wrap;
    gap: 8px;
}

/* ── Legal Banner ── */
.v2-show__legal-banner {
    border-color: #F59E0B !important;
    background: #FFFBEB !important;
}
.md3-dark .v2-show__legal-banner {
    background: rgba(245, 158, 11, 0.1) !important;
    border-color: rgba(245, 158, 11, 0.3) !important;
}

.v2-show__legal-content {
    display: flex;
    align-items: center;
    gap: 10px;
    font-size: 13px;
    color: #92400E;
}
.v2-show__legal-content p {
    margin: 0;
}
.v2-show__legal-content i {
    color: #D97706;
    flex-shrink: 0;
}
.md3-dark .v2-show__legal-content {
    color: #FCD34D;
}
.md3-dark .v2-show__legal-content i {
    color: #FBBF24;
}

/* ── Grid ── */
.v2-show__grid {
    display: grid;
    gap: 24px;
    grid-template-columns: 1fr 2fr;
}
@media (max-width: 1024px) {
    .v2-show__grid {
        grid-template-columns: 1fr;
    }
}

.v2-show__sidebar {
    min-width: 0;
}

.v2-show__content {
    min-width: 0;
}

/* ── Tab content ── */
.v2-tab-content {
    display: flex;
    flex-direction: column;
    gap: 20px;
}

/* ── Info cards grid ── */
.v2-info-grid {
    display: grid;
    gap: 12px;
    grid-template-columns: repeat(auto-fill, minmax(180px, 1fr));
}

.v2-info-card {
    background: var(--md3-surface-cont-high, #EEEEEE);
    border-radius: 12px;
    padding: 12px;
}
.v2-info-card--wide {
    grid-column: span 2;
}

.v2-info-card__label {
    display: block;
    font-size: 11px;
    font-weight: 600;
    text-transform: uppercase;
    letter-spacing: 0.5px;
    color: var(--md3-on-surface-var, #49454F);
    margin-bottom: 4px;
}

.v2-info-card__value {
    display: flex;
    align-items: center;
    font-size: 18px;
    font-weight: 700;
    color: var(--md3-on-surface, #1C1B1F);
}

/* ── Vitals grid ── */
.v2-vitals-grid {
    display: grid;
    gap: 12px;
    grid-template-columns: repeat(auto-fill, minmax(160px, 1fr));
}

/* ── Section titles ── */
.v2-section-title {
    font-size: 12px;
    font-weight: 700;
    text-transform: uppercase;
    letter-spacing: 0.5px;
    color: var(--md3-on-surface-var, #49454F);
    margin: 0 0 12px;
}

.v2-subsection-title {
    font-size: 11px;
    font-weight: 600;
    text-transform: uppercase;
    letter-spacing: 0.3px;
    color: var(--md3-on-surface-var, #49454F);
    margin: 0 0 8px;
    padding-bottom: 4px;
    border-bottom: 1px solid var(--md3-outline-variant, #CAC4D0);
}

/* ── SOAP cards ── */
.v2-soap-grid {
    display: grid;
    gap: 12px;
    grid-template-columns: repeat(auto-fit, minmax(280px, 1fr));
}

.v2-soap-card {
    background: var(--md3-surface-cont-high, #EEEEEE);
    border-radius: 12px;
    padding: 14px;
    font-size: 14px;
    color: var(--md3-on-surface, #1C1B1F);
}

.v2-soap-card--reason {
    background: rgba(13, 148, 136, 0.08);
    border: 1px solid rgba(13, 148, 136, 0.2);
}
.md3-dark .v2-soap-card--reason {
    background: rgba(94, 234, 212, 0.08);
    border-color: rgba(94, 234, 212, 0.2);
}

.v2-soap-card__label {
    display: block;
    font-weight: 700;
    font-size: 13px;
    margin-bottom: 6px;
    color: var(--md3-on-surface-var, #49454F);
}

/* ── Diagnoses ── */
.v2-diagnoses {
    display: flex;
    flex-direction: column;
    gap: 8px;
}

.v2-diagnosis-row {
    display: flex;
    align-items: center;
    gap: 10px;
    padding: 12px;
    background: var(--md3-surface-cont-high, #EEEEEE);
    border-radius: 12px;
}

.v2-diagnosis-row__desc {
    flex: 1;
    font-size: 14px;
    font-weight: 500;
    color: var(--md3-on-surface, #1C1B1F);
}

/* ── Orders ── */
.v2-orders {
    display: flex;
    flex-direction: column;
    gap: 12px;
}

.v2-order-item {
    display: flex;
    flex-direction: column;
    gap: 8px;
}

.v2-order-item__content {
    font-size: 13px;
    font-family: monospace;
    background: var(--md3-surface-cont-high, #EEEEEE);
    padding: 8px;
    border-radius: 8px;
    color: var(--md3-on-surface, #1C1B1F);
}

.v2-order-item__notes {
    font-size: 12px;
    color: var(--md3-on-surface-var, #49454F);
    margin: 0;
}

/* ── Empty tab ── */
.v2-empty-tab {
    text-align: center;
    padding: 40px 16px;
    color: var(--md3-on-surface-var, #49454F);
    font-style: italic;
    font-size: 14px;
}

/* ── Cell styles (reused) ── */
.v2-cell-primary {
    display: block;
    font-weight: 500;
    color: var(--md3-on-surface, #1C1B1F);
}

.v2-cell-secondary {
    font-size: 12px;
    color: var(--md3-on-surface-var, #49454F);
}

.v2-cell-catalog {
    display: block;
    font-size: 11px;
    color: #0D9488;
}

.v2-label {
    display: block;
    font-size: 14px;
    font-weight: 500;
    color: var(--md3-on-surface, #1C1B1F);
    margin-bottom: 6px;
}

/* ── Virtual Doctor ── */
.v2-virtual-doctor__notice {
    border-color: #F59E0B !important;
}

.v2-virtual-doctor__notice-content {
    display: flex;
    align-items: flex-start;
    gap: 10px;
    font-size: 13px;
    color: var(--md3-on-surface-var, #49454F);
}

.v2-virtual-doctor__context {
    margin-top: -8px;
}

.v2-virtual-doctor__actions {
    display: flex;
    gap: 8px;
}

.v2-virtual-doctor__loading {
    padding: 16px 0;
}

.v2-virtual-doctor__error {
    padding: 12px;
    border-radius: 12px;
    background: rgba(179, 38, 30, 0.08);
    border: 1px solid rgba(179, 38, 30, 0.2);
    color: #B3261E;
    font-size: 14px;
}
.md3-dark .v2-virtual-doctor__error {
    background: rgba(242, 184, 181, 0.08);
    border-color: rgba(242, 184, 181, 0.2);
    color: #F2B8B5;
}
</style>
