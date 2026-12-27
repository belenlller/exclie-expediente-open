<script setup>
/**
 * Expediente del paciente (rediseño del 28-nov-2026, muestra «interfaz serena» aprobada).
 *
 * - Identidad en una franja con avisos (alergias en rojo, diagnósticos activos); «Agregar al
 *   expediente» y «Nueva consulta» a la vista, todo lo demás en el menú de tres puntos.
 * - Pestañas por contenido: solo Historial es permanente; las demás aparecen cuando el paciente tiene
 *   algo ahí (cuentas de PatientRecordOverviewService), siempre en el mismo orden.
 * - «Agregar al expediente» abre el flujo que ya existía para cada tipo; al guardar, la pestaña
 *   aparece, queda elegida y se avisa.
 * - A la derecha del historial, el resumen clínico (se guarda solo según el modo del médico) o la
 *   lectura del evento elegido. En teléfono, ese panel es una hoja que se abre encima.
 * Ninguna función de la versión anterior se quitó: cada botón y diálogo sigue alcanzable.
 */
import LayoutV2 from '@/Layouts/LayoutV2.vue';
import { Head, Link, router, useForm, usePage } from '@inertiajs/vue3';
import { computed, ref, reactive, watch, nextTick, onMounted, onBeforeUnmount, defineAsyncComponent } from 'vue';
import { useDisplay } from 'vuetify';
import axios from 'axios';
import { markdownSeguro } from '@/Utils/htmlSeguro';
import { useSnackbar } from '@/composables/useSnackbar';

import PatientProfileCard from '@/Components/V2/PatientProfileCard.vue';
import PatientQuickEditDialog from '@/Components/V2/PatientQuickEditDialog.vue';
import PatientMergeDialog from '@/Components/V2/PatientMergeDialog.vue';
import HistorialTab from '@/Pages/V2/Patients/Partials/HistorialTab.vue';
import PrescriptionsTab from '@/Pages/V2/Patients/Partials/PrescriptionsTab.vue';
import QuestionnairesTab from '@/Pages/V2/Patients/Partials/QuestionnairesTab.vue';
import ResultCard from '@/Components/V2/ResultCard.vue';
import EmptyState from '@/Components/V2/EmptyState.vue';
import ClinicalImageGallery from '@/Components/V2/ClinicalImageGallery.vue';
import PhotoUploaderV2 from '@/Components/V2/PhotoUploaderV2.vue';
import StudyList from '@/Components/V2/StudyList.vue';
import RadiologyReportPanel from '@/Components/V2/RadiologyReportPanel.vue';
import ExpedienteIdentidad from '@/Components/V2/Expediente/ExpedienteIdentidad.vue';
import AgregarAlExpediente from '@/Components/V2/Expediente/AgregarAlExpediente.vue';
import ResumenClinico from '@/Components/V2/Expediente/ResumenClinico.vue';
import LecturaEvento from '@/Components/V2/Expediente/LecturaEvento.vue';
import SubirBiosenales from '@/Components/V2/Expediente/SubirBiosenales.vue';
import SubirEstudioImagen from '@/Components/V2/Expediente/SubirEstudioImagen.vue';
import EnviarCuestionarioDialog from '@/Components/V2/Expediente/EnviarCuestionarioDialog.vue';
import { useResumenPlegable } from '@/Components/V2/Expediente/useResumenPlegable';
import { claveEvento } from '@/Components/V2/Expediente/fechas';
import { useLocale } from '@/composables/useLocale';

const { tr, trEn } = useLocale();
const InsuranceReportDialog = defineAsyncComponent(() => import('@/Components/V2/Insurance/InsuranceReportDialog.vue'));
const BiosignalViewer = defineAsyncComponent(() => import('@/Components/V2/BiosignalViewer.vue'));
// Konva + SVGs anatómicos pesan: se carga solo al abrir el tab.
const DermatomesTab = defineAsyncComponent(() => import('@/Components/V2/Dermatomes/DermatomesTab.vue'));

const props = defineProps({
    patient: { type: Object, required: true },
    timeline: { type: Object, default: () => ({ groups: [], counts: {}, total: 0 }) },
    historicalDiagnoses: { type: Array, default: () => [] },
    clinicalImages: { type: Array, default: () => [] },
    vitalSignsChart: { type: Object, default: () => ({}) },
    referenceRanges: { type: Object, default: () => ({}) },
    doctorResources: { type: Array, default: () => [] },
    sharedDoctorResources: { type: Array, default: () => [] },
    biosignalStudies: { type: Array, default: () => [] },
    radiologyUploads: { type: Array, default: () => [] },
    insuranceReports: { type: Array, default: () => [] },
    availableAseguradoras: { type: Array, default: () => [] },
    patientConsultations: { type: Array, default: () => [] },
    permissions: { type: Object, default: () => ({}) },
    legacyAssets: { type: Object, default: null },
    questionnaireInvitations: { type: Array, default: () => [] },
    questionnaireInstruments: { type: Array, default: () => [] },
    dermatomeAssessments: { type: Array, default: () => [] },
    dermatomesEnabled: { type: Boolean, default: false },
    // Rediseño 28-nov-2026 (PatientRecordOverviewService)
    tabCounts: { type: Object, default: () => ({}) },
    clinicalSummary: { type: Object, default: () => ({}) },
    resultFlags: { type: Object, default: () => ({}) },
    allergyState: { type: Object, default: () => ({ status: 'unknown', allergies: [] }) },
    dermatomesToolEnabled: { type: Boolean, default: false },
});

const snackbar = useSnackbar();
const { mdAndUp } = useDisplay();
const permissions = computed(() => props.permissions || {});
const pageLocale = computed(() => usePage().props.locale?.language || 'es');
// Con barra final: /ohif/viewer es carpeta en public/ y sin barra nginx redirige a su puerto interno (8088).
const ohifBaseUrl = (studyUid) => `/ohif/viewer/?StudyInstanceUIDs=${encodeURIComponent(studyUid)}&lng=${pageLocale.value}`;

// Editar foto, nombre y contacto sin salir del expediente (una médica usuaria, 2026-10-20).
const patientEditOpen = ref(false);
// Fusionar un expediente duplicado (una médica usuaria, 2026-10-28).
const mergeOpen = ref(false);
// Ficha de identificación y antecedentes (antes, columna izquierda).
const fichaOpen = ref(false);

// El tab de cuestionarios se puede usar si el médico tiene la especialidad activa.
const questionnairesToolEnabled = computed(() => {
    const specs = usePage().props.auth?.user?.active_specialties || [];
    return specs.includes('questionnaires');
});

// ---------------------------------------------------------------------------
// Pestañas por contenido
// ---------------------------------------------------------------------------
const PESTANAS = [
    { key: 'historico', titulo: tr('Historial') },
    { key: 'recetas', titulo: tr('Recetas') },
    { key: 'resultados', titulo: tr('Resultados') },
    { key: 'archivos_medico', titulo: tr('Archivos del médico') },
    { key: 'seguros', titulo: tr('Aseguradoras') },
    { key: 'fotos', titulo: tr('Multimedia') },
    { key: 'biosignals', titulo: tr('Bioseñales') },
    { key: 'radiologia', titulo: tr('Radiología') },
    { key: 'dermatomas', titulo: tr('Dermatomas') },
    { key: 'cuestionarios', titulo: tr('Cuestionarios') },
    { key: 'legacy', titulo: tr('Legacy') },
];

const legacyDisponible = computed(() => !!props.legacyAssets && !props.legacyAssets.error);

function cuenta(key) {
    if (key === 'legacy') {
        if (!legacyDisponible.value) return 0;
        return (props.legacyAssets.files_count || 0) + (props.legacyAssets.has_profile_photo ? 1 : 0);
    }
    return Number(props.tabCounts?.[key] || 0);
}

// Dermatomas: herramienta sin archivo previo; «Agregar» la muestra vacía para crear la primera evaluación.
const reveladas = reactive(new Set());
const nuevas = reactive(new Set());

// Radiología: además de los estudios, una carga en proceso o con falla es contenido (StudyList la muestra).
const radiologiaEnProceso = computed(() => Number(props.tabCounts?.radiologia_en_proceso || 0));
const radiologiaConFalla = computed(() => Number(props.tabCounts?.radiologia_con_falla || 0));

function tieneContenido(key) {
    if (key === 'historico') return true;
    if (key === 'radiologia' && (radiologiaEnProceso.value > 0 || radiologiaConFalla.value > 0)) return true;
    // Las que hoy dependen de un ajuste lo siguen cumpliendo (dermatomesEnabled ya incluye «tiene evaluaciones»).
    if (key === 'dermatomas' && !props.dermatomesEnabled && !reveladas.has(key)) return false;
    return cuenta(key) > 0 || reveladas.has(key);
}

const visibles = computed(() => PESTANAS.filter((t) => tieneContenido(t.key)));
const estaVisible = (key) => visibles.value.some((t) => t.key === key);
const tituloDe = (key) => PESTANAS.find((t) => t.key === key)?.titulo || key;

const biosignalPendingCount = computed(() =>
    (props.biosignalStudies ?? []).filter((s) => s.status === 'pending' || s.status === 'processing').length
);

// Deep-link: /v2/patients/{id}?tab=seguros (lo usa el Residente para navegar).
const VALID_TABS = PESTANAS.map((t) => t.key);
const requestedTab = new URLSearchParams(window.location.search).get('tab');
const activeTab = ref(VALID_TABS.includes(requestedTab) && tieneContenido(requestedTab) ? requestedTab : 'historico');

// Si la pestaña abierta se queda vacía, la vista vuelve a Historial.
watch(visibles, () => {
    if (!estaVisible(activeTab.value)) activeTab.value = 'historico';
});

// Al salir de una herramienta abierta sin contenido, se pregunta al servidor si ya lo tiene.
watch(activeTab, (nueva, anterior) => {
    if (anterior && reveladas.has(anterior) && nueva !== anterior) {
        router.reload({
            only: ['tabCounts', 'dermatomeAssessments', 'timeline'],
            onFinish: () => reveladas.delete(anterior),
        });
    }
});

// ---------------------------------------------------------------------------
// Avisos al guardar: la pestaña aparece, queda elegida y se avisa
// ---------------------------------------------------------------------------
const avisoVisible = ref(false);
const avisoTexto = ref('');
function avisar(texto) {
    avisoTexto.value = texto;
    avisoVisible.value = false;
    requestAnimationFrame(() => { avisoVisible.value = true; });
}

