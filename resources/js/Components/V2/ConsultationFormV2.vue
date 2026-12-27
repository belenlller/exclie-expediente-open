<script setup>
import { computed, watch, ref, onMounted } from 'vue';
import NutritionTabV2 from '@/Components/V2/Nutrition/NutritionTabV2.vue';
import PrescriptionsTab from '@/Pages/V2/Patients/Partials/PrescriptionsTab.vue';
import SoapNotesCard from '@/Components/V2/SoapNotesCard.vue';
import PhotoUploaderV2 from '@/Components/V2/PhotoUploaderV2.vue';
import AllergyStatusPanel from '@/Components/V2/AllergyStatusPanel.vue';

import DiagnosisManager from '@/Components/Clinical/DiagnosisManager.vue';
import PrescriptionManager from '@/Components/Clinical/PrescriptionManager.vue';
import MedicalOrderManager from '@/Components/Clinical/MedicalOrderManager.vue';
import VaccineManager from '@/Components/Clinical/VaccineManager.vue';
import SurgicalNoteForm from '@/Components/Clinical/SurgicalNoteForm.vue';
import { specialties as allSpecialties, byCode } from '@/Modules/Specialties/catalog';
import { usePage } from '@inertiajs/vue3';
import axios from 'axios';
import { markdownSeguro } from '@/Utils/htmlSeguro';
import { useLocale } from '@/composables/useLocale';

const { tr } = useLocale();

const props = defineProps({
    form: { type: Object, required: true },
    patients: { type: Array, default: () => [] },
    doctors: { type: Array, default: () => [] },
    historicalDiagnoses: { type: Array, default: () => [] },
    services: { type: Array, default: () => [] },
    consultationId: { type: Number, default: null },
    hidePatientSelect: { type: Boolean, default: false },
    patient: { type: Object, default: null },
    dietsEnabled: { type: Boolean, default: false },
    lastObstetricFum: { type: String, default: null },
    // Antecedentes gineco-obstétricos de la paciente para abrir la consulta Ginecológica/Obstétrica nueva
    gynObPrefill: { type: Object, default: null },
    // Estado de alergias con procedencia (PatientAllergyStatusService::forConsultationForm)
    allergyState: { type: Object, default: null },
});

// Async patient autocomplete via /api/patients/search?light=1
const patientOptions = ref([]);
const patientLoading = ref(false);
let patientSearchTimer = null;

// Seed with the preselected patient (if any) so v-autocomplete shows the name
if (props.patient) {
    const fullName = [props.patient.first_name, props.patient.paternal_last_name, props.patient.maternal_last_name].filter(Boolean).join(' ');
    patientOptions.value = [{ title: fullName, value: props.patient.id, _patient: props.patient }];
}

function onPatientSearch(query) {
    if (patientSearchTimer) clearTimeout(patientSearchTimer);
    if (!query || query.length < 2) return;
    patientSearchTimer = setTimeout(async () => {
        patientLoading.value = true;
        try {
            const res = await axios.get('/api/patients/search', { params: { q: query, light: 1, limit: 20 } });
            patientOptions.value = res.data.map(p => ({
                title: `${p.first_name} ${p.paternal_last_name} ${p.maternal_last_name || ''}`.trim(),
                value: p.id,
                _patient: p,
            }));
        } catch (e) {
            console.warn('Patient search error:', e);
        } finally {
            patientLoading.value = false;
        }
    }, 300);
}

// Patient display name when selector is hidden
const patientDisplayName = computed(() => {
    if (props.patient) {
        const parts = [props.patient.first_name, props.patient.paternal_last_name, props.patient.maternal_last_name];
        return parts.filter(Boolean).join(' ');
    }
    if (props.form.patient_id) {
        const opt = patientOptions.value.find(o => o.value === props.form.patient_id);
        if (opt) return opt.title;
    }
    return '';
});

// Auto-calculate BMI when weight or height changes
watch([() => props.form.weight_kg, () => props.form.height_m], ([weight, height]) => {
    if (weight && height && height > 0) {
        const bmi = weight / (height * height);
        props.form.bmi = Math.round(bmi * 10) / 10;
    } else {
        props.form.bmi = null;
    }
});

// BMI category for visual feedback
const bmiCategory = computed(() => {
    const bmi = props.form.bmi;
    if (!bmi) return null;
    if (bmi < 18.5) return { label: tr('Bajo peso'), color: 'info' };
    if (bmi < 25) return { label: tr('Normal'), color: 'success' };
    if (bmi < 30) return { label: tr('Sobrepeso'), color: 'warning' };
    return { label: tr('Obesidad'), color: 'error' };
});

