<script setup>
import LayoutV2 from '@/Layouts/LayoutV2.vue';
import { Head, Link, useForm, router } from '@inertiajs/vue3';
import { computed, ref } from 'vue';

import ConsultationFormV2 from '@/Components/V2/ConsultationFormV2.vue';
import PatientProfileCard from '@/Components/V2/PatientProfileCard.vue';
import PatientQuickEditDialog from '@/Components/V2/PatientQuickEditDialog.vue';
import PatientAntecedentsCard from '@/Components/V2/PatientAntecedentsCard.vue';
import PreviousConsultationsCard from '@/Components/V2/PreviousConsultationsCard.vue';
import ConsultationCompletenessDialog from '@/Components/V2/ConsultationCompletenessDialog.vue';
import ConsultationSaveErrors from '@/Components/V2/ConsultationSaveErrors.vue';
import { useConsultationSaveErrors } from '@/composables/useConsultationSaveErrors';
import { useUnsavedChangesGuard } from '@/composables/useUnsavedChangesGuard';
import { useConfirmDialog } from '@/composables/useConfirmDialog';
import { useLocale } from '@/composables/useLocale';

const { tr } = useLocale();

const props = defineProps({
    patients: { type: Array, default: () => [] },
    doctors: { type: Array, required: true },
    consultation: { type: Object, required: true },
    patient: { type: Object, default: null },
    historicalDiagnoses: { type: Array, default: () => [] },
    requires_edit_reason: { type: Boolean, default: false },
    // Solo para el aviso de alergia al recetar (Edit no re-declara alergias)
    allergyState: { type: Object, default: null },
});

// consulted_at es hora de pared del consultorio: se toma tal cual del texto (YYYY-MM-DD[T ]HH:mm).
// Antes se pasaba por new Date(), que aplicaba la zona del navegador y, al guardar, recorría la
// consulta 6 horas en cada edición.
function toLocalDatetime(dateString) {
    if (!dateString) return '';
    const m = String(dateString).match(/^(\d{4}-\d{2}-\d{2})[T ](\d{2}:\d{2})/);
    return m ? `${m[1]}T${m[2]}` : dateString;
}

// DB code_system → tipo de catálogo que entiende DiagnosisManager / el backend.
const CODE_SYSTEM_TO_TYPE = { icd10: 'CIE10', icd11: 'CIE11', custom: 'PERSONAL' };

// Mapear hijos existentes de la consulta al shape que esperan los managers.
// Sin esto, los Módulos Clínicos Avanzados no renderizan en edición (v-if form.X !== undefined)
// y lo aplicado por el Dictado Inteligente (recetas/diagnósticos/órdenes) no se ve.
// DiagnosisManager marca como principal el primero de la lista («Hacer principal» lo sube) y el servidor guarda
// por posición: se carga primero el que ya era principal para que guardar sin tocar no lo cambie (D-18).
const initialDiagnoses = [...(props.consultation.diagnoses || [])].sort((a, b) => Number(!!b.is_primary) - Number(!!a.is_primary)).map(d => ({
    id: d.medical_catalog_id,
    code: d.code,
    description: d.description,
    type: CODE_SYSTEM_TO_TYPE[d.code_system] || 'PERSONAL',
    notes: d.notes || null,
    // Equivalencia CIE del Dx personal (si tiene)
    mapped_cie10_code: d.medical_catalog?.mapped_cie10_code || null,
    mapped_cie11_code: d.medical_catalog?.mapped_cie11_code || null,
}));

const initialPrescriptions = (props.consultation.prescriptions || []).map(p => ({
    medication: p.medication,
    medication_id: p.medication_id,
    dosage: p.dosage || '',
    frequency: p.frequency || '',
    duration: p.duration || '',
    notes: p.notes || '',
    route: p.route || null,
    presentation: p.presentation || null,
    controlled_group: p.controlled_group || null,
}));

const firstOrder = (props.consultation.orders || [])[0] || null;

const initialVaccines = (props.consultation.vaccines || []).map(v => ({
    vaccine_name: v.vaccine_name,
    dose_type: v.dose_type || null,
    application_date: v.application_date || null,
    notes: v.notes || null,
    lot_number: v.lot_number || null,
    expiry_date: v.expiry_date || null,
    manufacturer: v.manufacturer || null,
    vaccine_code: v.vaccine_code || null,
}));

const sn = props.consultation.surgical_note || null;

// El editor de órdenes corrige una a la vez (la primera); las demás se muestran abajo y se conservan (D-02).
const otherOrders = (props.consultation.orders || []).slice(1);