function marcarNueva(key) {
    nuevas.add(key);
    setTimeout(() => nuevas.delete(key), 900);
}

let pendiente = null;
function prepararAnuncio(tab, prefijo = '') {
    pendiente = { tab, antes: cuenta(tab), visible: estaVisible(tab), prefijo };
}

const COMUNES = ['tabCounts', 'timeline', 'clinicalSummary', 'resultFlags'];

/** Tras guardar algo de `tab`: recarga lo necesario y, si apareció o creció su pestaña, la elige y avisa. */
function despuesDeGuardar(tab, only = []) {
    const p = pendiente && pendiente.tab === tab ? pendiente : { tab, antes: cuenta(tab), visible: estaVisible(tab), prefijo: '' };
    pendiente = null;
    const anunciar = () => nextTick(() => {
        if (cuenta(tab) <= 0) return;
        if (!p.visible) {
            marcarNueva(tab);
            activeTab.value = tab;
            avisar(tr`${p.prefijo}Se abrió la pestaña ${tituloDe(tab)} para este paciente`);
        } else if (cuenta(tab) > p.antes) {
            activeTab.value = tab;
            avisar(tr`${p.prefijo}Guardado en ${tituloDe(tab)}`);
        }
    });
    if (only.length) {
        router.reload({ only: [...new Set([...only, ...COMUNES])], onSuccess: anunciar });
    } else {
        anunciar();
    }
}

function recargar(only) {
    router.reload({ only: [...new Set([...only, ...COMUNES])] });
}

// ---------------------------------------------------------------------------
// Encabezado: acciones y menú
// ---------------------------------------------------------------------------
function nuevaConsulta() {
    router.visit(route('v2.consultations.create', { patient: props.patient.id }));
}

const menu = computed(() => [
    { key: 'panel', title: tr('Panel del paciente'), icon: 'mdi-chart-box-outline' },
    { key: 'editar', title: tr('Editar datos'), icon: 'mdi-account-edit-outline' },
    { key: 'ficha', title: tr('Ficha de identificación'), icon: 'mdi-card-account-details-outline' },
    { key: 'antecedentes', title: tr('Antecedentes'), icon: 'mdi-clipboard-text-outline' },
    { key: 'biblioteca', title: tr('Biblioteca del médico'), icon: 'mdi-folder-open-outline' },
    ...(permissions.value.can_merge ? [{ key: 'fusionar', title: tr('Fusionar duplicado'), icon: 'mdi-call-merge', divider: true }] : []),
]);

function alMenu(key) {
    if (key === 'panel') router.visit(route('v2.patients.panel', props.patient.id));
    else if (key === 'editar') patientEditOpen.value = true;
    else if (key === 'ficha') fichaOpen.value = true;
    else if (key === 'antecedentes') verAntecedentes();
    else if (key === 'biblioteca') router.visit(route('v2.clinical.doctor-resources.index'));
    else if (key === 'fusionar') mergeOpen.value = true;
}

function verAntecedentes() {
    router.visit(route('v2.patients.antecedents.index', props.patient.id));
}

// Antecedentes agrupados para la ficha (antes, ClinicalBackground en la columna izquierda).
const TIPO_ANTECEDENTE = {
    PATOLOGICO: tr('Patológicos'), PATOLOGICOS: tr('Patológicos'), NO_PATOLOGICO: tr('No patológicos'), NO_PATOLOGICOS: tr('No patológicos'),
    QUIRURGICO: tr('Quirúrgicos'), QUIRURGICOS: tr('Quirúrgicos'), ALERGICO: tr('Alérgicos'), ALERGICOS: tr('Alérgicos'),
    FAMILIAR: tr('Familiares'), FAMILIARES: tr('Familiares'), HEREDOFAMILIAR: tr('Heredofamiliares'), GINECOLOGICO: tr('Gineco-obstétricos'),
};
const groupedAntecedents = computed(() => {
    const grouped = {};
    (props.patient.antecedents || []).forEach((a) => {
        // El tipo viene en antecedent_type (a.type no existe): sin esto todo caía en "OTROS".
        const type = a.antecedent_type || a.type || 'OTROS';
        if (!grouped[type]) grouped[type] = { type, label: TIPO_ANTECEDENTE[type] || type, items: [] };
        const text = [a.description || a.value || '', type === 'GINECOLOGICO' ? a.notas_ginecologicas : null].filter(Boolean).join(' — ');
        grouped[type].items.push({ description: text });
    });
    return Object.values(grouped);
});

// ---------------------------------------------------------------------------
// Solicitudes de acceso al historial
// ---------------------------------------------------------------------------
const requestingAccess = ref(false);
const approvingRequestId = ref(null);

function requestFullHistoryAccess() {
    if (requestingAccess.value) return;
    requestingAccess.value = true;
    router.post(route('clinical.patients.consultations.request-access', props.patient.id), {}, {
        preserveScroll: true,
        onFinish: () => { requestingAccess.value = false; },
    });
}

function approveHistoryAccess(requestId) {
    approvingRequestId.value = requestId;
    router.post(route('clinical.patients.consultations.approve-access', props.patient.id), { request_id: requestId }, {
        preserveScroll: true,
        onFinish: () => { approvingRequestId.value = null; },
    });
}

// ---------------------------------------------------------------------------
// Consultas para los selectores «Consulta relacionada»
// ---------------------------------------------------------------------------
const consultationOptions = computed(() =>
    (props.patient.consultations || []).map((c) => {
        const d = c.consulted_at ? new Date(c.consulted_at.includes('T') ? c.consulted_at : (c.consulted_at.includes(' ') ? c.consulted_at.replace(' ', 'T') : c.consulted_at + 'T00:00:00')) : null;
        const dateStr = d ? `${String(d.getDate()).padStart(2, '0')}/${String(d.getMonth() + 1).padStart(2, '0')}/${d.getFullYear()}` : '';
        const kind = c.visit_kind === 'PRIMERA_VEZ' ? tr('Primera vez') : tr('Subsecuente');
        return { title: `${dateStr} — ${kind}`, value: c.id };
    })
);

function formatDate(dateString) {
    if (!dateString) return 'N/A';
    const date = new Date(dateString);
    const pad = (n) => String(n).padStart(2, '0');
    return `${pad(date.getDate())}/${pad(date.getMonth() + 1)}/${date.getFullYear()} ${pad(date.getHours())}:${pad(date.getMinutes())}`;
}

// ---------------------------------------------------------------------------
// Resultados: subir, abrir archivo, resumen con IA
// ---------------------------------------------------------------------------
const uploadResultDialogOpen = ref(false);
// Fecha local del navegador: con toISOString() salía la de mañana en la tarde-noche de México (UTC).
function hoyLocal() {
    const d = new Date();
    return `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}`;
}
const resultForm = useForm({
    patient_id: props.patient.id,
    consultation_id: null,
    title: '',
    result_text: '',
    observed_at: hoyLocal(),
    link: '',
    file: null,
});

function openUploadResultDialog({ archivo = null, liga = '' } = {}) {
    resultForm.reset();
    resultForm.clearErrors();
    resultForm.patient_id = props.patient.id;
    resultForm.consultation_id = null;
    resultForm.observed_at = hoyLocal();
    resultForm.file = archivo || null;
    resultForm.link = liga || '';
    if (archivo && !resultForm.title) resultForm.title = archivo.name.replace(/\.[^.]+$/, '');
    uploadResultDialogOpen.value = true;
}

function onResultFileChange(value) {
    // Vuetify 3 v-file-input emite File | File[] dependiendo de la version
    resultForm.file = Array.isArray(value) ? (value[0] || null) : (value || null);
}

function submitResult() {
    resultForm.post(route('clinical.results.store'), {
        forceFormData: true,
        preserveScroll: true,
        onSuccess: () => {
            uploadResultDialogOpen.value = false;
            resultForm.reset();
            despuesDeGuardar('resultados', ['patient']);
        },
    });
}

const resultLightboxOpen = ref(false);
const resultLightboxItem = ref(null);
const resultLightboxFailed = ref(false);

function onOpenResultFile(payload) {
    if (!payload?.url) return;
    if (payload.previewKind === 'image') {
        resultLightboxItem.value = { src: payload.url, title: payload.title };
        resultLightboxFailed.value = false;
        resultLightboxOpen.value = true;
        return;
    }
    // PDFs y otros: abrir en pestaña nueva (browser PDF viewer inline).
    window.open(payload.url, '_blank', 'noopener');
}

function canSummarizeResult(result) {
    if (!result) return false;
    if (result.result_text) return true;
    // Modelo expone preview_kind (image|pdf|other) derivado del title/mime — cubre legacy y modernos.
    if (['image', 'pdf'].includes(result.preview_kind)) return true;
    const file = result.file || {};
    const mime = (result.mime_type || file.mime_type || '').toLowerCase();
    if (mime && ['application/pdf', 'application/octet-stream', 'image/png', 'image/jpeg', 'image/jpg', 'image/webp', 'image/heic', 'image/heif'].includes(mime)) {
        return true;
    }
    const candidateNames = [result.title, file.original_name, file.path, result.file_path, result.legacy_filename]
        .filter(Boolean).map((value) => String(value).toLowerCase());
    return candidateNames.some((value) => ['.pdf', '.png', '.jpg', '.jpeg', '.webp', '.heic'].some((ext) => value.endsWith(ext)));
}

const aiSummaryVisible = ref(false);
const aiSummaryLoading = ref(false);
// El resumen de la IA se guarda en caché y lo ven otros usuarios: se pinta con markdownSeguro (escapa y luego da formato).
const aiSummaryContent = ref('');
const aiSummaryError = ref(null);
const aiSummaryTitle = ref('');
const aiSummaryModel = ref('Gemini');

async function openLabSummary(result) {
    if (!canSummarizeResult(result)) {
        aiSummaryError.value = tr('Este resultado no tiene un archivo compatible para IA.');
        aiSummaryVisible.value = true;
        return;
    }
    aiSummaryTitle.value = result.title || tr('Resultado');
    aiSummaryVisible.value = true;
    aiSummaryLoading.value = true;
    aiSummaryError.value = null;
    aiSummaryContent.value = '';
    aiSummaryModel.value = 'Gemini';
    try {
        const response = await axios.post(route('clinical.results.ai-summary', result.id));
        if (response.data?.success) {
            aiSummaryContent.value = response.data.summary;
            aiSummaryModel.value = response.data.model || 'Gemini';
        } else {
            aiSummaryError.value = response.data?.error || tr('La IA no pudo generar el resumen.');
        }
    } catch (error) {
        aiSummaryError.value = error?.response?.data?.error || tr('Error al comunicarse con el servicio de IA.');
    } finally {
        aiSummaryLoading.value = false;
    }
}