const soapTab = defineModel('soapTab', { default: 'subjective' });
const modulesTab = ref('diagnoses');

const page = usePage();
// Personalización por médico: ocultar Servicio y Costo (ux_overrides.hide_consult_charge).
const hideConsultCharge = computed(() => page.props.userCustomization?.ux_overrides?.hide_consult_charge === true);
const hideRevisionSistemas = computed(() => page.props.userCustomization?.ux_overrides?.hide_revision_por_sistemas === true);
const labelExamenFisico = computed(() => page.props.userCustomization?.custom_texts?.label_examen_fisico_detallado || tr('Examen F\u00edsico Detallado'));
const allowedSpecialties = computed(() => {
    const active = page.props.auth?.user?.active_specialties;
    if (Array.isArray(active) && active.length) {
        return allSpecialties.filter(s => active.includes(s.code));
    }
    return allSpecialties; // If no filter set, show all
});

const specialtyEntry = computed(() => byCode[props.form.specialty_code] ?? null);
const specialtyFormComponent = computed(() => specialtyEntry.value?.form ?? null);
const specialtyVisualComponent = computed(() => specialtyEntry.value?.visual ?? null);

// Especialidades de tipo "cuestionario" (psicología): OCULTAN los campos médicos
// (vitales/SOAP/diagnósticos/recetas/etc.) y muestran el motor de cuestionarios en su lugar.
const isQuestionnaireSpecialty = computed(() => specialtyEntry.value?.kind === 'questionnaire');

// Layout "especialidad primero" (ux_overrides.specialty_first_layout, ej. nutrición y
// bariatría): la nota de especialidad ocupa el lugar del SOAP
// y el SOAP queda como panel complementario dentro de la misma tarjeta.
const isSpecialtyFirst = computed(() =>
    page.props.userCustomization?.ux_overrides?.specialty_first_layout === true
    && !!specialtyFormComponent.value
    && !isQuestionnaireSpecialty.value
);
const specialtyFirstTitle = computed(() =>
    page.props.userCustomization?.custom_texts?.specialty_name || tr(specialtyEntry.value?.label) || tr('Consulta de Especialidad')
);

// ── Tipo de consulta (médicos con Ginecología y Obstetricia activas) ──────────
// Selector visible arriba y el formulario de especialidad en el cuerpo de la consulta,
// en lugar de escondido en la pestaña "Especialidad". Mismo criterio que el backend
// (ObstetricContextService::suggestConsultationType), que además preselecciona el tipo.
const activeSpecialtyCodes = computed(() => page.props.auth?.user?.active_specialties ?? []);
const TYPE_LABELS = { gyn: 'Ginecológica', ob: 'Obstétrica', GINECO_IMPORTADA: 'Ginecológica', OBSTET_IMPORTADA: 'Obstétrica' };
const TYPE_ICONS = { gyn: 'mdi-gender-female', ob: 'mdi-human-pregnant', GINECO_IMPORTADA: 'mdi-gender-female', OBSTET_IMPORTADA: 'mdi-human-pregnant' };
// Personalización por médico (ux_overrides.consultation_type_selector; hoy solo una médica usuaria).
const showTypeSelector = computed(() =>
    page.props.userCustomization?.ux_overrides?.consultation_type_selector === true
    && Array.isArray(activeSpecialtyCodes.value)
    && activeSpecialtyCodes.value.includes('gyn')
    && activeSpecialtyCodes.value.includes('ob')
    && !isQuestionnaireSpecialty.value
    && !isSpecialtyFirst.value
);
// Consultas ya guardadas con otro código (p. ej. migradas de FileMaker): se muestran con su
// tipo y el selector queda bloqueado para no cambiar la forma de sus datos.
const initialSpecialtyCode = props.form.specialty_code;
const typeSelectorLocked = computed(() =>
    !!props.consultationId && !!initialSpecialtyCode && !allowedSpecialties.value.some(s => s.code === initialSpecialtyCode)
);
const typeOptions = computed(() => {
    // Consulta importada con otro código: solo se muestra su tipo (bloqueado).
    if (typeSelectorLocked.value) {
        return [{ code: initialSpecialtyCode, label: TYPE_LABELS[initialSpecialtyCode] ?? tr(byCode[initialSpecialtyCode]?.label) ?? initialSpecialtyCode, icon: TYPE_ICONS[initialSpecialtyCode] ?? 'mdi-stethoscope' }];
    }
    return allowedSpecialties.value.map(s => ({ code: s.code, label: TYPE_LABELS[s.code] ?? tr(s.label), icon: TYPE_ICONS[s.code] ?? 'mdi-stethoscope' }));
});
const inlineSpecialty = computed(() => showTypeSelector.value && !!specialtyFormComponent.value);
const inlineSpecialtyTitle = computed(() => {
    const code = props.form.specialty_code;
    return TYPE_LABELS[code] ? tr`Consulta ${TYPE_LABELS[code]}` : (tr(specialtyEntry.value?.label) ?? tr('Consulta de especialidad'));
});
watch(inlineSpecialty, (v) => {
    if (v && modulesTab.value === 'specialty') modulesTab.value = 'diagnoses';
}, { immediate: true });

