<script setup>
import { ref, computed, watch } from 'vue';
import axios from 'axios';
import { usePage } from '@inertiajs/vue3';
import SignDocumentButton from '@/Components/V2/Signing/SignDocumentButton.vue';
import IssuedDocumentsList from '@/Components/V2/Signing/IssuedDocumentsList.vue';
import { useLocale } from '@/composables/useLocale';

const { tr } = useLocale();

const props = defineProps({
    patient: { type: Object, required: true },
    study: { type: Object, default: null },
});

const emit = defineEmits(['close', 'report-saved']);

const reports = ref([]);
const selectedReport = ref(null);
const loading = ref(false);
const generating = ref(false);
const signing = ref(false);
const saving = ref(false);
const editing = ref(false);
const error = ref(null);
const warming = ref(false);

// MedGemma escala a cero. Ya NO se despierta al abrir el panel (cada apertura encendía una GPU A100/RTX
// aunque nadie generara): lo despierta la propia petición de "Generar", que si lo encuentra frío
// responde warming=true y aquí se avisa que se reintente en unos minutos.

// Generate form
const generateForm = ref({
    modality: '',
    body_part: '',
    clinical_info: '',
    stored_file_id: null,
    radiology_upload_id: null,
    study_instance_uid: '',
});

// Edit form
const editForm = ref({
    technique_text: '',
    findings_text: '',
    impression_text: '',
    clinical_info: '',
    comparison_text: '',
});

// Amend form
const amendDialogOpen = ref(false);
const amendForm = ref({
    reason: '',
    new_findings: '',
    new_impression: '',
});
const amending = ref(false);

const modalityOptions = [
    { title: tr('Radiografía (CR/DX)'), value: 'CR' },
    { title: tr('Tomografía (CT)'), value: 'CT' },
    { title: tr('Resonancia Magnética (MR)'), value: 'MR' },
    { title: 'PET/CT (PT)', value: 'PT' },
    { title: tr('Ultrasonido (US)'), value: 'US' },
    { title: tr('Mastografía (MG)'), value: 'MG' },
];

const bodyPartOptions = [
    { title: tr('Tórax'), value: 'CHEST' },
    { title: tr('Abdomen'), value: 'ABDOMEN' },
    { title: tr('Cabeza'), value: 'HEAD' },
    { title: tr('Cerebro'), value: 'BRAIN' },
    { title: tr('Rodilla'), value: 'KNEE' },
    { title: tr('Columna'), value: 'SPINE' },
    { title: tr('Pelvis'), value: 'PELVIS' },
    { title: tr('Extremidad Superior'), value: 'UPPER_EXTREMITY' },
    { title: tr('Extremidad Inferior'), value: 'LOWER_EXTREMITY' },
];

const statusConfig = {
    draft: { color: 'warning', label: tr('Borrador'), icon: 'mdi-pencil-outline' },
    reviewed: { color: 'info', label: tr('Revisado'), icon: 'mdi-eye-check' },
    signed: { color: 'success', label: tr('Firmado'), icon: 'mdi-check-decagram' },
    amended: { color: 'purple', label: tr('Enmendado'), icon: 'mdi-file-document-edit' },
};

const canSign = computed(() => selectedReport.value && ['draft', 'reviewed'].includes(selectedReport.value.status));
const canEdit = computed(() => selectedReport.value && ['draft', 'reviewed'].includes(selectedReport.value.status));
const canAmend = computed(() => selectedReport.value && selectedReport.value.status === 'signed');
const isAiGenerated = computed(() => selectedReport.value?.generated_by === 'ai');

// Cumplimiento 2026: con el programa activo la firma es con e.firma (NOM-229 7.4.1) y emite PDF con QR.
const signedDocuments = computed(() => !!usePage().props.abilities?.signedDocuments);
const canIssueSigned = computed(() => selectedReport.value && ['draft', 'reviewed', 'signed', 'amended'].includes(selectedReport.value.status));
const signedDocsKey = ref(0);