// ---------------------------------------------------------------------------
// Archivos del médico (biblioteca privada → paciente)
// ---------------------------------------------------------------------------
const shareResourceId = ref(null);
const shareResourceDialogOpen = ref(false);
const shareResourceView = ref(null);
const sharedResourceDialogOpen = ref(false);
const shareResourceForm = useForm({ patient_id: props.patient.id, consultation_id: null, custom_notes: '' });

const categoryLabels = {
    diet: tr('Dieta'), recommendation: tr('Recomendación'), format: tr('Formato'), template: tr('Plantilla'),
    indication: tr('Indicación'), letter: tr('Carta médica'), other: tr('Otro'),
};

function openShareResourceDialog() {
    shareResourceId.value = null;
    shareResourceForm.reset();
    shareResourceForm.patient_id = props.patient.id;
    shareResourceForm.consultation_id = null;
    shareResourceDialogOpen.value = true;
}

function submitShareResource() {
    if (!shareResourceId.value) return;
    shareResourceForm.patient_id = props.patient.id;
    shareResourceForm.consultation_id = null;
    shareResourceForm.post(route('clinical.doctor-resources.apply', shareResourceId.value), {
        preserveScroll: true,
        onSuccess: () => {
            shareResourceDialogOpen.value = false;
            shareResourceId.value = null;
            shareResourceForm.reset();
            despuesDeGuardar('archivos_medico', ['sharedDoctorResources']);
        },
    });
}

function openSharedResource(resource) {
    shareResourceView.value = resource;
    sharedResourceDialogOpen.value = true;
}

function closeSharedResource() {
    sharedResourceDialogOpen.value = false;
    shareResourceView.value = null;
}

// Antes era `window.open` dentro de la plantilla, que Vue no expone: el botón «Abrir» no hacía nada.
function abrirEnPestana(url) {
    if (url) window.open(url, '_blank', 'noopener,noreferrer');
}

// ---------------------------------------------------------------------------
// Aseguradoras
// ---------------------------------------------------------------------------
const generateReportDialog = ref(false);

function downloadInsuranceReport(report) {
    if (!report?.id) return;
    window.open(route('clinical.consultations.informes.download', report.id), '_blank', 'noopener,noreferrer');
}

function regenerateInsuranceReport(report) {
    if (!report?.consultation_id) return;
    router.visit(route('v2.consultations.edit', report.consultation_id));
}

function openConsultationFromReport(report) {
    if (!report?.consultation_id) return;
    router.visit(route('v2.consultations.edit', report.consultation_id));
}

function onReportGenerated() {
    despuesDeGuardar('seguros', ['insuranceReports']);
}

// ---------------------------------------------------------------------------
// Bioseñales: visor y video evidencia
// ---------------------------------------------------------------------------
const biosignalViewerData = ref(null);
const biosignalViewerOpen = ref(false);
const biosignalLoadingId = ref(null);
const biosignalViewerError = ref('');

const biosignalStatusColor = { uploading: 'grey', pending: 'warning', processing: 'info', ready: 'success', failed: 'error' };
const biosignalStatusIcon = { uploading: 'mdi-upload', pending: 'mdi-clock-outline', processing: 'mdi-loading mdi-spin', ready: 'mdi-check-circle', failed: 'mdi-alert-circle' };
const biosignalStatusLabel = { uploading: tr('Subiendo'), pending: tr('Pendiente'), processing: tr('Procesando'), ready: tr('Listo'), failed: tr('No se pudo leer') };
const specialtyLabels = { neurologia: tr('Neurología'), cardiologia: tr('Cardiología'), ginecologia: tr('Ginecología'), general: tr('General') };

async function openBiosignalViewer(study) {
    if (study.status !== 'ready') return;
    biosignalLoadingId.value = study.id;
    biosignalViewerError.value = '';
    try {
        const response = await axios.get(route('clinical.patients.biosignals.show', { patient: props.patient.id, biosignal: study.id }));
        const data = response.data;
        if (data?.id) {
            // Sin processed_data el visor abre igual y explica que no hay señal legible.
            biosignalViewerData.value = {
                channels: [],
                ...(data.processed_data || {}),
                id: data.id,
                patient_id: data.patient_id,
                study_type: data.file_type,
                signal_type: data.specialty || 'general',
                patient_name: props.patient.full_name || `${props.patient.first_name || ''} ${props.patient.paternal_last_name || ''} ${props.patient.maternal_last_name || ''}`.trim(),
                patient_birth_date: props.patient.birth_date,
                patient_age: props.patient.age,
                study_date: data.created_at,
            };
            biosignalViewerOpen.value = true;
        }
    } catch (error) {
        console.error('Error loading biosignal data:', error?.response?.status);
        biosignalViewerError.value = error?.response?.status === 404
            ? tr('Este estudio ya no está disponible.')
            : tr('No se pudo abrir el estudio. Revisa tu conexión e inténtalo de nuevo.');
        avisar(biosignalViewerError.value);
    } finally {
        biosignalLoadingId.value = null;
    }
}

function closeBiosignalViewer() {
    biosignalViewerOpen.value = false;
    biosignalViewerData.value = null;
}

function formatBiosignalSize(bytes) {
    if (!bytes) return '';
    const k = 1024;
    const sizes = ['B', 'KB', 'MB', 'GB'];
    const i = Math.floor(Math.log(bytes) / Math.log(k));
    return parseFloat((bytes / Math.pow(k, i)).toFixed(1)) + ' ' + sizes[i];
}

const videoEvidenciaDialogOpen = ref(false);
const videoEvidenciaStudy = ref(null);
const videoEvidenciaFile = ref(null);

function openVideoEvidencia(study) {
    videoEvidenciaStudy.value = study;
    videoEvidenciaFile.value = null;
    videoEvidenciaDialogOpen.value = true;
}

function closeVideoEvidencia() {
    videoEvidenciaDialogOpen.value = false;
    videoEvidenciaStudy.value = null;
    videoEvidenciaFile.value = null;
}

// ---------------------------------------------------------------------------
// Radiología: visor DICOM e informe
// ---------------------------------------------------------------------------
const dicomLoading = ref(false);

async function viewDicomStudy(study) {
    const uid = study?.study_instance_uid;
    if (uid?.startsWith('LOCAL-') || uid?.startsWith('LEGACY-')) {
        // Abrir ventana inmediatamente para evitar popup blocker del navegador
        const viewerWindow = window.open('about:blank', '_blank');
        if (viewerWindow) {
            viewerWindow.document.write(
                '<html><body style="background:#1a1a2e;color:#e0e0e0;display:flex;align-items:center;justify-content:center;height:100vh;margin:0;font-family:Inter,system-ui,sans-serif">'
                + '<div style="text-align:center"><div style="border:3px solid #00897B;border-top-color:transparent;border-radius:50%;width:48px;height:48px;animation:spin 1s linear infinite;margin:0 auto"></div>'
                + '<h2 style="margin-top:24px">Preparando visor DICOM...</h2><p style="opacity:0.7">Extrayendo y procesando el estudio de imagen.</p></div>'
                + '<style>@keyframes spin{to{transform:rotate(360deg)}}</style></body></html>'
            );
            viewerWindow.document.close();
        }
        dicomLoading.value = true;
        try {
            // UID completo: con solo el número, un LEGACY-{id} se abría como LOCAL-{id} (otro archivo).
            const { data } = await axios.get(`/api/dicomweb/launch/${encodeURIComponent(uid)}`);
            if (viewerWindow && !viewerWindow.closed) viewerWindow.location.href = ohifBaseUrl(data.study_instance_uid);
            else window.location.href = ohifBaseUrl(data.study_instance_uid);
        } catch (e) {
            if (viewerWindow && !viewerWindow.closed) viewerWindow.close();
            snackbar.show(tr`Error al preparar el estudio DICOM: ${e.response?.data?.error || e.message}`, 'error');
        } finally {
            dicomLoading.value = false;
        }
        return;
    }
    if (uid) {
        window.open(ohifBaseUrl(uid), '_blank');
        return;
    }
    if (study?.file_url) {
        window.open(study.file_url, '_blank');
        return;
    }
    snackbar.show(tr('No se pudo generar el enlace para este estudio.'), 'error');
}

const radiologyReportStudy = ref(null);
const radiologyReportPanelOpen = ref(false);

function openRadiologyReportPanel(study) {
    radiologyReportStudy.value = study;
    radiologyReportPanelOpen.value = true;
}

function closeRadiologyReportPanel() {
    radiologyReportPanelOpen.value = false;
    radiologyReportStudy.value = null;
}

// ---------------------------------------------------------------------------
// «Agregar al expediente»
// ---------------------------------------------------------------------------
const agregarOpen = ref(false);
const imagenDialog = ref(false);
const imagenInicial = reactive({ archivo: null, liga: '' });
const imagenSubiendo = ref(false);
const biosDialog = ref(false);
const biosInicial = ref(null);
const biosSubiendo = ref(false);
const fotoDialog = ref(false);
const fotoConsulta = ref(null);
const fotoSubida = ref(false);
const cuestionarioDialog = ref(false);