// Texto visible de una orden guardada como HTML del editor, sin interpretarlo: DOMParser no ejecuta
// scripts ni carga imágenes, y el resultado se pinta con {{ }}.
function orderText(html) {
    const withBreaks = String(html || '').replace(/<br\s*\/?>/gi, '\n').replace(/<\/(p|div|li|h[1-6])>/gi, '\n');
    const text = new DOMParser().parseFromString(withBreaks, 'text/html').body.textContent || '';
    return text.replace(/\n{3,}/g, '\n\n').trim();
}

const form = useForm({
    edit_reason: '',
    // Cuál de las órdenes guardadas corrige el editor; vacío = orden nueva (D-02).
    medical_order_id: (props.consultation.orders || [])[0]?.id ?? null,
    patient_id: props.consultation.patient_id,
    doctor_id: props.consultation.doctor_id,
    consulted_at: toLocalDatetime(props.consultation.consulted_at),
    visit_kind: props.consultation.visit_kind || '',
    clinic_or_hospital: props.consultation.clinic_or_hospital || '',
    consult_charge: props.consultation.consult_charge ?? null,

    // Vital signs. `??` y no `||`: un 0 guardado vuelve tal cual; un campo vacío ahora sí se vacía al guardar (D-06).
    pulse: props.consultation.pulse ?? null,
    bp_systolic: props.consultation.bp_systolic ?? null,
    bp_diastolic: props.consultation.bp_diastolic ?? null,
    respiratory_rate: props.consultation.respiratory_rate ?? null,
    temperature_c: props.consultation.temperature_c ?? null,
    oxygen_saturation: props.consultation.oxygen_saturation ?? null,
    glucose_mg_dl: props.consultation.glucose_mg_dl ?? null,
    weight_kg: props.consultation.weight_kg ?? null,
    height_m: props.consultation.height_m ?? null,
    bmi: props.consultation.bmi ?? null,

    // Clinical notes
    reason: props.consultation.reason || '',
    subjective: props.consultation.subjective || '',
    objective: props.consultation.objective || '',
    assessment: props.consultation.assessment || '',
    plan: props.consultation.plan || '',
    extra_notes: props.consultation.extra_notes || '',
    review_of_systems: props.consultation.review_of_systems || '',
    physical_exam: props.consultation.physical_exam || '',
    medical_notes: props.consultation.medical_notes || '',
    photos: [],
    external_pacs_link: props.consultation.external_pacs_link || '',

    // Módulos Clínicos Avanzados (mismo shape que Create.vue)
    diagnoses: initialDiagnoses,
    prescriptions: initialPrescriptions,
    medical_order: {
        type: firstOrder?.type || 'Laboratorio',
        content: firstOrder?.content || '',
        notes: firstOrder?.notes || '',
    },
    vaccines: initialVaccines,
    surgical_note: {
        surgeon: sn?.surgeon || '',
        anesthesiologist: sn?.anesthesiologist || '',
        assistants: sn?.assistants || '',
        diagnosis_pre_op: sn?.diagnosis_pre_op || '',
        diagnosis_post_op: sn?.diagnosis_post_op || '',
        surgery_time: sn?.surgery_time ?? null,
        findings: sn?.findings || '',
        procedure_description: sn?.procedure_description || '',
    },

    // Especialidad
    specialty_code: props.consultation.specialty_code || null,
    specialty_data: props.consultation.specialty_data || null,
    specialty_visual_data: props.consultation.specialty_visual_data || null,
});

// Motivo de un guardado rechazado, campo por campo (D-12), y aviso al cerrar con cambios sin guardar (D-13).
const { messages: saveErrorMessages, clear: clearSaveErrors, visitOptions: saveVisitOptions } = useConsultationSaveErrors();
const unsaved = useUnsavedChangesGuard(form);
// Ya aceptado (éxito o 409 hacia la consulta por un despliegue): no se pregunta al salir ni se vuelve a enviar (B-4).
const guardadoAceptado = unsaved.aceptado;
const confirmDialog = useConfirmDialog();

// El dictado se abre en esta misma pestaña: lo no guardado se perdería sin avisar (D-13).
async function openDictation() {
    if (unsaved.hasUnsavedChanges()) {
        const ok = await confirmDialog.confirm({
            title: tr('Hay cambios sin guardar'),
            message: tr('Si abres el Dictado Inteligente ahora, se pierden los cambios que hiciste en esta pantalla. Guárdalos primero o ábrelo sin guardar.'),
            confirmText: tr('Abrir sin guardar'),
            cancelText: tr('Seguir editando'),
            confirmColor: 'warning',
            icon: 'mdi-content-save-alert-outline',
        });
        if (!ok) return;
    }
    unsaved.markSaved();
    router.visit(route('voice-dictation.start', { consultation: props.consultation.id }));
}