async function onReportIssued() {
    const { data } = await axios.get(route('clinical.patients.radiology-reports.show', {
        patient: props.patient.id,
        report: selectedReport.value.id,
    }));
    selectedReport.value = data.report;
    const idx = reports.value.findIndex(r => r.id === data.report.id);
    if (idx !== -1) reports.value[idx] = data.report;
    signedDocsKey.value++;
    emit('report-saved');
}

// Watch study changes to pre-fill form
watch(() => props.study, (newStudy) => {
    if (newStudy) {
        generateForm.value.study_instance_uid = newStudy.study_instance_uid || '';
        generateForm.value.stored_file_id = newStudy.stored_file_id || null;
        generateForm.value.radiology_upload_id = newStudy.radiology_upload_id || null;

        // Auto-detect modality from study
        const mods = newStudy.modalities || [];
        if (mods.length > 0) {
            const mod = mods[0];
            if (['CR', 'DX'].includes(mod)) generateForm.value.modality = 'CR';
            else if (mod === 'CT') generateForm.value.modality = 'CT';
            else if (mod === 'MR') generateForm.value.modality = 'MR';
            else if (mod === 'PT') generateForm.value.modality = 'PT';
            else if (mod === 'US') generateForm.value.modality = 'US';
            else if (mod === 'MG') generateForm.value.modality = 'MG';
        }

        loadReports();
    }
}, { immediate: true });

async function loadReports() {
    loading.value = true;
    error.value = null;
    try {
        const response = await axios.get(route('clinical.patients.radiology-reports.index', props.patient.id));
        reports.value = response.data.reports || [];

        // Si hay estudio seleccionado, buscar su reporte
        if (props.study?.study_instance_uid) {
            const match = reports.value.find(r => r.study_instance_uid === props.study.study_instance_uid);
            if (match) {
                selectReport(match);
            }
        }
    } catch (err) {
        error.value = err.response?.data?.message || tr('Error al cargar reportes');
    } finally {
        loading.value = false;
    }
}

function selectReport(report) {
    selectedReport.value = report;
    editing.value = false;
    editForm.value = {
        technique_text: report.technique_text || '',
        findings_text: report.findings_text || '',
        impression_text: report.impression_text || '',
        clinical_info: report.clinical_info || '',
        comparison_text: report.comparison_text || '',
    };
}

// F2 Imagen de la Mujer: combo masto+US → un informe integrado (síntesis Opus 5)
const comboLoading = ref(false);
const comboEligible = computed(() => {
    const sources = reports.value.filter(r => !(r.ai_prompt_version || '').startsWith('combo'));
    const mods = new Set(sources.map(r => r.modality));
    return mods.has('MG') && mods.has('US');
});

async function generateCombo() {
    comboLoading.value = true;
    error.value = null;
    try {
        const response = await axios.post(
            route('clinical.patients.radiology-reports.combo', props.patient.id),
            { clinical_info: generateForm.value.clinical_info || null },
        );
        const report = response.data.report;
        reports.value.unshift(report);
        selectReport(report);
        emit('report-saved');
    } catch (err) {
        error.value = err.response?.data?.message || tr('Error al generar el informe combinado');
    } finally {
        comboLoading.value = false;
    }
}

async function generateReport() {
    if (!generateForm.value.modality || !generateForm.value.body_part) {
        error.value = tr('Selecciona modalidad y región anatómica.');
        return;
    }

    generating.value = true;
    error.value = null;
    warming.value = false;
    try {
        const response = await axios.post(
            route('clinical.patients.radiology-reports.generate', props.patient.id),
            generateForm.value,
        );
        const report = response.data.report;
        reports.value.unshift(report);
        selectReport(report);
        emit('report-saved');
    } catch (err) {
        warming.value = !!err.response?.data?.warming;
        error.value = err.response?.data?.message || tr('Error al generar reporte');
    } finally {
        generating.value = false;
    }
}

async function saveEdits() {
    if (!selectedReport.value) return;

    saving.value = true;
    error.value = null;
    try {
        const response = await axios.put(
            route('clinical.patients.radiology-reports.update', {
                patient: props.patient.id,
                report: selectedReport.value.id,
            }),
            editForm.value,
        );
        const updated = response.data.report;
        selectedReport.value = updated;
        editing.value = false;

        // Actualizar en lista
        const idx = reports.value.findIndex(r => r.id === updated.id);
        if (idx !== -1) reports.value[idx] = updated;

        emit('report-saved');
    } catch (err) {
        error.value = err.response?.data?.message || tr('Error al guardar cambios');
    } finally {
        saving.value = false;
    }
}