const opcionesAgregar = computed(() => [
    { key: 'resultado', grupo: 'estudios', titulo: tr('Resultado de laboratorio'), detalle: tr('PDF, imagen o liga del laboratorio'), ya: cuenta('resultados') > 0 },
    { key: 'imagen', grupo: 'estudios', titulo: 'Estudio de imagen', detalle: 'ZIP de DICOM o liga del visor', ya: cuenta('radiologia') > 0 },
    { key: 'biosenales', grupo: 'estudios', titulo: 'Registro de bioseñales', detalle: 'Archivo BDF o EDF', ya: cuenta('biosignals') > 0 },
    {
        key: 'foto', grupo: 'estudios', titulo: tr('Foto o video'), detalle: tr('Seguimiento visual, dentro de una consulta'), ya: cuenta('fotos') > 0,
        deshabilitado: !consultationOptions.value.length, motivo: tr('Necesita una consulta del paciente'),
    },
    {
        key: 'aseguradora', grupo: 'estudios', titulo: tr('Documento de aseguradora'), detalle: tr('Informe en el formato de la aseguradora'), ya: cuenta('seguros') > 0,
        deshabilitado: !props.patientConsultations.length, motivo: tr('Necesita al menos una consulta'),
    },
    { key: 'archivo', grupo: 'estudios', titulo: tr('Archivo del médico'), detalle: tr('De tu biblioteca, compartido con el paciente'), ya: cuenta('archivos_medico') > 0 },
    ...(questionnairesToolEnabled.value ? [{ key: 'cuestionario', grupo: 'herramientas', titulo: tr('Cuestionario'), detalle: tr('Se llena con el paciente, por enlace'), ya: cuenta('cuestionarios') > 0 }] : []),
    ...(props.dermatomesToolEnabled ? [{ key: 'dermatomas', grupo: 'herramientas', titulo: tr('Mapa de dermatomas'), detalle: tr('Se marca en pantalla'), ya: cuenta('dermatomas') > 0 }] : []),
]);

const PESTANA_DE = {
    resultado: 'resultados', imagen: 'radiologia', biosenales: 'biosignals', foto: 'fotos',
    aseguradora: 'seguros', archivo: 'archivos_medico', cuestionario: 'cuestionarios', dermatomas: 'dermatomas',
};

function elegirAgregar(key, extra = {}) {
    const opcion = opcionesAgregar.value.find((o) => o.key === key);
    if (!opcion || opcion.deshabilitado) return;
    agregarOpen.value = false;
    prepararAnuncio(PESTANA_DE[key], extra.reconocido ? `${extra.reconocido} ` : '');

    if (key === 'resultado') {
        openUploadResultDialog({ archivo: extra.archivo, liga: extra.liga });
    } else if (key === 'imagen') {
        imagenInicial.archivo = extra.archivo || null;
        imagenInicial.liga = extra.liga || '';
        imagenDialog.value = true;
    } else if (key === 'biosenales') {
        biosInicial.value = extra.archivo || null;
        biosDialog.value = true;
    } else if (key === 'foto') {
        fotoConsulta.value = consultationOptions.value[0]?.value ?? null;
        fotoSubida.value = false;
        fotoDialog.value = true;
    } else if (key === 'aseguradora') {
        generateReportDialog.value = true;
    } else if (key === 'archivo') {
        openShareResourceDialog();
    } else if (key === 'cuestionario') {
        cuestionarioDialog.value = true;
    } else if (key === 'dermatomas') {
        // Herramienta que vive en su propia pestaña (DermatomesTab): se abre vacía para crear la primera evaluación.
        const yaVisible = estaVisible('dermatomas');
        reveladas.add('dermatomas');
        if (!yaVisible) marcarNueva('dermatomas');
        activeTab.value = 'dermatomas';
        avisar(yaVisible
            ? tr('Usa «Nueva evaluación» para el mapa de dermatomas')
            : tr('Se abrió la pestaña Dermatomas para este paciente. Usa «Nueva evaluación».'));
    }
}

function alSubirImagen() {
    imagenDialog.value = false;
    despuesDeGuardar('radiologia', ['radiologyUploads']);
}

function alImportarLiga() {
    imagenDialog.value = false;
    despuesDeGuardar('radiologia', []);
}

function alSubirBiosenales() {
    biosDialog.value = false;
    despuesDeGuardar('biosignals', ['biosignalStudies']);
}

function cerrarFoto() {
    fotoDialog.value = false;
    if (fotoSubida.value) despuesDeGuardar('fotos', ['clinicalImages']);
}

// Lo que el Residente abre con ?tab= y hoy no tiene contenido: se abre su flujo de «Agregar».
const AGREGAR_DE_PESTANA = Object.fromEntries(Object.entries(PESTANA_DE).map(([k, v]) => [v, k]));
onMounted(() => {
    if (requestedTab && VALID_TABS.includes(requestedTab) && !tieneContenido(requestedTab) && AGREGAR_DE_PESTANA[requestedTab]) {
        elegirAgregar(AGREGAR_DE_PESTANA[requestedTab]);
    }
});

// ---------------------------------------------------------------------------
// Panel derecho: resumen clínico o lectura del evento
// ---------------------------------------------------------------------------
const historial = ref(null);
const eventoLeido = ref(null);
const hojaAbierta = ref(false);
const hayPanel = computed(() => activeTab.value === 'historico' && mdAndUp.value);
const leyendo = computed(() => !!eventoLeido.value && hayPanel.value);

const raiz = ref(null);
const { modo, fijado, plegado, encima, resta, conReloj, mostrar, enDocumento } = useResumenPlegable({ activo: hayPanel, leyendo, raiz });
const panelPlegado = computed(() => hayPanel.value && plegado.value && !leyendo.value);

function elegirEvento(e) {
    eventoLeido.value = e;
    if (!mdAndUp.value) hojaAbierta.value = true;
}

function cerrarLectura() {
    eventoLeido.value = null;
    hojaAbierta.value = false;
}

function abrirResumen() {
    if (mdAndUp.value) {
        cerrarLectura();
        mostrar();
    } else {
        eventoLeido.value = null;
        hojaAbierta.value = true;
    }
}

function abrirCompleta(e) {
    router.visit(route('v2.consultations.show', e.id));
}

function verPestana(key) {
    if (estaVisible(key)) {
        activeTab.value = key;
        cerrarLectura();
    }
}

function abrirBiosenalDeLectura(raw) {
    const study = props.biosignalStudies.find((s) => s.id === raw.id);
    if (study) openBiosignalViewer(study);
}

watch(hojaAbierta, (abierta) => { if (!abierta && !mdAndUp.value) eventoLeido.value = null; });
watch(activeTab, (t) => { if (t !== 'historico') cerrarLectura(); });

// Flechas arriba y abajo recorren la historia mientras se lee (si el foco no está en un campo).
function alTeclado(ev) {
    if (activeTab.value !== 'historico' || !eventoLeido.value) return;
    const t = ev.target;
    if (t?.closest?.('input, textarea, select, [contenteditable="true"], .riel, .v-overlay')) return;
    if (ev.key === 'ArrowDown' || ev.key === 'ArrowUp') {
        ev.preventDefault();
        historial.value?.moverSeleccion(ev.key === 'ArrowDown' ? 1 : -1);
    } else if (ev.key === 'Escape') {
        cerrarLectura();
    }
}
onMounted(() => window.addEventListener('keydown', alTeclado));
onBeforeUnmount(() => window.removeEventListener('keydown', alTeclado));
</script>