// Editar datos de la paciente y antecedentes sin salir de la consulta (una médica usuaria, 2026-10-20).
const patientEditOpen = ref(false);
function reloadPatient() {
    router.reload({ only: ['patient'], preserveScroll: true, preserveState: true });
}

const selectedPatient = computed(() => {
    // El selector de pacientes ahora es autocomplete async; props.patient viene del controller
    // si existe, y es la fuente principal en Edit (la consulta ya tiene paciente).
    if (props.patient) return props.patient;
    if (props.consultation?.patient) return props.consultation.patient;
    return null;
});

function formatDate(dateString) {
    if (!dateString) return '';
    // Append T00:00:00 for date-only strings to avoid UTC interpretation
    const safe = dateString.includes('T') ? dateString : (dateString.includes(' ') ? dateString.replace(' ', 'T') : dateString + 'T00:00:00');
    const d = new Date(safe);
    if (isNaN(d.getTime())) return dateString;
    return d.toLocaleDateString('es-MX', { day: '2-digit', month: 'long', year: 'numeric' });
}

// Trazabilidad: pasadas 24 h de creada, cada edición pide motivo (queda en el historial de versiones).
const reasonDialog = ref(false);

const completenessDialog = ref(null);

// Botón "Guardar Cambios": primero el aviso no bloqueante de datos faltantes
function requestSave() {
    if (completenessDialog.value?.check(submit)) return;
    submit();
}

function submit() {
    if (guardadoAceptado.value || form.processing) return;
    if (props.requires_edit_reason && (form.edit_reason || '').trim().length < 5) {
        reasonDialog.value = true;
        return;
    }
    reasonDialog.value = false;
    form.put(route('v2.consultations.update', props.consultation.id), unsaved.visitOptions(saveVisitOptions({
        onError: (errors) => { if (errors.edit_reason) reasonDialog.value = true; },
    })));
}
</script>