async function signReport() {
    if (!selectedReport.value) return;

    signing.value = true;
    error.value = null;
    try {
        const response = await axios.post(
            route('clinical.patients.radiology-reports.sign', {
                patient: props.patient.id,
                report: selectedReport.value.id,
            }),
        );
        const signed = response.data.report;
        selectedReport.value = signed;

        const idx = reports.value.findIndex(r => r.id === signed.id);
        if (idx !== -1) reports.value[idx] = signed;

        emit('report-saved');
    } catch (err) {
        error.value = err.response?.data?.message || tr('Error al firmar reporte');
    } finally {
        signing.value = false;
    }
}

async function submitAmendment() {
    if (!selectedReport.value || !amendForm.value.reason) return;

    amending.value = true;
    error.value = null;
    try {
        const response = await axios.post(
            route('clinical.patients.radiology-reports.amend', {
                patient: props.patient.id,
                report: selectedReport.value.id,
            }),
            amendForm.value,
        );
        const amended = response.data.report;
        selectedReport.value = amended;
        amendDialogOpen.value = false;
        amendForm.value = { reason: '', new_findings: '', new_impression: '' };

        const idx = reports.value.findIndex(r => r.id === amended.id);
        if (idx !== -1) reports.value[idx] = amended;

        emit('report-saved');
    } catch (err) {
        error.value = err.response?.data?.message || tr('Error al crear enmienda');
    } finally {
        amending.value = false;
    }
}

function discardReport() {
    selectedReport.value = null;
    editing.value = false;
}

function formatDate(dateString) {
    if (!dateString) return '';
    return new Date(dateString).toLocaleDateString('es-MX', {
        year: 'numeric', month: 'short', day: 'numeric',
        hour: '2-digit', minute: '2-digit',
    });
}
</script>