<template>
    <Head :title="tr('Expediente - {0}', [`${patient.first_name} ${patient.paternal_last_name}`])" />

    <LayoutV2 title="Expediente">
        <div ref="raiz" class="exp" :style="{ '--exp-pegado': enDocumento ? '80px' : '16px' }">
            <Link :href="route('v2.patients.index')" class="exp__volver">‹ Pacientes</Link>

            <ExpedienteIdentidad
                :patient="patient"
                :allergy-state="allergyState"
                :diagnoses="clinicalSummary?.diagnoses || []"
                :menu="menu"
                @agregar="agregarOpen = true"
                @nueva-consulta="nuevaConsulta"
                @menu="alMenu"
            />

            <!-- Acceso al historial -->
            <v-alert v-if="!permissions.can_view_all_consultations" type="warning" variant="tonal" density="compact" rounded="lg" class="mb-4">
                <div class="d-flex flex-wrap align-center ga-3">
                    <span class="flex-grow-1">Solo ves las consultas que tú creaste. El médico responsable puede autorizar el historial completo.</span>
                    <v-btn v-if="permissions.can_request_access" color="primary" variant="flat" size="small" class="text-none" prepend-icon="mdi-email-outline" :loading="requestingAccess" @click="requestFullHistoryAccess">Solicitar acceso completo</v-btn>
                    <span v-else-if="permissions.has_pending_request" class="text-body-2">Solicitud enviada. Espera la autorización del médico responsable.</span>
                </div>
            </v-alert>
            <v-alert
                v-if="permissions.can_approve_requests && permissions.pending_requests && permissions.pending_requests.length"
                type="info"
                variant="tonal"
                density="compact"
                rounded="lg"
                class="mb-4"
            >
                <div class="text-body-2 mb-2">Otros médicos piden ver las consultas previas de este paciente.</div>
                <div v-for="request in (permissions.pending_requests || [])" :key="request.id" class="d-flex flex-wrap align-center justify-space-between ga-2 py-1">
                    <div>
                        <div class="text-body-2 font-weight-medium">{{ request.requester?.name || 'Médico' }}</div>
                        <div class="text-caption text-medium-emphasis">{{ request.requester?.email || 'Sin correo' }} · {{ formatDate(request.created_at) }}</div>
                    </div>
                    <v-btn color="success" variant="flat" prepend-icon="mdi-check" size="small" class="text-none" :loading="approvingRequestId === request.id" @click="approveHistoryAccess(request.id)">Autorizar</v-btn>
                </div>
            </v-alert>

            <!-- Pestañas: solo las que tienen algo -->
            <div class="exp__pestanas">
                <v-tabs v-model="activeTab" color="primary" density="compact" show-arrows class="exp__tabs">
                    <v-tab
                        v-for="t in visibles"
                        :key="t.key"
                        :value="t.key"
                        class="text-none exp__tab"
                        :class="{ 'exp__tab--nueva': nuevas.has(t.key) }"
                        :data-test="`tab-${t.key}`"
                    >
                        {{ t.titulo }}
                        <span v-if="t.key !== 'historico' && cuenta(t.key) > 0" class="exp__n num">{{ cuenta(t.key) }}</span>
                        <span v-if="t.key === 'biosignals' && biosignalPendingCount" class="exp__n">· {{ biosignalPendingCount }} en proceso</span>
                        <span v-if="t.key === 'radiologia' && radiologiaEnProceso" class="exp__n">· {{ radiologiaEnProceso }} en proceso</span>
                        <span v-if="t.key === 'radiologia' && radiologiaConFalla" class="exp__n exp__n--falla">· {{ radiologiaConFalla }} con falla</span>
                    </v-tab>
                </v-tabs>
                <v-btn
                    v-if="activeTab === 'historico' && (!mdAndUp || panelPlegado)"
                    class="exp__pastilla text-none"
                    color="primary"
                    variant="tonal"
                    rounded="pill"
                    size="small"
                    prepend-icon="mdi-clipboard-pulse-outline"
                    @click="abrirResumen"
                >Resumen clínico</v-btn>
            </div>

            <div class="exp__cuerpo" :class="{ 'exp__cuerpo--panel': hayPanel, 'exp__cuerpo--plegado': panelPlegado }">
                <section class="exp__principal" :aria-label="tituloDe(activeTab)">
                    <v-tabs-window v-model="activeTab">
                        <v-tabs-window-item value="historico">
                            <HistorialTab
                                ref="historial"
                                :timeline="timeline"
                                :patient="patient"
                                :permissions="permissions"
                                :biosignal-studies="biosignalStudies"
                                :result-flags="resultFlags"
                                :selected-key="claveEvento(eventoLeido)"
                                @open-biosignal-viewer="openBiosignalViewer"
                                @select="elegirEvento"
                                @iniciar-consulta="nuevaConsulta"
                            />
                        </v-tabs-window-item>

                        <!-- Recetas: todas las recetas históricas agrupadas por consulta -->
                        <v-tabs-window-item v-if="estaVisible('recetas')" value="recetas">
                            <PrescriptionsTab :patient="patient" />
                        </v-tabs-window-item>

                        <!-- Resultados -->
                        <v-tabs-window-item v-if="estaVisible('resultados')" value="resultados">
                            <div class="d-flex justify-end mb-2">
                                <v-btn variant="text" color="primary" size="small" class="text-none" prepend-icon="mdi-plus" @click="elegirAgregar('resultado')">Subir resultado</v-btn>
                            </div>
                            <EmptyState v-if="!patient.clinical_results?.length" icon="mdi-file-document-outline" title="No hay resultados registrados" />
                            <div v-else class="exp__rejilla">
                                <ResultCard
                                    v-for="result in patient.clinical_results"
                                    :key="result.id"
                                    :result="result"
                                    :show-ai-button="canSummarizeResult(result)"
                                    @open-file="onOpenResultFile"
                                    @ai-summary="openLabSummary(result)"
                                />
                            </div>
                        </v-tabs-window-item>

                        <!-- Archivos del médico compartidos con el paciente -->
                        <v-tabs-window-item v-if="estaVisible('archivos_medico')" value="archivos_medico">
                            <div class="d-flex flex-column ga-4">
                                <div class="d-flex flex-wrap align-center justify-space-between ga-3">
                                    <div>
                                        <div class="text-subtitle-2 font-weight-bold">Archivos del médico compartidos con el paciente</div>
                                        <div class="text-caption text-medium-emphasis">Solo documentos que un médico decidió compartir al paciente.</div>
                                    </div>
                                    <div class="d-flex flex-wrap ga-2">
                                        <v-btn variant="tonal" prepend-icon="mdi-share-variant-outline" size="small" class="text-none" @click="elegirAgregar('archivo')">Compartir otro</v-btn>
                                        <v-btn variant="text" prepend-icon="mdi-folder-open" size="small" class="text-none" @click="router.visit(route('v2.clinical.doctor-resources.index'))">Abrir biblioteca</v-btn>
                                    </div>
                                </div>
                                <div class="exp__rejilla">
                                    <v-card v-for="app in sharedDoctorResources" :key="app.id" variant="outlined" rounded="lg" elevation="0" class="pa-4">
                                        <div class="d-flex flex-column ga-2">
                                            <div class="d-flex align-start justify-space-between ga-3">
                                                <div style="min-width: 0;">
                                                    <div class="text-subtitle-2 font-weight-bold text-truncate">{{ app.resource?.name || 'Recurso' }}</div>
                                                    <div class="text-caption text-medium-emphasis">
                                                        {{ categoryLabels[app.resource?.category] || app.resource?.category || 'Otro' }}
                                                        <span v-if="app.applied_at"> · {{ formatDate(app.applied_at) }}</span>
                                                    </div>
                                                    <div v-if="app.applied_by?.name" class="text-caption text-medium-emphasis">Compartido por: {{ app.applied_by.name }}</div>
                                                </div>
                                                <div class="d-flex align-center ga-2">
                                                    <v-btn v-if="app.resource?.file?.url" variant="tonal" prepend-icon="mdi-open-in-new" size="small" class="text-none" @click="abrirEnPestana(app.resource.file.url)">Abrir</v-btn>
                                                    <v-btn v-else-if="app.resource?.content" variant="tonal" prepend-icon="mdi-eye" size="small" class="text-none" @click="openSharedResource(app)">Ver</v-btn>
                                                </div>
                                            </div>
                                            <div v-if="app.custom_notes" class="text-body-2" style="white-space: pre-wrap;">{{ app.custom_notes }}</div>
                                        </div>
                                    </v-card>
                                </div>
                            </div>
                        </v-tabs-window-item>

                        <!-- Aseguradoras (informes) -->
                        <v-tabs-window-item v-if="estaVisible('seguros')" value="seguros">
                            <v-card rounded="xl" elevation="0" border>
                                <v-card-item>
                                    <template #append>
                                        <v-btn
                                            color="primary"
                                            variant="flat"
                                            class="text-none"
                                            prepend-icon="mdi-file-document-plus-outline"
                                            :disabled="!patientConsultations || patientConsultations.length === 0"
                                            @click="generateReportDialog = true"
                                        >Generar informe</v-btn>
                                    </template>
                                    <v-card-title class="text-h6">Informes médicos para aseguradoras</v-card-title>
                                    <v-card-subtitle>Generados con IA a partir de consultas médicas</v-card-subtitle>
                                </v-card-item>
                                <v-divider />
                                <v-card-text class="pa-0">
                                    <v-data-table
                                        :items="insuranceReports"
                                        :headers="[
                                            { title: tr('Fecha'), key: 'created_at', sortable: true },
                                            { title: tr('Aseguradora'), key: 'aseguradora_name', sortable: true },
                                            { title: tr('Consulta'), key: 'consulted_at', sortable: true },
                                            { title: trEn('estatus')('Estado'), key: 'status', sortable: false, align: 'center' },
                                            { title: tr('Acciones'), key: 'actions', sortable: false, align: 'end' },
                                        ]"
                                        :items-per-page="10"
                                        density="comfortable"
                                        hover
                                    >
                                        <template #item.created_at="{ item }">
                                            <span class="text-body-2">{{ formatDate(item.created_at) }}</span>
                                        </template>
                                        <template #item.aseguradora_name="{ item }">
                                            <div class="d-flex flex-column">
                                                <span class="font-weight-medium">{{ item.aseguradora_name }}</span>
                                                <span class="text-caption text-medium-emphasis">{{ item.fields_filled }}/{{ item.fields_total }} campos</span>
                                            </div>
                                        </template>
                                        <template #item.consulted_at="{ item }">
                                            <v-btn variant="text" color="primary" size="small" density="comfortable" class="text-none" @click="openConsultationFromReport(item)">
                                                <v-icon start size="small">mdi-stethoscope</v-icon>
                                                {{ formatDate(item.consulted_at) }}
                                            </v-btn>
                                        </template>
                                        <template #item.status="{ item }">
                                            <span class="text-body-2">{{ item.status === 'generated' ? 'Generado' : item.status }}</span>
                                        </template>
                                        <template #item.actions="{ item }">
                                            <div class="d-flex ga-1 justify-end">
                                                <v-tooltip location="top" text="Descargar PDF">
                                                    <template #activator="{ props: tipProps }">
                                                        <v-btn v-bind="tipProps" icon="mdi-download" variant="text" color="primary" size="small" density="comfortable" aria-label="Descargar PDF" @click="downloadInsuranceReport(item)" />
                                                    </template>
                                                </v-tooltip>
                                                <v-tooltip location="top" text="Regenerar desde consulta">
                                                    <template #activator="{ props: tipProps }">
                                                        <v-btn v-bind="tipProps" icon="mdi-refresh" variant="text" size="small" density="comfortable" aria-label="Regenerar desde consulta" @click="regenerateInsuranceReport(item)" />
                                                    </template>
                                                </v-tooltip>
                                            </div>
                                        </template>
                                    </v-data-table>
                                </v-card-text>
                            </v-card>
                        </v-tabs-window-item>

                        <!-- Multimedia -->
                        <v-tabs-window-item v-if="estaVisible('fotos')" value="fotos">
                            <div class="d-flex justify-end mb-2">
                                <v-btn variant="text" color="primary" size="small" class="text-none" prepend-icon="mdi-camera-plus-outline" :disabled="!consultationOptions.length" @click="elegirAgregar('foto')">Agregar foto</v-btn>
                            </div>
                            <ClinicalImageGallery :images="clinicalImages" :patient-id="patient.id" :patient="patient" />
                        </v-tabs-window-item>

                        <!-- Bioseñales -->
                        <v-tabs-window-item v-if="estaVisible('biosignals')" value="biosignals">
                            <SubirBiosenales :patient-id="patient.id" :consultation-options="consultationOptions" @subido="recargar(['biosignalStudies'])" />
                            <v-alert v-if="biosignalViewerError" type="error" variant="tonal" density="compact" closable class="mb-3" @click:close="biosignalViewerError = ''">
                                {{ biosignalViewerError }}
                            </v-alert>
                            <div class="d-flex flex-column ga-3">
                                <v-card
                                    v-for="study in biosignalStudies"
                                    :key="study.id"
                                    variant="outlined"
                                    rounded="lg"
                                    class="pa-4"
                                    :class="{ 'cursor-pointer': study.status === 'ready' }"
                                    @click="study.status === 'ready' ? openBiosignalViewer(study) : null"
                                >
                                    <div class="d-flex flex-wrap align-center justify-space-between ga-3">
                                        <div class="d-flex align-center ga-3" style="min-width: 0;">
                                            <v-avatar :color="biosignalStatusColor[study.status]" size="40" variant="tonal">
                                                <v-icon size="20">{{ biosignalStatusIcon[study.status] }}</v-icon>
                                            </v-avatar>
                                            <div style="min-width: 0;">
                                                <div class="text-subtitle-2 font-weight-medium text-truncate">{{ study.original_filename }}</div>
                                                <div class="d-flex flex-wrap align-center ga-2 text-caption text-medium-emphasis">
                                                    <span :class="study.status === 'failed' ? 'text-error font-weight-medium' : ''">{{ biosignalStatusLabel[study.status] }}</span>
                                                    <span>{{ study.file_type?.toUpperCase() }}</span>
                                                    <span>{{ specialtyLabels[study.specialty] || study.specialty }}</span>
                                                    <span v-if="study.size_bytes">{{ formatBiosignalSize(study.size_bytes) }}</span>
                                                    <span>{{ formatDate(study.created_at) }}</span>
                                                </div>
                                                <div v-if="study.status === 'failed' && study.error_message" class="text-caption text-error mt-1">{{ study.error_message }}</div>
                                            </div>
                                        </div>
                                        <div class="d-flex flex-wrap align-center ga-2">
                                            <v-btn v-if="study.status === 'ready'" color="primary" variant="tonal" size="small" class="text-none" prepend-icon="mdi-chart-line" :loading="biosignalLoadingId === study.id" @click.stop="openBiosignalViewer(study)">Ver estudio</v-btn>
                                            <v-btn v-if="study.status === 'ready'" variant="text" size="small" class="text-none" prepend-icon="mdi-video-plus-outline" @click.stop="openVideoEvidencia(study)">Video evidencia</v-btn>
                                            <v-progress-circular v-if="study.status === 'processing'" indeterminate size="24" width="2" color="primary" />
                                        </div>
                                    </div>
                                </v-card>
                            </div>
                        </v-tabs-window-item>

                        <!-- Radiología -->
                        <v-tabs-window-item v-if="estaVisible('radiologia')" value="radiologia">
                            <div class="exp__radiologia">
                                <SubirEstudioImagen
                                    :patient-id="patient.id"
                                    :consultation-options="consultationOptions"
                                    @subido="recargar(['radiologyUploads'])"
                                />
                                <v-overlay :model-value="dicomLoading" contained class="align-center justify-center" persistent>
                                    <v-progress-circular indeterminate color="primary" size="48" />
                                    <div class="text-body-2 mt-3 text-center">Preparando visor DICOM…</div>
                                </v-overlay>
                                <!-- La clave cambia al recargar las cuentas: la lista se vuelve a pedir (antes se quedaba con la de la primera carga). -->
                                <StudyList
                                    :key="`estudios-${cuenta('radiologia')}-${radiologiaEnProceso}-${radiologiaConFalla}`"
                                    :patient="patient"
                                    @view-study="viewDicomStudy"
                                    @generate-report="openRadiologyReportPanel"
                                />
                                <v-card v-if="radiologyReportPanelOpen" variant="outlined" rounded="lg" class="mt-4 pa-4">
                                    <RadiologyReportPanel :patient="patient" :study="radiologyReportStudy" @close="closeRadiologyReportPanel" @report-saved="() => {}" />
                                </v-card>
                            </div>
                        </v-tabs-window-item>

                        <!-- Dermatomas (mapa corporal por paciente) -->
                        <v-tabs-window-item v-if="estaVisible('dermatomas')" value="dermatomas">
                            <DermatomesTab :patient-id="patient.id" :patient-gender="patient.sex" :consultation-options="consultationOptions" />
                        </v-tabs-window-item>

                        <!-- Cuestionarios a distancia (magic link) -->
                        <v-tabs-window-item v-if="estaVisible('cuestionarios')" value="cuestionarios">
                            <QuestionnairesTab :patient="patient" :invitations="questionnaireInvitations" :instruments="questionnaireInstruments" />
                        </v-tabs-window-item>

                        <!-- Legacy v1 -->
                        <v-tabs-window-item v-if="estaVisible('legacy')" value="legacy">
                            <div class="d-flex flex-column ga-4">
                                <v-alert type="info" variant="tonal" rounded="lg" density="comfortable" icon="mdi-archive-clock-outline">
                                    <div class="text-subtitle-2 font-weight-bold">Datos importados del sistema anterior</div>
                                    <div class="text-caption text-medium-emphasis">
                                        ID legacy: <strong>{{ legacyAssets.legacy_id }}</strong> · Archivos disponibles: <strong>{{ legacyAssets.files_count || 0 }}</strong>
                                    </div>
                                </v-alert>
                                <v-row no-gutters class="ga-4">
                                    <v-col v-if="legacyAssets.has_profile_photo" cols="12" sm="4" md="3">
                                        <v-card variant="outlined" rounded="lg" class="pa-3 text-center">
                                            <div class="text-caption text-medium-emphasis mb-2">Foto de perfil legacy</div>
                                            <v-img :src="legacyAssets.profile_photo_url" max-height="240" cover rounded="md" class="mx-auto" />
                                        </v-card>
                                    </v-col>
                                    <v-col cols="12" :md="legacyAssets.has_profile_photo ? 9 : 12">
                                        <EmptyState
                                            v-if="!legacyAssets.files || legacyAssets.files.length === 0"
                                            icon="mdi-folder-open-outline"
                                            title="Sin archivos importados"
                                            subtitle="Este paciente no tiene PDFs ni estudios cargados en el sistema legacy."
                                        />
                                        <v-card v-else variant="outlined" rounded="lg">
                                            <v-list density="compact" lines="two">
                                                <v-list-item v-for="file in legacyAssets.files" :key="file.name" :href="file.url" target="_blank" rel="noopener">
                                                    <template #prepend>
                                                        <v-icon :icon="file.extension && ['pdf'].includes(file.extension.toLowerCase()) ? 'mdi-file-pdf-box' : (file.extension && ['jpg','jpeg','png','gif'].includes(file.extension.toLowerCase()) ? 'mdi-image-outline' : 'mdi-file-document-outline')" />
                                                    </template>
                                                    <v-list-item-title class="text-body-2">{{ file.name }}</v-list-item-title>
                                                    <v-list-item-subtitle>{{ (file.size_bytes / 1024).toFixed(1) }} KB</v-list-item-subtitle>
                                                    <template #append><v-icon icon="mdi-download" size="small" /></template>
                                                </v-list-item>
                                            </v-list>
                                        </v-card>
                                    </v-col>
                                </v-row>
                            </div>
                        </v-tabs-window-item>
                    </v-tabs-window>
                </section>

                <!-- Panel derecho (escritorio, solo con el historial) -->
                <aside v-if="hayPanel" class="exp__lado" @mouseenter="encima = true" @mouseleave="encima = false">
                    <div class="exp__lado-dentro">
                        <LecturaEvento
                            v-if="eventoLeido"
                            :key="claveEvento(eventoLeido)"
                            :event="eventoLeido"
                            :patient-id="patient.id"
                            :result-flags="resultFlags"
                            :puede-resumir-ia="canSummarizeResult"
                            @cerrar="cerrarLectura"
                            @abrir-completa="abrirCompleta"
                            @ia-resumen="openLabSummary"
                            @ver-biosenal="abrirBiosenalDeLectura"
                            @ver-pestana="verPestana"
                        />
                        <ResumenClinico
                            v-else
                            v-model:modo="modo"
                            v-model:fijado="fijado"
                            :summary="clinicalSummary"
                            :con-reloj="conReloj"
                            :resta="resta"
                            @antecedentes="verAntecedentes"
                        />
                    </div>
                </aside>
            </div>
        </div>

        <!-- Teléfono: el panel derecho es una hoja que se abre encima -->
        <v-bottom-sheet v-if="!mdAndUp" v-model="hojaAbierta" scrollable>
            <v-card rounded="t-xl" class="exp__hoja">
                <v-card-text class="pa-4">
                    <LecturaEvento
                        v-if="eventoLeido"
                        :key="claveEvento(eventoLeido)"
                        :event="eventoLeido"
                        :patient-id="patient.id"
                        :result-flags="resultFlags"
                        :puede-resumir-ia="canSummarizeResult"
                        en-hoja
                        @cerrar="cerrarLectura"
                        @abrir-completa="abrirCompleta"
                        @ia-resumen="openLabSummary"
                        @ver-biosenal="abrirBiosenalDeLectura"
                        @ver-pestana="verPestana"
                    />
                    <ResumenClinico v-else :summary="clinicalSummary" en-hoja @antecedentes="verAntecedentes" @cerrar="hojaAbierta = false" />
                </v-card-text>
            </v-card>
        </v-bottom-sheet>

        <!-- Agregar al expediente -->
        <AgregarAlExpediente v-model="agregarOpen" :opciones="opcionesAgregar" @elegir="elegirAgregar" />

        <!-- Estudio de imagen (se queda montado: una carga larga sigue aunque se cierre la ventana) -->
        <v-dialog v-model="imagenDialog" max-width="640" eager scrollable>
            <v-card rounded="xl">
                <v-card-title class="d-flex align-center pa-4">
                    <span>Estudio de imagen</span>
                    <v-spacer />
                    <v-btn icon="mdi-close" variant="text" size="small" aria-label="Cerrar" @click="imagenDialog = false" />
                </v-card-title>
                <v-card-text class="pt-0">
                    <p v-if="imagenSubiendo" class="text-caption text-medium-emphasis mb-3">Puedes cerrar esta ventana: la carga sigue y te avisamos al terminar.</p>
                    <SubirEstudioImagen
                        :patient-id="patient.id"
                        :consultation-options="consultationOptions"
                        :archivo-inicial="imagenInicial.archivo"
                        :liga-inicial="imagenInicial.liga"
                        sin-marco
                        @subiendo="imagenSubiendo = $event"
                        @subido="alSubirImagen"
                        @importado="alImportarLiga"
                    />
                </v-card-text>
            </v-card>
        </v-dialog>

        <!-- Registro de bioseñales (también se queda montado) -->
        <v-dialog v-model="biosDialog" max-width="720" eager scrollable>
            <v-card rounded="xl">
                <v-card-title class="d-flex align-center pa-4">
                    <span>Registro de bioseñales</span>
                    <v-spacer />
                    <v-btn icon="mdi-close" variant="text" size="small" aria-label="Cerrar" @click="biosDialog = false" />
                </v-card-title>
                <v-card-text class="pt-0">
                    <p v-if="biosSubiendo" class="text-caption text-medium-emphasis mb-3">Puedes cerrar esta ventana: la carga sigue y te avisamos al terminar.</p>
                    <SubirBiosenales
                        :patient-id="patient.id"
                        :consultation-options="consultationOptions"
                        :archivo-inicial="biosInicial"
                        sin-marco
                        @subiendo="biosSubiendo = $event"
                        @subido="alSubirBiosenales"
                    />
                </v-card-text>
            </v-card>
        </v-dialog>

        <!-- Foto o video: se guarda en una consulta, con el mismo cargador que usa la consulta -->
        <v-dialog v-model="fotoDialog" max-width="640" scrollable @update:model-value="(v) => { if (!v) cerrarFoto(); }">
            <v-card rounded="xl">
                <v-card-title class="d-flex align-center pa-4">
                    <span>Foto o video</span>
                    <v-spacer />
                    <v-btn icon="mdi-close" variant="text" size="small" aria-label="Cerrar" @click="cerrarFoto" />
                </v-card-title>
                <v-card-text class="pt-0">
                    <v-select
                        v-model="fotoConsulta"
                        :items="consultationOptions"
                        label="Consulta a la que pertenece"
                        variant="outlined"
                        density="compact"
                        prepend-inner-icon="mdi-stethoscope"
                        class="mb-3"
                        hide-details
                    />
                    <PhotoUploaderV2
                        v-if="fotoConsulta"
                        :key="fotoConsulta"
                        :consultation-id="fotoConsulta"
                        :patient-id="patient.id"
                        @image-added="fotoSubida = true"
                    />
                    <p class="text-caption text-medium-emphasis mt-3 mb-0">Los videos se adjuntan con el clip del asistente Residente y llegan a Multimedia.</p>
                </v-card-text>
                <v-card-actions class="justify-end">
                    <v-btn color="primary" variant="flat" class="text-none" @click="cerrarFoto">Listo</v-btn>
                </v-card-actions>
            </v-card>
        </v-dialog>

        <!-- Cuestionario desde «Agregar» -->
        <EnviarCuestionarioDialog
            v-model="cuestionarioDialog"
            :patient-id="patient.id"
            :instruments="questionnaireInstruments"
            @enviado="despuesDeGuardar('cuestionarios', [])"
        />

        <!-- Informe para aseguradora (fuera de la pestaña: también se abre desde «Agregar») -->
        <InsuranceReportDialog
            v-model="generateReportDialog"
            :consultations="patientConsultations"
            :aseguradoras="availableAseguradoras"
            :insurances="patient.insurances || []"
            @generated="onReportGenerated"
        />

        <!-- Ficha de identificación y antecedentes (antes, columna izquierda) -->
        <v-dialog v-model="fichaOpen" max-width="560" scrollable>
            <v-card rounded="xl">
                <v-card-title class="d-flex align-center pa-4">
                    <span>Ficha de identificación</span>
                    <v-spacer />
                    <v-btn icon="mdi-close" variant="text" size="small" aria-label="Cerrar" @click="fichaOpen = false" />
                </v-card-title>
                <v-card-text class="pt-0">
                    <PatientProfileCard :patient="patient" size="full" />
                    <div class="d-flex justify-center ga-2 mb-4">
                        <v-btn variant="tonal" size="small" class="text-none" prepend-icon="mdi-account-edit" @click="fichaOpen = false; patientEditOpen = true">Editar datos</v-btn>
                    </div>
                    <div class="d-flex align-center justify-space-between mb-2">
                        <h3 class="text-subtitle-1 font-weight-bold">Antecedentes</h3>
                        <v-btn variant="text" color="primary" size="small" class="text-none" @click="verAntecedentes">Gestionar</v-btn>
                    </div>
                    <p v-if="!groupedAntecedents.length" class="text-body-2 text-medium-emphasis">No hay antecedentes registrados.</p>
                    <div v-for="g in groupedAntecedents" :key="g.type" class="mb-3">
                        <div class="exp__ant-tipo">{{ g.label }}</div>
                        <div v-for="(item, i) in g.items" :key="i" class="text-body-2 py-1">{{ item.description }}</div>
                    </div>
                </v-card-text>
            </v-card>
        </v-dialog>
        <PatientQuickEditDialog v-model="patientEditOpen" :patient="patient" />
        <PatientMergeDialog v-if="permissions.can_merge" v-model="mergeOpen" :patient="patient" />

        <!-- Nuevo resultado -->
        <v-dialog v-model="uploadResultDialogOpen" max-width="672">
            <v-card>
                <v-card-title>Nuevo resultado para {{ patient.first_name }} {{ patient.paternal_last_name }}</v-card-title>
                <v-card-text>
                    <div class="d-flex flex-column ga-4">
                        <v-text-field
                            v-model="resultForm.title"
                            label="Nombre del estudio *"
                            variant="outlined"
                            density="compact"
                            hide-details="auto"
                            placeholder="Ej.: Biometría hemática, Radiografía de tórax"
                            :error-messages="resultForm.errors.title"
                        />
                        <v-text-field
                            v-model="resultForm.observed_at"
                            label="Fecha del estudio *"
                            type="date"
                            variant="outlined"
                            density="compact"
                            hide-details="auto"
                            :error-messages="resultForm.errors.observed_at"
                        />
                        <v-autocomplete
                            v-model="resultForm.consultation_id"
                            :items="consultationOptions"
                            label="Consulta relacionada (opcional)"
                            variant="outlined"
                            density="compact"
                            hide-details
                            clearable
                            prepend-inner-icon="mdi-stethoscope"
                            no-data-text="No hay consultas registradas"
                        />
                        <v-textarea
                            v-model="resultForm.result_text"
                            label="Notas / observaciones"
                            rows="3"
                            variant="outlined"
                            density="compact"
                            hide-details="auto"
                            placeholder="Observaciones adicionales sobre el resultado…"
                            :error-messages="resultForm.errors.result_text"
                        />
                        <div>
                            <v-text-field
                                v-model="resultForm.link"
                                label="Enlace / URL (opcional)"
                                variant="outlined"
                                density="compact"
                                hide-details="auto"
                                placeholder="https://laboratorio.com/resultados/..."
                                :error-messages="resultForm.errors.link"
                            />
                            <div class="text-caption text-medium-emphasis mt-1">Si el resultado está disponible en línea (ej. WeTransfer, portal de paciente, visor DICOM).</div>
                        </div>
                        <div>
                            <v-file-input
                                label="Archivo (PDF, JPG, PNG)"
                                accept=".pdf,.jpg,.jpeg,.png"
                                variant="outlined"
                                density="compact"
                                hide-details="auto"
                                prepend-icon="mdi-paperclip"
                                :model-value="resultForm.file"
                                :error-messages="resultForm.errors.file"
                                @update:model-value="onResultFileChange"
                            />
                            <div class="text-caption text-medium-emphasis mt-1">Formatos permitidos: PDF, JPG, PNG. Máximo 10MB.</div>
                        </div>
                    </div>
                </v-card-text>
                <v-card-actions class="justify-end">
                    <v-btn variant="text" :disabled="resultForm.processing" @click="uploadResultDialogOpen = false">Cancelar</v-btn>
                    <v-btn color="primary" variant="flat" prepend-icon="mdi-check" :loading="resultForm.processing" :disabled="!resultForm.title || !resultForm.observed_at" @click="submitResult">Guardar resultado</v-btn>
                </v-card-actions>
            </v-card>
        </v-dialog>

        <!-- Resumen con IA de un resultado -->
        <v-dialog v-model="aiSummaryVisible" max-width="672">
            <v-card>
                <v-card-title>Resumen IA · {{ aiSummaryTitle }}</v-card-title>
                <v-card-text>
                    <div v-if="aiSummaryLoading" class="py-8 text-center text-medium-emphasis">
                        <v-progress-circular indeterminate color="primary" class="mb-4" />
                        <p class="text-body-2">Generando resumen con Gemini…</p>
                    </div>
                    <v-alert v-else-if="aiSummaryError" type="error" variant="tonal">{{ aiSummaryError }}</v-alert>
                    <div v-else class="text-body-2" v-html="markdownSeguro(aiSummaryContent)" />
                    <v-divider class="my-3" />
                    <div class="text-caption text-medium-emphasis">
                        Generado con {{ aiSummaryModel }}. Esta interpretación es un apoyo y no reemplaza el juicio del médico tratante.
                    </div>
                </v-card-text>
            </v-card>
        </v-dialog>

        <!-- Compartir un archivo de la biblioteca del médico con el paciente -->
        <v-dialog v-model="shareResourceDialogOpen" max-width="512">
            <v-card>
                <v-card-title>Compartir archivo o plantilla con el paciente</v-card-title>
                <v-card-text>
                    <div class="d-flex flex-column ga-4">
                        <v-alert type="info" variant="tonal" density="compact">
                            Se compartirá con el paciente: <strong>{{ patient.first_name }} {{ patient.paternal_last_name }}</strong>.
                        </v-alert>
                        <v-select
                            v-model="shareResourceId"
                            :items="doctorResources"
                            item-title="name"
                            item-value="id"
                            label="Selecciona un recurso *"
                            variant="outlined"
                            density="compact"
                            hide-details="auto"
                            placeholder="Archivo o plantilla de tu biblioteca"
                            :disabled="doctorResources.length === 0"
                            :hint="doctorResources.length === 0 ? 'No tienes recursos activos. Crea uno en tu biblioteca.' : ''"
                            persistent-hint
                        />
                        <v-textarea
                            v-model="shareResourceForm.custom_notes"
                            label="Notas (opcional)"
                            rows="3"
                            variant="outlined"
                            density="compact"
                            hide-details="auto"
                            placeholder="Notas para el paciente…"
                        />
                        <v-alert v-if="shareResourceForm.hasErrors" type="error" variant="tonal" density="compact">
                            No se pudo compartir. Revisa los campos e intenta de nuevo.
                        </v-alert>
                    </div>
                </v-card-text>
                <v-card-actions>
                    <v-btn variant="text" class="text-none" prepend-icon="mdi-folder-open-outline" @click="router.visit(route('v2.clinical.doctor-resources.index'))">Abrir biblioteca</v-btn>
                    <v-spacer />
                    <v-btn variant="text" :disabled="shareResourceForm.processing" @click="shareResourceDialogOpen = false">Cancelar</v-btn>
                    <v-btn color="primary" variant="flat" prepend-icon="mdi-check" :loading="shareResourceForm.processing" :disabled="!shareResourceId" @click="submitShareResource">Compartir</v-btn>
                </v-card-actions>
            </v-card>
        </v-dialog>

        <!-- Ver el contenido de un recurso compartido -->
        <v-dialog v-model="sharedResourceDialogOpen" max-width="672" @update:model-value="(val) => { if (!val) closeSharedResource(); }">
            <v-card>
                <v-card-title>{{ shareResourceView?.resource?.name || 'Recurso compartido' }}</v-card-title>
                <v-card-text>
                    <div class="d-flex flex-column ga-3">
                        <div class="text-caption text-medium-emphasis">
                            {{ categoryLabels[shareResourceView?.resource?.category] || shareResourceView?.resource?.category || 'Otro' }}
                            <span v-if="shareResourceView?.applied_at"> · {{ formatDate(shareResourceView.applied_at) }}</span>
                        </div>
                        <v-card v-if="shareResourceView?.custom_notes" variant="tonal" rounded="lg" class="pa-3">
                            <div class="text-body-2" style="white-space: pre-wrap;">{{ shareResourceView.custom_notes }}</div>
                        </v-card>
                        <v-card v-if="shareResourceView?.resource?.content" variant="outlined" rounded="lg" class="pa-3">
                            <div class="text-body-2" style="white-space: pre-wrap;">{{ typeof shareResourceView.resource.content === 'string' ? shareResourceView.resource.content : JSON.stringify(shareResourceView.resource.content, null, 2) }}</div>
                        </v-card>
                        <div v-else class="text-body-2 text-medium-emphasis">Este recurso no tiene contenido de texto.</div>
                    </div>
                </v-card-text>
            </v-card>
        </v-dialog>

        <!-- Visor de bioseñales (pantalla completa) -->
        <v-dialog v-model="biosignalViewerOpen" fullscreen transition="dialog-bottom-transition">
            <v-card>
                <v-toolbar color="surface" density="compact" border="b">
                    <v-btn icon aria-label="Cerrar el visor" @click="closeBiosignalViewer"><v-icon>mdi-close</v-icon></v-btn>
                    <v-toolbar-title class="text-subtitle-1">Visor de bioseñales — {{ patient.first_name }} {{ patient.paternal_last_name }}</v-toolbar-title>
                </v-toolbar>
                <v-card-text class="pa-3 pa-sm-4">
                    <BiosignalViewer v-if="biosignalViewerData" :study-data="biosignalViewerData" @close="closeBiosignalViewer" />
                </v-card-text>
            </v-card>
        </v-dialog>

        <!-- Video evidencia (bioseñales; la subida sigue marcada «Próximamente») -->
        <v-dialog v-model="videoEvidenciaDialogOpen" max-width="540" persistent>
            <v-card rounded="lg">
                <v-card-title class="d-flex align-center ga-2">
                    <v-icon>mdi-video-outline</v-icon>
                    <span>Video evidencia</span>
                    <span v-if="videoEvidenciaStudy" class="text-body-2 text-medium-emphasis ml-1">
                        — {{ videoEvidenciaStudy.original_filename || videoEvidenciaStudy.study_type?.toUpperCase() || 'Estudio' }}
                    </span>
                    <v-spacer />
                    <v-btn icon="mdi-close" variant="text" size="small" aria-label="Cerrar" @click="closeVideoEvidencia" />
                </v-card-title>
                <v-divider />
                <v-card-text class="pa-4">
                    <v-file-input v-model="videoEvidenciaFile" accept="video/mp4,video/quicktime,video/webm" label="Seleccionar video" prepend-icon="mdi-video-plus-outline" variant="outlined" show-size clearable />
                    <v-alert type="info" variant="tonal" density="compact" class="mt-2" icon="mdi-information-outline">
                        Adjunte el video de evidencia del estudio (MP4, MOV, WebM, máx 500MB).
                    </v-alert>
                </v-card-text>
                <v-divider />
                <v-card-actions class="pa-4">
                    <v-spacer />
                    <v-btn variant="text" @click="closeVideoEvidencia">Cancelar</v-btn>
                    <v-tooltip text="Próximamente" location="top">
                        <template #activator="{ props: tooltipProps }">
                            <div v-bind="tooltipProps">
                                <v-btn color="primary" variant="elevated" prepend-icon="mdi-upload" disabled>Subir</v-btn>
                            </div>
                        </template>
                    </v-tooltip>
                </v-card-actions>
            </v-card>
        </v-dialog>

        <!-- Visor de imágenes de Resultados -->
        <v-dialog v-model="resultLightboxOpen" max-width="900" content-class="result-lightbox-dialog">
            <v-card color="black" rounded="xl" class="overflow-hidden">
                <v-card-text class="pa-0 d-flex flex-column align-center justify-center" style="min-height: 500px; position: relative;">
                    <v-btn icon="mdi-close" variant="flat" color="white" size="small" aria-label="Cerrar" style="position: absolute; right: 8px; top: 8px; z-index: 1; opacity: 0.8;" @click="resultLightboxOpen = false" />
                    <div v-if="resultLightboxFailed" class="text-center text-white pa-8" style="min-height: 400px; display: flex; flex-direction: column; align-items: center; justify-content: center;">
                        <v-icon size="80" color="grey-lighten-1">mdi-image-off-outline</v-icon>
                        <p class="text-h6 mt-4">Imagen no disponible</p>
                        <p class="text-body-2 text-medium-emphasis">El archivo no se encuentra en el almacenamiento legacy v1.</p>
                    </div>
                    <img
                        v-else-if="resultLightboxItem"
                        :src="resultLightboxItem.src"
                        :alt="resultLightboxItem.title"
                        style="max-height: 70vh; max-width: 100%; object-fit: contain;"
                        @error="resultLightboxFailed = true"
                    >
                    <div v-if="resultLightboxItem && !resultLightboxFailed" class="text-center pa-4">
                        <p class="text-body-1 text-white">{{ resultLightboxItem.title }}</p>
                    </div>
                </v-card-text>
            </v-card>
        </v-dialog>

        <!-- Aviso breve: «Se abrió la pestaña…» -->
        <v-snackbar v-model="avisoVisible" :timeout="3600" location="bottom" rounded="pill" class="exp__aviso">
            {{ avisoTexto }}
        </v-snackbar>
    </LayoutV2>