<template>
    <Head title="Editar Consulta" />

    <LayoutV2 title="Editar Consulta">
        <template #breadcrumbs>
            <Link :href="route('v2.consultations.index')" style="text-decoration: none; color: inherit;">Consultas</Link>
            <span style="margin: 0 6px; opacity: 0.5;">/</span>
            <Link :href="route('v2.consultations.show', consultation.id)" style="text-decoration: none; color: inherit;">{{ consultation.id }}</Link>
            <span style="margin: 0 6px; opacity: 0.5;">/</span>
            <span style="font-weight: 500;">Editar</span>
        </template>

        <div class="v2-edit">
            <!-- Header Actions -->
            <div class="v2-edit__header">
                <p class="v2-edit__subtitle">
                    Consulta del {{ formatDate(consultation.consulted_at) }}
                </p>
                <div class="v2-edit__actions">
                    <v-btn variant="text" @click="router.visit(route('v2.consultations.show', consultation.id))">Cancelar</v-btn>
                    <v-btn
                        variant="tonal"
                        color="primary"
                        prepend-icon="mdi-microphone"
                        @click="openDictation"
                    >Dictado Inteligente</v-btn>
                    <v-btn variant="flat" color="primary" prepend-icon="mdi-check" :loading="form.processing" :disabled="guardadoAceptado" @click="requestSave">Guardar Cambios</v-btn>
                </div>
                <ConsultationSaveErrors :messages="saveErrorMessages" @close="clearSaveErrors" />
            </div>

            <!-- Two-column layout: Sidebar + Form -->
            <v-row>
                <v-col cols="12" md="4" lg="3">
                    <div style="position: sticky; top: calc(var(--v-layout-top, 64px) + 72px); max-height: calc(100vh - var(--v-layout-top, 64px) - 88px); overflow-y: auto;" class="d-flex flex-column ga-3">
                        <v-card v-if="selectedPatient" rounded="xl" elevation="0" border>
                            <PatientProfileCard :patient="selectedPatient" size="full" />
                            <div class="px-4 pb-4 text-center">
                                <v-btn variant="tonal" size="small" prepend-icon="mdi-account-edit" @click="patientEditOpen = true">Editar datos</v-btn>
                            </div>
                        </v-card>
                        <PatientQuickEditDialog v-if="selectedPatient" v-model="patientEditOpen" :patient="selectedPatient" />

                        <PatientAntecedentsCard v-if="selectedPatient" :patient="selectedPatient" @updated="reloadPatient" />
                        <PreviousConsultationsCard v-if="selectedPatient" :patient-id="selectedPatient.id" :exclude-id="consultation.id" />

                        <!-- Notas generales del paciente (patients.medical_notes) -->
                        <v-card v-if="selectedPatient?.medical_notes" variant="outlined" rounded="xl" class="pa-3">
                            <p class="text-subtitle-2 font-weight-medium mb-2">
                                <v-icon size="small" class="mr-1">mdi-note-text-outline</v-icon>
                                Notas del paciente
                            </p>
                            <p class="text-body-2 text-medium-emphasis" style="white-space: pre-wrap;">{{ selectedPatient.medical_notes }}</p>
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
                        :consultation-id="consultation.id"
                        hide-patient-select
                        :patient="selectedPatient"
                        :allergy-state="allergyState"
                    />

                    <!-- Las demás órdenes de la consulta (D-02): el editor corrige solo la primera; estas se guardan tal cual. -->
                    <v-card v-if="otherOrders.length" variant="outlined" rounded="xl" class="mt-4 pa-4">
                        <p class="text-subtitle-2 font-weight-medium mb-1">
                            <v-icon size="small" class="mr-1">mdi-clipboard-list-outline</v-icon>
                            Otras órdenes de esta consulta ({{ otherOrders.length }})
                        </p>
                        <p class="text-caption text-medium-emphasis mb-3">
                            Se guardan sin cambios. El editor de órdenes del formulario corrige solo la primera.
                        </p>
                        <div v-for="o in otherOrders" :key="o.id" class="mb-3">
                            <v-chip size="x-small" color="secondary" variant="tonal" class="mb-1">{{ o.type }}</v-chip>
                            <p class="text-body-2" style="white-space: pre-line;">{{ orderText(o.content) }}</p>
                            <p v-if="o.notes" class="text-caption text-medium-emphasis">Nota: {{ o.notes }}</p>
                        </div>
                    </v-card>

                    <!-- Existing diagnoses -->
                    <v-card v-if="consultation.diagnoses?.length" variant="outlined" rounded="xl" class="mt-4 pa-4">
                        <p class="text-subtitle-2 font-weight-medium mb-2">Diagnosticos Actuales</p>
                        <v-list density="compact">
                            <v-list-item v-for="diag in consultation.diagnoses" :key="diag.id">
                                <template #prepend>
                                    <v-icon size="small" :color="diag.is_primary ? 'warning' : 'grey'">
                                        {{ diag.is_primary ? 'mdi-star' : 'mdi-circle-small' }}
                                    </v-icon>
                                </template>
                                <v-list-item-title class="text-body-2">
                                    <span class="font-weight-medium" v-contexto:diagnostico>
                                        {{ diag.code_system === 'custom' ? 'Personal' : diag.code_system.toUpperCase() }}:
                                    </span>
                                    {{ diag.code_system !== 'custom' ? diag.code + ' - ' : '' }}{{ diag.description }}
                                </v-list-item-title>
                            </v-list-item>
                        </v-list>
                    </v-card>
                </v-col>
            </v-row>
        </div>
        <ConsultationCompletenessDialog ref="completenessDialog" :form="form" />
        <v-dialog v-model="reasonDialog" max-width="520" persistent>
            <v-card rounded="xl">
                <v-card-title class="text-h6 pa-4">
                    <v-icon class="mr-2" size="small">mdi-history</v-icon>Motivo del cambio
                </v-card-title>
                <v-card-text class="pa-4 pt-0">
                    <p class="text-body-2 text-medium-emphasis mb-3">
                        Esta consulta tiene más de 24 horas. El cambio se guarda junto con la versión anterior completa;
                        indica brevemente por qué se corrige (queda en el historial de cambios).
                    </p>
                    <v-textarea
                        v-model="form.edit_reason"
                        label="Motivo"
                        variant="outlined"
                        rows="3"
                        auto-grow
                        counter="1000"
                        :error-messages="form.errors.edit_reason"
                        autofocus
                    />
                </v-card-text>
                <v-card-actions class="pa-4 pt-0">
                    <v-spacer />
                    <v-btn variant="text" @click="reasonDialog = false">Cancelar</v-btn>
                    <v-btn
                        color="primary"
                        variant="flat"
                        :disabled="(form.edit_reason || '').trim().length < 5 || guardadoAceptado"
                        :loading="form.processing"
                        @click="submit"
                    >Guardar cambios</v-btn>
                </v-card-actions>
            </v-card>
        </v-dialog>
    </LayoutV2>
</template>

<style scoped>
.v2-edit {
    max-width: 1400px;
    margin: 0 auto;
    display: flex;
    flex-direction: column;
    gap: 20px;
}

.v2-edit__header {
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

.v2-edit__subtitle {
    font-size: 14px;
    color: var(--md3-on-surface-var, #49454F);
    margin: 0;
}

.v2-edit__actions {
    display: flex;
    gap: 8px;
}
</style>