// Al cambiar de especialidad se guarda lo capturado por código: si el médico vuelve al tipo
// anterior (p. ej. Obstétrica → Ginecológica → Obstétrica) recupera lo que ya había escrito.
const specialtyStash = {};
watch(() => props.form.specialty_code, (newCode, oldCode) => {
    if (newCode !== oldCode) {
        if (oldCode) {
            specialtyStash[oldCode] = { data: props.form.specialty_data, visual: props.form.specialty_visual_data };
        }
        props.form.specialty_data = (newCode && specialtyStash[newCode]?.data) || {};
        props.form.specialty_visual_data = (newCode && specialtyStash[newCode]?.visual) || {};
        prefillApplied = {};
        applyGynObPrefill();
    }
    // Al activar un cuestionario, las demás pestañas se ocultan: forzar la de Especialidad.
    if (isQuestionnaireSpecialty.value) {
        modulesTab.value = 'specialty';
    }
});

// ── Consulta nueva Ginecológica/Obstétrica: abre con los antecedentes gineco-obstétricos ──
// (antecedente GINECOLÓGICO + última consulta; ver GynObHistoryPrefillService). Solo llena lo
// vacío; si cambia la paciente se retira lo que se puso de la anterior y no se tocó.
// Comentario de una médica usuaria, 2026-10-20: "muchas pacientes no tienen antecedentes capturados".
let prefillApplied = {};
// Solo la Ginecológica: en la Obstétrica G/P/C/A cuentan el embarazo en curso y una precarga
// desfasada por uno se guardaría sin notarse; ahí se muestra el resumen como referencia.
function prefillSections(code, p) {
    return code === 'gyn' ? { gyn: p.gyn, ob_history: p.ob_history } : {};
}
function applyGynObPrefill() {
    if (props.consultationId) return;
    const data = { ...(props.form.specialty_data || {}) };
    let changed = false;
    for (const [section, values] of Object.entries(prefillApplied)) {
        const current = { ...(data[section] || {}) };
        for (const [k, v] of Object.entries(values)) {
            if (current[k] === v) { delete current[k]; changed = true; }
        }
        data[section] = current;
    }
    prefillApplied = {};
    const sections = props.gynObPrefill ? prefillSections(props.form.specialty_code, props.gynObPrefill) : {};
    for (const [section, values] of Object.entries(sections)) {
        const current = { ...(data[section] || {}) };
        for (const [k, v] of Object.entries(values || {})) {
            if (current[k] === undefined || current[k] === null || current[k] === '') {
                current[k] = v;
                (prefillApplied[section] ??= {})[k] = v;
                changed = true;
            }
        }
        data[section] = current;
    }
    if (changed) props.form.specialty_data = data;
}
watch(() => props.gynObPrefill, applyGynObPrefill);

// Caso prefill (importar desde magic link): la especialidad ya viene seteada al montar,
// el watch no dispara. Aseguramos la pestaña de Especialidad sin tocar specialty_data.
onMounted(() => {
    applyGynObPrefill();
    if (isQuestionnaireSpecialty.value) {
        modulesTab.value = 'specialty';
    }
});

function copyDiagnosesToSurgicalNote() {
    // Solo autocopiar dx como pre-op si la nota quirúrgica YA está en uso.
    // Si no, cada consulta con diagnóstico sembraba una nota fantasma que
    // tronaba en backend (surgeon NOT NULL) — caso de un médico usuario 2026-06-10.
    const sn = props.form.surgical_note || {};
    const inUse = ['surgeon', 'anesthesiologist', 'assistants', 'findings', 'procedure_description', 'diagnosis_post_op']
        .some((f) => String(sn[f] || '').trim() !== '') || !!sn.surgery_time;

    if (!inUse) return;

    if (props.form.diagnoses && props.form.diagnoses.length > 0 && !sn.diagnosis_pre_op) {
        const diagnosesText = props.form.diagnoses
            .map(d => `${d.code ? d.code + ' - ' : ''}${d.description}`)
            .join(', ');

        props.form.surgical_note = {
            ...props.form.surgical_note,
            diagnosis_pre_op: diagnosesText,
        };
    }
}