</template>

<style scoped>
/* Ancho (29-nov-2026, decisión de producto): el expediente llena el área de trabajo hasta el ancho común de las vistas, en vez de
   quedarse en 1180 px con franjas vacías. El resumen clínico (--exp-lado) crece con la pantalla y gana más cuando el
   menú lateral está contraído (.exclie-vista--riel, LayoutV2.vue), para que los diagnósticos no se partan de más. */
.exp { max-width: var(--exclie-ancho-vista, 1760px); margin: 0 auto; --linea: rgb(var(--v-theme-outline-variant)); --exp-lado: 340px; }
@media (min-width: 1360px) { .exp { --exp-lado: 380px; } }
@media (min-width: 1680px) { .exp { --exp-lado: 440px; } }
.exp__volver { display: inline-block; color: rgba(var(--v-theme-on-surface), 0.66); font-size: 14px; padding: 4px 10px 4px 0; margin-bottom: 8px; text-decoration: none; }
.exp__volver:hover { color: rgb(var(--v-theme-on-surface)); }
.exp :deep(.v-btn), .exp :deep(.v-tab) { letter-spacing: 0; }
.exp__pestanas { display: flex; flex-wrap: wrap; align-items: center; gap: 8px 12px; border-bottom: 1px solid var(--linea); margin-bottom: 20px; }
.exp__tabs { flex: 1; min-width: 0; }
.exp__tab { letter-spacing: 0; }
.exp__n { margin-left: 6px; color: rgba(var(--v-theme-on-surface), 0.45); font-weight: 400; }
.exp__n--falla { color: rgb(var(--v-theme-error)); }
.exp__tab--nueva { animation: exp-desbloqueo 900ms cubic-bezier(0.2, 0.7, 0.2, 1); }
@keyframes exp-desbloqueo {
    0% { opacity: 0; transform: translateY(8px) scale(0.9); background: rgb(var(--v-theme-primary-container)); }
    55% { opacity: 1; transform: translateY(-2px) scale(1.04); background: rgb(var(--v-theme-primary-container)); }
    100% { transform: none; background: transparent; }
}
.exp__pastilla { flex: none; animation: exp-entra 300ms cubic-bezier(0.2, 0.7, 0.2, 1); }
@keyframes exp-entra { from { opacity: 0; transform: translateY(6px); } to { opacity: 1; transform: none; } }