<template>
    <div class="d-flex flex-column ga-4">
        <!-- Header -->
        <div class="d-flex align-center justify-space-between">
            <div class="d-flex align-center ga-2">
                <v-icon color="purple">mdi-brain</v-icon>
                <span class="text-subtitle-1 font-weight-bold">Reporte Radiológico IA</span>
            </div>
            <v-btn v-if="selectedReport" icon="mdi-arrow-left" variant="text" size="small" @click="discardReport" />
        </div>

        <!-- Error -->
        <v-alert
            v-if="error"
            :type="warming ? 'info' : 'error'"
            :icon="warming ? 'mdi-fire' : undefined"
            variant="tonal"
            density="compact"
            closable
            @click:close="error = null; warming = false"
        >
            {{ error }}
        </v-alert>

        <!-- Generate Form (when no report selected) -->
        <v-card v-if="!selectedReport && !generating" variant="outlined" rounded="lg" class="pa-4">
            <div class="text-subtitle-2 font-weight-medium mb-3 d-flex align-center ga-2">
                <v-icon size="small" color="purple">mdi-auto-fix</v-icon>
                Generar Reporte con IA
            </div>

            <div class="d-flex flex-column ga-3">
                <v-select
                    v-model="generateForm.modality"
                    :items="modalityOptions"
                    label="Modalidad *"
                    variant="outlined"
                    density="compact"
                    hide-details
                />
                <v-select
                    v-model="generateForm.body_part"
                    :items="bodyPartOptions"
                    label="Región Anatómica *"
                    variant="outlined"
                    density="compact"
                    hide-details
                />
                <v-textarea
                    v-model="generateForm.clinical_info"
                    label="Información Clínica"
                    variant="outlined"
                    density="compact"
                    rows="2"
                    hide-details
                    placeholder="Motivo del estudio, antecedentes relevantes..."
                />
                <v-btn
                    color="purple"
                    variant="flat"
                    prepend-icon="mdi-auto-fix"
                    :disabled="!generateForm.modality || !generateForm.body_part"
                    @click="generateReport"
                >
                    Generar Reporte IA
                </v-btn>
                <v-btn
                    v-if="comboEligible"
                    color="pink-darken-2"
                    variant="tonal"
                    prepend-icon="mdi-link-variant"
                    :loading="comboLoading"
                    @click="generateCombo"
                >
                    Informe combinado mama (masto + US)
                </v-btn>
            </div>
        </v-card>

        <!-- Generating State -->
        <v-card v-if="generating" variant="outlined" rounded="lg" class="pa-8 text-center">
            <v-progress-circular indeterminate color="purple" size="48" class="mb-4" />
            <div class="text-body-1 font-weight-medium">Generando reporte radiológico...</div>
            <div class="text-caption text-medium-emphasis mt-2">
                MedGemma está analizando las imágenes. Esto puede tomar hasta 60 segundos.
            </div>
        </v-card>

        <!-- Report View -->
        <template v-if="selectedReport && !generating">
            <!-- AI Disclaimer -->
            <v-alert
                v-if="isAiGenerated && selectedReport.status === 'draft'"
                type="warning"
                variant="tonal"
                density="compact"
                rounded="lg"
                icon="mdi-robot"
            >
                <template #title>Borrador generado por IA</template>
                <div class="text-caption">
                    La IA ({{ selectedReport.ai_model || 'MedGemma' }}) preparó este borrador como apoyo; no es un diagnóstico.
                    El médico lo revisa, corrige y firma: solo entonces es oficial (NOM-004-SSA3-2012).
                </div>
            </v-alert>

            <!-- Status + Metadata -->
            <div class="d-flex flex-wrap align-center ga-2">
                <v-chip
                    :color="statusConfig[selectedReport.status]?.color || 'grey'"
                    size="small"
                    variant="flat"
                    :prepend-icon="statusConfig[selectedReport.status]?.icon"
                >
                    {{ statusConfig[selectedReport.status]?.label || selectedReport.status }}
                </v-chip>
                <v-chip v-if="selectedReport.modality" size="small" variant="outlined">
                    {{ selectedReport.modality }}
                </v-chip>
                <v-chip v-if="selectedReport.body_part" size="small" variant="outlined">
                    {{ selectedReport.body_part }}
                </v-chip>
                <span v-if="selectedReport.signed_by" class="text-caption text-medium-emphasis">
                    Firmado por {{ selectedReport.signed_by.name }} el {{ formatDate(selectedReport.signed_at) }}
                </span>
                <span v-if="isAiGenerated && selectedReport.status !== 'draft'" class="text-caption text-medium-emphasis">
                    <v-icon icon="mdi-robot-outline" size="x-small" class="mr-1" />Borrador asistido por IA, revisado y confirmado por el médico.
                </span>
            </div>

            <!-- Report Sections -->
            <v-card variant="outlined" rounded="lg">
                <!-- Technique -->
                <div class="pa-4 border-b">
                    <div class="text-overline text-medium-emphasis mb-1">Técnica</div>
                    <v-textarea
                        v-if="editing"
                        v-model="editForm.technique_text"
                        variant="outlined"
                        density="compact"
                        rows="2"
                        hide-details
                    />
                    <div v-else class="text-body-2" style="white-space: pre-wrap;">
                        {{ selectedReport.technique_text || 'Sin datos' }}
                    </div>
                </div>

                <!-- Clinical Info -->
                <div class="pa-4 border-b">
                    <div class="text-overline text-medium-emphasis mb-1">Información Clínica</div>
                    <v-textarea
                        v-if="editing"
                        v-model="editForm.clinical_info"
                        variant="outlined"
                        density="compact"
                        rows="2"
                        hide-details
                    />
                    <div v-else class="text-body-2" style="white-space: pre-wrap;">
                        {{ selectedReport.clinical_info || 'Sin datos' }}
                    </div>
                </div>

                <!-- Comparison -->
                <div v-if="editing || selectedReport.comparison_text" class="pa-4 border-b">
                    <div class="text-overline text-medium-emphasis mb-1">Comparación</div>
                    <v-textarea
                        v-if="editing"
                        v-model="editForm.comparison_text"
                        variant="outlined"
                        density="compact"
                        rows="2"
                        hide-details
                        placeholder="Comparar con estudios previos..."
                    />
                    <div v-else class="text-body-2" style="white-space: pre-wrap;">
                        {{ selectedReport.comparison_text }}
                    </div>
                </div>

                <!-- Findings -->
                <div class="pa-4 border-b">
                    <div class="text-overline text-medium-emphasis mb-1">Hallazgos</div>
                    <v-textarea
                        v-if="editing"
                        v-model="editForm.findings_text"
                        variant="outlined"
                        density="compact"
                        rows="6"
                        hide-details
                    />
                    <div v-else class="text-body-2" style="white-space: pre-wrap;">
                        {{ selectedReport.findings_text || 'Sin hallazgos' }}
                    </div>
                </div>

                <!-- Impression -->
                <div class="pa-4">
                    <div class="text-overline text-medium-emphasis mb-1">Impresión Diagnóstica</div>
                    <v-textarea
                        v-if="editing"
                        v-model="editForm.impression_text"
                        variant="outlined"
                        density="compact"
                        rows="4"
                        hide-details
                    />
                    <div v-else class="text-body-2 font-weight-medium" style="white-space: pre-wrap;">
                        {{ selectedReport.impression_text || 'Sin impresión' }}
                    </div>
                </div>
            </v-card>

            <!-- Amendments -->
            <v-card
                v-if="selectedReport.amendments?.length"
                variant="tonal"
                color="purple"
                rounded="lg"
                class="pa-4"
            >
                <div class="text-subtitle-2 font-weight-medium mb-2 d-flex align-center ga-2">
                    <v-icon size="small">mdi-file-document-edit</v-icon>
                    Enmiendas
                </div>
                <v-card
                    v-for="amendment in selectedReport.amendments"
                    :key="amendment.id"
                    variant="outlined"
                    rounded="lg"
                    class="pa-3 mb-2"
                >
                    <div class="text-caption text-medium-emphasis mb-1">
                        {{ amendment.amended_by?.name }} - {{ formatDate(amendment.created_at) }}
                    </div>
                    <div class="text-body-2 font-weight-medium mb-1">Razón: {{ amendment.reason }}</div>
                    <div v-if="amendment.new_findings" class="text-body-2">
                        <span class="text-medium-emphasis">Nuevos hallazgos:</span> {{ amendment.new_findings }}
                    </div>
                    <div v-if="amendment.new_impression" class="text-body-2">
                        <span class="text-medium-emphasis">Nueva impresión:</span> {{ amendment.new_impression }}
                    </div>
                </v-card>
            </v-card>

            <!-- Documentos firmados con e.firma (Cumplimiento 2026) -->
            <v-card v-if="signedDocuments && ['signed', 'amended'].includes(selectedReport.status)" variant="outlined" rounded="lg" class="pa-4">
                <div class="text-subtitle-2 font-weight-medium mb-1 d-flex align-center ga-2">
                    <v-icon size="small" color="primary">mdi-file-certificate-outline</v-icon>
                    Documentos firmados
                </div>
                <div v-if="selectedReport.status === 'amended'" class="text-caption text-medium-emphasis mb-2">
                    Tras una enmienda, emite una versión firmada nueva: sustituye y cancela la anterior.
                </div>
                <IssuedDocumentsList kind="radiologia" :source-id="selectedReport.id" :reload-key="signedDocsKey" empty-text="Este informe aún no tiene versión firmada con e.firma." />
            </v-card>

            <!-- Actions -->
            <div class="d-flex flex-wrap ga-2">
                <template v-if="editing">
                    <v-btn color="primary" variant="flat" prepend-icon="mdi-content-save" :loading="saving" @click="saveEdits">
                        Guardar Cambios
                    </v-btn>
                    <v-btn variant="text" @click="editing = false">Cancelar</v-btn>
                </template>
                <template v-else>
                    <v-btn v-if="canEdit" color="secondary" variant="flat" prepend-icon="mdi-pencil" @click="editing = true">
                        Editar
                    </v-btn>
                    <SignDocumentButton
                        v-if="signedDocuments && canIssueSigned"
                        :url="route('issued-documents.radiology', [patient.id, selectedReport.id])"
                        :label="canSign ? 'Aprobar y firmar con e.firma' : 'Emitir versión firmada'"
                        icon="mdi-check-decagram"
                        color="success"
                        size="default"
                        result-title="Informe radiológico firmado"
                        @issued="onReportIssued"
                    />
                    <v-btn v-else-if="canSign" color="success" variant="flat" prepend-icon="mdi-check-decagram" :loading="signing" @click="signReport">
                        Aprobar y Firmar
                    </v-btn>
                    <v-btn v-if="canAmend" color="purple" variant="tonal" prepend-icon="mdi-file-document-edit" @click="amendDialogOpen = true">
                        Crear Enmienda
                    </v-btn>
                    <v-btn variant="text" prepend-icon="mdi-arrow-left" @click="discardReport">
                        Volver
                    </v-btn>
                </template>
            </div>
        </template>

        <!-- Existing Reports List (when no report selected and not generating) -->
        <template v-if="!selectedReport && !generating && reports.length > 0">
            <div class="text-subtitle-2 font-weight-medium">Reportes Existentes</div>
            <v-card
                v-for="report in reports"
                :key="report.id"
                variant="outlined"
                rounded="lg"
                class="pa-3 cursor-pointer"
                hover
                @click="selectReport(report)"
            >
                <div class="d-flex align-center justify-space-between ga-3">
                    <div>
                        <div class="d-flex align-center ga-2 mb-1">
                            <v-chip
                                :color="statusConfig[report.status]?.color || 'grey'"
                                size="x-small"
                                variant="flat"
                            >{{ statusConfig[report.status]?.label }}</v-chip>
                            <v-chip v-if="report.modality" size="x-small" variant="outlined">{{ report.modality }}</v-chip>
                            <v-chip v-if="report.generated_by === 'ai'" size="x-small" color="purple" variant="tonal">IA</v-chip>
                        </div>
                        <div class="text-body-2">{{ report.body_part }} - {{ report.impression_text?.substring(0, 80) }}{{ report.impression_text?.length > 80 ? '...' : '' }}</div>
                        <div class="text-caption text-medium-emphasis">{{ formatDate(report.created_at) }}</div>
                    </div>
                    <v-icon color="grey">mdi-chevron-right</v-icon>
                </div>
            </v-card>
        </template>

        <!-- Amend Dialog -->
        <v-dialog v-model="amendDialogOpen" max-width="600">
            <v-card>
                <v-card-title>Crear Enmienda al Reporte</v-card-title>
                <v-card-text>
                    <v-alert type="info" variant="tonal" density="compact" class="mb-4">
                        Las enmiendas se agregan al reporte firmado original. El reporte original se conserva para trazabilidad (NOM-004).
                    </v-alert>
                    <div class="d-flex flex-column ga-3">
                        <v-textarea
                            v-model="amendForm.reason"
                            label="Razón de la enmienda *"
                            variant="outlined"
                            density="compact"
                            rows="2"
                            :rules="[v => !!v || tr('La razón es obligatoria')]"
                        />
                        <v-textarea
                            v-model="amendForm.new_findings"
                            label="Nuevos Hallazgos (opcional)"
                            variant="outlined"
                            density="compact"
                            rows="4"
                            placeholder="Deja en blanco para mantener los hallazgos originales"
                        />
                        <v-textarea
                            v-model="amendForm.new_impression"
                            label="Nueva Impresión (opcional)"
                            variant="outlined"
                            density="compact"
                            rows="3"
                            placeholder="Deja en blanco para mantener la impresión original"
                        />
                    </div>
                </v-card-text>
                <v-card-actions class="justify-end">
                    <v-btn variant="text" @click="amendDialogOpen = false">Cancelar</v-btn>
                    <v-btn color="purple" variant="flat" :loading="amending" :disabled="!amendForm.reason" @click="submitAmendment">
                        Crear Enmienda
                    </v-btn>
                </v-card-actions>
            </v-card>
        </v-dialog>
    </div>
</template>