// ── Virtual Doctor (AI) ──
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
        const response = await axios.post(route('clinical.patients.virtual-doctor', props.form.patient_id || props.patient?.id), {
            question,
            include_context: true,
        });

        if (response?.data?.success) {
            virtualDoctorAnswer.value = response.data.answer || '';
            // Persist in form so it survives consultation save
            if (virtualDoctorAnswer.value && props.form) {
                const now = new Date();
                const ts = `${String(now.getDate()).padStart(2,'0')}/${String(now.getMonth()+1).padStart(2,'0')}/${now.getFullYear()} ${String(now.getHours()).padStart(2,'0')}:${String(now.getMinutes()).padStart(2,'0')}`;
                const entry = `--- Consulta IA (${ts}) ---\n**Pregunta:** ${question}\n\n${virtualDoctorAnswer.value}\n\n`;
                props.form.virtual_doctor_notes = entry + (props.form.virtual_doctor_notes || '');
            }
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
</script>

<template>
    <div class="d-flex flex-column ga-4">
        <!-- Section 1: Basic Information -->
        <v-card variant="outlined" rounded="xl">
            <v-card-title class="text-subtitle-1 font-weight-bold">
                <v-icon class="mr-2" size="small">mdi-clipboard-text-outline</v-icon>
                Informaci&oacute;n B&aacute;sica
            </v-card-title>
            <v-card-text>
                <div v-if="showTypeSelector" class="d-flex align-center flex-wrap ga-3 mb-4">
                    <span class="text-body-2 font-weight-medium">Tipo de consulta</span>
                    <v-btn-toggle
                        v-model="form.specialty_code"
                        color="primary"
                        variant="outlined"
                        density="comfortable"
                        rounded="lg"
                        divided
                        mandatory
                        :disabled="typeSelectorLocked"
                    >
                        <v-btn v-for="opt in typeOptions" :key="opt.code" :value="opt.code" :prepend-icon="opt.icon">
                            {{ opt.label }}
                        </v-btn>
                    </v-btn-toggle>
                    <span v-if="typeSelectorLocked" class="text-caption text-medium-emphasis">Consulta importada: su tipo no se puede cambiar.</span>
                </div>
                <v-row dense>
                    <v-col v-if="!hidePatientSelect" cols="12" sm="6">
                        <v-autocomplete
                            v-model="form.patient_id"
                            :items="patientOptions"
                            :loading="patientLoading"
                            :no-filter="true"
                            no-data-text="Escribe al menos 2 letras para buscar"
                            label="Paciente *"
                            variant="outlined"
                            density="compact"
                            hide-details="auto"
                            :error-messages="form.errors?.patient_id"
                            prepend-inner-icon="mdi-account"
                            @update:search="onPatientSearch"
                        />
                    </v-col>
                    <v-col v-else-if="patientDisplayName" cols="12" sm="4">
                        <v-text-field
                            :model-value="patientDisplayName"
                            label="Paciente"
                            variant="outlined"
                            density="compact"
                            hide-details
                            readonly
                            prepend-inner-icon="mdi-account-check"
                        />
                    </v-col>

                    <v-col cols="12" :sm="hidePatientSelect ? 4 : 6">
                        <v-text-field
                            v-model="form.consulted_at"
                            label="Fecha de Consulta *"
                            type="datetime-local"
                            variant="outlined"
                            density="compact"
                            hide-details="auto"
                            :error-messages="form.errors?.consulted_at"
                            prepend-inner-icon="mdi-calendar-clock"
                        />
                    </v-col>

                    <v-col cols="12" :sm="hidePatientSelect ? 4 : 6">
                        <v-text-field
                            v-model="form.visit_kind"
                            label="Tipo de Visita"
                            variant="outlined"
                            density="compact"
                            hide-details="auto"
                            placeholder="Ej: Primera vez, Seguimiento"
                            prepend-inner-icon="mdi-tag-outline"
                        />
                    </v-col>

                    <v-col v-if="!hideConsultCharge" cols="12" :sm="hidePatientSelect ? 4 : 6">
                        <v-select
                            v-model="form.service_id"
                            :items="services"
                            item-title="name"
                            item-value="id"
                            label="Servicio"
                            variant="outlined"
                            density="compact"
                            hide-details="auto"
                            prepend-inner-icon="mdi-stethoscope"
                        />
                    </v-col>

                    <v-col v-if="!hideConsultCharge" cols="12" :sm="hidePatientSelect ? 4 : 6">
                        <v-text-field
                            v-model="form.consult_charge"
                            label="Costo de Consulta"
                            type="number"
                            variant="outlined"
                            density="compact"
                            hide-details="auto"
                            placeholder="0.00"
                            prepend-inner-icon="mdi-currency-usd"
                        />
                    </v-col>
                </v-row>
            </v-card-text>
        </v-card>

        <!-- Section 2: Somatometry & Vital Signs -->
        <v-card v-if="!isQuestionnaireSpecialty" variant="outlined" rounded="xl">
            <v-card-title class="text-subtitle-1 font-weight-bold">
                <v-icon class="mr-2" size="small">mdi-heart-pulse</v-icon>
                Somatometr&iacute;a y Signos Vitales
            </v-card-title>
            <v-card-text>
                <!-- Row 1: Weight, Height, BMI, Temp, Glucose -->
                <v-row dense>
                    <v-col cols="6" sm="4" md>
                        <v-text-field
                            v-model.number="form.weight_kg"
                            label="Peso (kg)"
                            type="number"
                            variant="outlined"
                            density="compact"
                            hide-details="auto"
                            placeholder="70.5"
                            step="0.1"
                            min="0"
                            max="500"
                        />
                    </v-col>

                    <v-col cols="6" sm="4" md>
                        <v-text-field
                            v-model.number="form.height_m"
                            label="Talla (m)"
                            type="number"
                            variant="outlined"
                            density="compact"
                            hide-details="auto"
                            placeholder="1.70"
                            step="0.01"
                            min="0"
                            max="3"
                        />
                    </v-col>

                    <v-col cols="6" sm="4" md>
                        <v-text-field
                            :model-value="form.bmi"
                            label="IMC"
                            variant="outlined"
                            density="compact"
                            hide-details="auto"
                            placeholder="Auto"
                            readonly
                        >
                            <template v-if="bmiCategory" #append-inner>
                                <v-chip :color="bmiCategory.color" size="x-small" variant="tonal">
                                    {{ bmiCategory.label }}
                                </v-chip>
                            </template>
                        </v-text-field>
                    </v-col>

                    <v-col cols="6" sm="4" md>
                        <v-text-field
                            v-model.number="form.temperature_c"
                            label="Temp (&deg;C)"
                            type="number"
                            variant="outlined"
                            density="compact"
                            hide-details="auto"
                            placeholder="Medir"
                            step="0.1"
                            min="30"
                            max="45"
                        />
                    </v-col>

                    <v-col cols="6" sm="4" md>
                        <v-text-field
                            v-model.number="form.glucose_mg_dl"
                            label="Glucosa (mg/dL)"
                            type="number"
                            variant="outlined"
                            density="compact"
                            hide-details="auto"
                            placeholder="100"
                            min="0"
                            max="1000"
                        />
                    </v-col>
                </v-row>

                <!-- Row 2: BP, Pulse, RR, SpO2 -->
                <v-row dense class="mt-1">
                    <v-col cols="6" sm="3" md="3">
                        <v-text-field
                            v-model.number="form.bp_systolic"
                            label="T.A. Sist. (mmHg)"
                            type="number"
                            variant="outlined"
                            density="compact"
                            hide-details="auto"
                            placeholder="120"
                            min="0"
                            max="300"
                        />
                    </v-col>

                    <v-col cols="6" sm="3" md="3">
                        <v-text-field
                            v-model.number="form.bp_diastolic"
                            label="T.A. Diast. (mmHg)"
                            type="number"
                            variant="outlined"
                            density="compact"
                            hide-details="auto"
                            placeholder="80"
                            min="0"
                            max="200"
                        />
                    </v-col>

                    <v-col cols="6" sm="3" md="3">
                        <v-text-field
                            v-model.number="form.pulse"
                            label="Frec. Card. (bpm)"
                            type="number"
                            variant="outlined"
                            density="compact"
                            hide-details="auto"
                            placeholder="72"
                            min="0"
                            max="300"
                        />
                    </v-col>

                    <v-col cols="6" sm="3" md="3">
                        <v-text-field
                            v-model.number="form.respiratory_rate"
                            label="Frec. Resp. (rpm)"
                            type="number"
                            variant="outlined"
                            density="compact"
                            hide-details="auto"
                            placeholder="16"
                            min="0"
                            max="100"
                        />
                    </v-col>
                </v-row>

                <!-- Row 3: SpO2 -->
                <v-row dense class="mt-1">
                    <v-col cols="6" sm="3" md="3">
                        <v-text-field
                            v-model.number="form.oxygen_saturation"
                            label="SatO&#x2082; (%)"
                            type="number"
                            variant="outlined"
                            density="compact"
                            hide-details="auto"
                            placeholder="98"
                            min="0"
                            max="100"
                        />
                    </v-col>
                </v-row>
            </v-card-text>
        </v-card>


        <!-- Alergias: "Niega alergias" por defecto si no hay registradas (auditoría calidad 2026-10-02) -->
        <AllergyStatusPanel
            v-if="!isQuestionnaireSpecialty && allergyState && form.allergy_status !== undefined"
            :form="form"
            :allergy-state="allergyState"
        />

        <!-- Fotografías Clínicas: ahora en la pestaña "Multimedia" de Módulos Clínicos (comentario 2026-10-14). -->


        <!-- Formulario del tipo de consulta (Ginecológica / Obstétrica) en el cuerpo de la consulta -->
        <v-card v-if="inlineSpecialty" variant="outlined" rounded="xl">
            <v-card-title class="text-subtitle-1 font-weight-bold">
                <v-icon class="mr-2" size="small" color="pink">{{ TYPE_ICONS[form.specialty_code] ?? 'mdi-stethoscope' }}</v-icon>
                {{ inlineSpecialtyTitle }}
            </v-card-title>
            <v-card-text class="d-flex flex-column ga-4">
                <component
                    :is="specialtyFormComponent"
                    v-model="form.specialty_data"
                    :patient="patient || patientOptions.find(o => o.value === form.patient_id)?._patient"
                    :last-obstetric-fum="lastObstetricFum"
                    :consulted-at="form.consulted_at"
                    :history-summary="gynObPrefill?.resumen || null"
                />
                <v-card v-if="specialtyVisualComponent" variant="flat" class="border">
                    <v-card-title class="text-subtitle-2">M&oacute;dulo Visual &mdash; {{ inlineSpecialtyTitle }}</v-card-title>
                    <v-card-text class="pa-4">
                        <component
                            :is="specialtyVisualComponent"
                            v-model="form.specialty_visual_data"
                            :patient="patient || patientOptions.find(o => o.value === form.patient_id)?._patient"
                            :specialtyData="form.specialty_data"
                        />
                    </v-card-text>
                </v-card>
            </v-card-text>
        </v-card>

        <!-- Section 5: SOAP Clinical Notes -->
        <!-- Layout especialidad-primero: la nota de especialidad toma el lugar del SOAP
             y el SOAP queda como panel complementario (sus valores siguen guardándose
             en las mismas columnas: PDFs, informes y dictado no cambian). -->
        <v-card v-if="isSpecialtyFirst" variant="outlined" rounded="xl">
            <v-card-title class="text-subtitle-1 font-weight-bold">
                <v-icon class="mr-2" size="small" color="teal">mdi-clipboard-pulse</v-icon>
                {{ specialtyFirstTitle }}
            </v-card-title>
            <v-card-text class="d-flex flex-column ga-4">
                <component
                    :is="specialtyFormComponent"
                    v-model="form.specialty_data"
                    :patient="patient || patientOptions.find(o => o.value === form.patient_id)?._patient"
                    :last-obstetric-fum="lastObstetricFum"
                    :consulted-at="form.consulted_at"
                />

                <v-card v-if="specialtyVisualComponent" variant="flat" class="border">
                    <v-card-title class="text-subtitle-2 bg-grey-lighten-3">M&oacute;dulo Visual &mdash; {{ specialtyEntry?.label }}</v-card-title>
                    <v-card-text class="pa-4">
                        <component
                            :is="specialtyVisualComponent"
                            v-model="form.specialty_visual_data"
                            :patient="patient || patientOptions.find(o => o.value === form.patient_id)?._patient"
                            :specialtyData="form.specialty_data"
                        />
                    </v-card-text>
                </v-card>

                <v-expansion-panels variant="accordion">
                    <v-expansion-panel rounded="lg">
                        <v-expansion-panel-title>
                            <v-icon class="mr-2" size="small">mdi-stethoscope</v-icon>
                            Notas SOAP e Hist&oacute;rico de Recetas (complementarias)
                        </v-expansion-panel-title>
                        <v-expansion-panel-text>
                            <SoapNotesCard
                                :form="form"
                                :patient="patient"
                                :hide-revision-sistemas="hideRevisionSistemas"
                                :label-examen-fisico="labelExamenFisico"
                                flat
                            />
                        </v-expansion-panel-text>
                    </v-expansion-panel>
                </v-expansion-panels>
            </v-card-text>
        </v-card>

        <SoapNotesCard
            v-else-if="!isQuestionnaireSpecialty"
            :form="form"
            :patient="patient"
            :hide-revision-sistemas="hideRevisionSistemas"
            :label-examen-fisico="labelExamenFisico"
        />

        <!-- Section 6: Advanced Clinical Modules -->
        <v-card variant="outlined" rounded="xl">
            <v-card-title class="text-subtitle-1 font-weight-bold">
                <v-icon class="mr-2" size="small">mdi-medical-bag</v-icon>
                {{ isQuestionnaireSpecialty ? 'Cuestionario cl&iacute;nico' : 'M&oacute;dulos Cl&iacute;nicos Avanzados' }}
            </v-card-title>
            <v-card-text class="pa-0">
                <v-tabs v-model="modulesTab" color="primary" grow show-arrows>
                    <v-tab v-if="!isQuestionnaireSpecialty" value="diagnoses">Diagn&oacute;sticos</v-tab>
                    <v-tab v-if="!isQuestionnaireSpecialty" value="prescriptions">Receta</v-tab>
                    <v-tab v-if="!isQuestionnaireSpecialty" value="orders">&Oacute;rdenes</v-tab>
                    <v-tab v-if="!isQuestionnaireSpecialty" value="vaccines">Vacunas</v-tab>
                    <v-tab v-if="!isQuestionnaireSpecialty" value="surgical">Quir&uacute;rgica</v-tab>
                    <v-tab v-if="!isSpecialtyFirst && !inlineSpecialty" value="specialty">Especialidad</v-tab>
                    <v-tab v-if="consultationId && form.patient_id && !isQuestionnaireSpecialty" value="multimedia">
                        <v-icon start>mdi-camera</v-icon> Multimedia
                    </v-tab>
                    <v-tab v-if="!isQuestionnaireSpecialty" value="ai_doctor" class="text-teal-darken-2">
                        <v-icon start>mdi-robot-outline</v-icon> Asistente IA
                    </v-tab>
                </v-tabs>

                <v-tabs-window v-model="modulesTab" class="bg-grey-lighten-4">
                    <!-- Diagnósticos -->
                    <v-tabs-window-item v-if="!isQuestionnaireSpecialty" value="diagnoses">
                        <div class="pa-4 bg-white">
                            <v-alert
                                v-if="!form.diagnoses"
                                type="warning"
                                text="Los diagnósticos no están inicializados en el objeto de formulario."
                            />
                            <DiagnosisManager
                                v-if="form.diagnoses !== undefined"
                                v-model="form.diagnoses"
                                @update:modelValue="copyDiagnosesToSurgicalNote"
                            />
                        </div>
                    </v-tabs-window-item>

                    <!-- Receta Médica -->
                    <v-tabs-window-item v-if="!isQuestionnaireSpecialty" value="prescriptions">
                        <div class="pa-4 bg-white">
                            <PrescriptionManager
                                v-if="form.prescriptions !== undefined"
                                v-model="form.prescriptions"
                                :allergy-state="allergyState"
                                :typed-allergies="form.allergies || []"
                            />
                        </div>
                    </v-tabs-window-item>

                    <!-- Órdenes -->
                    <v-tabs-window-item v-if="!isQuestionnaireSpecialty" value="orders">
                        <div class="pa-4 bg-white">
                            <MedicalOrderManager
                                v-if="form.medical_order !== undefined"
                                v-model="form.medical_order"
                            />
                        </div>
                    </v-tabs-window-item>

                    <!-- Vacunas -->
                    <v-tabs-window-item v-if="!isQuestionnaireSpecialty" value="vaccines">
                        <div class="pa-4 bg-white">
                            <VaccineManager
                                v-if="form.vaccines !== undefined"
                                v-model="form.vaccines"
                            />
                        </div>
                    </v-tabs-window-item>

                    <!-- Quirúrgica -->
                    <v-tabs-window-item v-if="!isQuestionnaireSpecialty" value="surgical">
                        <div class="pa-4 bg-white">
                            <SurgicalNoteForm
                                v-if="form.surgical_note !== undefined"
                                v-model="form.surgical_note"
                            />
                        </div>
                    </v-tabs-window-item>

                    <!-- Especialidad (oculta en layout especialidad-primero: ya está arriba) -->
                    <v-tabs-window-item v-if="!isSpecialtyFirst && !inlineSpecialty" value="specialty">
                        <div class="pa-4 bg-white d-flex flex-column ga-4">
                            <v-autocomplete
                                v-model="form.specialty_code"
                                :items="allowedSpecialties"
                                item-title="label"
                                item-value="code"
                                label="Especialidad cl&iacute;nica"
                                variant="outlined"
                                density="compact"
                                clearable
                                persistent-hint
                                hint="Los campos de especialidad son opcionales y complementan la nota SOAP general."
                            />
                            
                            <v-card v-if="specialtyFormComponent" variant="flat" class="border">
                                <v-card-title class="text-subtitle-2 bg-grey-lighten-3">Campos de {{ specialtyEntry?.label }}</v-card-title>
                                <v-card-text class="pa-4">
                                    <component
                                        :is="specialtyFormComponent"
                                        v-model="form.specialty_data"
                                        :patient="patient || patientOptions.find(o => o.value === form.patient_id)?._patient"
                                        :last-obstetric-fum="lastObstetricFum"
                                        :consulted-at="form.consulted_at"
                                    />
                                </v-card-text>
                            </v-card>

                            <v-card v-if="specialtyVisualComponent" variant="flat" class="border">
                                <v-card-title class="text-subtitle-2 bg-grey-lighten-3">M&oacute;dulo Visual &mdash; {{ specialtyEntry?.label }}</v-card-title>
                                <v-card-text class="pa-4">
                                    <component
                                        :is="specialtyVisualComponent"
                                        v-model="form.specialty_visual_data"
                                        :patient="patient || patientOptions.find(o => o.value === form.patient_id)?._patient"
                                        :specialtyData="form.specialty_data"
                                    />
                                </v-card-text>
                            </v-card>

                            <v-empty-state
                                v-if="!form.specialty_code"
                                icon="mdi-stethoscope"
                                text="Selecciona una especialidad para cargar campos y módulos visuales específicos."
                            />
                        </div>
                    </v-tabs-window-item>

                    <!-- Multimedia: fotografías clínicas (solo con la consulta ya guardada) -->
                    <v-tabs-window-item v-if="consultationId && form.patient_id && !isQuestionnaireSpecialty" value="multimedia">
                        <div class="pa-4 bg-white">
                            <PhotoUploaderV2
                                :consultation-id="consultationId"
                                :patient-id="form.patient_id"
                            />
                        </div>
                    </v-tabs-window-item>

                    <!-- IA Médico Virtual -->
                    <v-tabs-window-item v-if="!isQuestionnaireSpecialty" value="ai_doctor">
                        <div class="pa-4 bg-white d-flex flex-column ga-4">
                            <v-alert
                                type="warning"
                                variant="tonal"
                                density="compact"
                                text="Este módulo es un apoyo: no da diagnósticos automáticos ni sustituye el juicio clínico. La decisión es del médico tratante."
                            />
                            <v-alert
                                type="info"
                                variant="tonal"
                                density="compact"
                                text="Contexto clínico automático: consultas previas, laboratorios previos, antecedentes, edad y sexo del paciente."
                            />

                            <v-textarea
                                v-model="virtualDoctorQuestion"
                                label="Pregunta"
                                variant="outlined"
                                density="compact"
                                hide-details="auto"
                                rows="3"
                                placeholder="Ej: Con base en los antecedentes de este paciente, ¿qué diagnósticos diferenciales consideras y qué preguntas faltan para confirmarlos?"
                            />

                            <div class="d-flex ga-2">
                                <v-btn
                                    color="teal-darken-2"
                                    prepend-icon="mdi-sparkles"
                                    :loading="virtualDoctorLoading"
                                    @click="askVirtualDoctor"
                                >
                                    Consultar
                                </v-btn>
                                <v-btn
                                    variant="outlined"
                                    prepend-icon="mdi-trash-can-outline"
                                    @click="clearVirtualDoctor"
                                />
                            </div>

                            <div v-if="virtualDoctorError" class="text-error text-caption mt-2">
                                {{ virtualDoctorError }}
                            </div>

                            <v-card v-if="virtualDoctorAnswer" variant="flat" color="teal-lighten-5" class="mt-2 text-body-2 border">
                                <v-card-text>
                                    <div v-html="markdownSeguro(virtualDoctorAnswer)"></div>
                                </v-card-text>
                            </v-card>
                        </div>
                    </v-tabs-window-item>
                </v-tabs-window>
            </v-card-text>
        </v-card>
    </div>
</template>