.exp__cuerpo { display: grid; grid-template-columns: minmax(0, 1fr); gap: 0; align-items: start; }
.exp__cuerpo--panel { grid-template-columns: minmax(0, 1fr) var(--exp-lado); gap: 28px; transition: grid-template-columns 420ms cubic-bezier(0.2, 0.7, 0.2, 1), gap 420ms; }
.exp__cuerpo--panel.exp__cuerpo--plegado { grid-template-columns: minmax(0, 1fr) 0px; gap: 0; }
.exp__principal { min-width: 0; }
.exp__lado { position: sticky; top: var(--exp-pegado, 16px); min-width: 0; overflow: hidden; transition: opacity 300ms, transform 420ms cubic-bezier(0.2, 0.7, 0.2, 1); }
.exp__lado-dentro { width: var(--exp-lado); }
.exp__cuerpo--plegado .exp__lado { opacity: 0; transform: translateX(24px); pointer-events: none; }
.exp__rejilla { display: grid; gap: 12px; grid-template-columns: repeat(auto-fill, minmax(280px, 1fr)); }
.exp__radiologia { position: relative; }
.exp__ant-tipo { font-size: 12px; letter-spacing: 0.06em; text-transform: uppercase; color: rgba(var(--v-theme-on-surface), 0.5); font-weight: 600; }
.exp__hoja { max-height: 85vh; }
.cursor-pointer { cursor: pointer; }
.num { font-variant-numeric: tabular-nums; }

/* Teléfono: las pestañas ocupan todo el renglón y la pastilla baja al siguiente. */
@media (max-width: 959px) {
    .exp__tabs { flex-basis: 100%; }
    .exp__pastilla { margin: 0 0 8px auto; }
}
@media (prefers-reduced-motion: reduce) {
    .exp__tab--nueva, .exp__pastilla { animation: none; }
    .exp__cuerpo--panel, .exp__lado { transition: none; }
}
</style>

<style>
/* Menú lateral contraído (clase del contenedor en LayoutV2.vue): el resumen clínico gana parte del ancho liberado.
   Va sin scoped porque la clase está fuera de este componente; .exp solo existe en el expediente. */
@media (min-width: 1280px) { .exclie-vista.exclie-vista--riel .exp { --exp-lado: 400px; } }
@media (min-width: 1680px) { .exclie-vista.exclie-vista--riel .exp { --exp-lado: 480px; } }
</style>
