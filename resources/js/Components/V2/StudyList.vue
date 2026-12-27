<script setup>
import { ref, onMounted } from 'vue';
import axios from 'axios';
import { useLocale } from '@/composables/useLocale';

const { tr } = useLocale();

const props = defineProps({
    patient: { type: Object, required: true },
});

const emit = defineEmits(['view-study', 'generate-report']);

const studies = ref([]);
const loading = ref(false);
const error = ref(null);
const pendingUploads = ref([]);

const modalityConfig = {
    'CT': { color: 'blue', label: 'CT' },
    'MR': { color: 'purple', label: 'MRI' },
    'XR': { color: 'orange', label: tr('X-Ray') },
    'CR': { color: 'orange', label: tr('X-Ray') },
    'DX': { color: 'orange', label: tr('X-Ray') },
    'US': { color: 'green', label: tr('Ultrasound') },
    'NM': { color: 'teal', label: tr('Nuclear Med') },
    'PT': { color: 'red', label: 'PET' },
    'MG': { color: 'pink', label: tr('Mammography') },
    'OT': { color: 'grey', label: tr('Otro') },
};

const uploadStatusConfig = {
    initiated:        { color: 'grey',    label: tr('Iniciado') },
    uploading:        { color: 'info',    label: tr('Subiendo') },
    processing:       { color: 'info',    label: tr('Procesando') },
    completed:        { color: 'success', label: tr('Completado') },
    partial_no_pacs:  { color: 'warning', label: tr('Visor local OK, sin PACS') },
    partial_no_gcs:   { color: 'error',   label: tr('Solo local — reintentar') },
    failed:           { color: 'error',   label: tr('Falló') },
};

function getUploadStatusConfig(status) {
    return uploadStatusConfig[status] || { color: 'grey', label: status };
}

const headers = [
    { title: tr('Fecha'), key: 'study_date', width: '120px' },
    { title: tr('Modalidad'), key: 'modalities', width: '140px', sortable: false },
    { title: tr('Descripción'), key: 'description' },
    { title: tr('Imágenes'), key: 'number_of_instances', width: '100px' },
    { title: tr('Acciones'), key: 'actions', width: '200px', sortable: false },
];

async function loadStudies() {
    loading.value = true;
    error.value = null;

    try {
        const response = await axios.get(route('clinical.patients.pacs.studies', props.patient.id));
        if (response.data.success) {
            studies.value = response.data.studies;
            pendingUploads.value = Array.isArray(response.data.pending_uploads) ? response.data.pending_uploads : [];
        } else {
            error.value = response.data.error || tr('Error al cargar estudios');
        }
    } catch (err) {
        error.value = err.response?.data?.error || tr('Error de conexi\u00f3n');
    } finally {
        loading.value = false;
    }
}

function viewStudy(study) {
    emit('view-study', study);
}

function generateReport(study) {
    emit('generate-report', study);
}

function getModalityConfig(mod) {
    return modalityConfig[mod] || { color: 'grey', label: mod };
}

function formatDate(dateString) {
    if (!dateString) return tr('Sin fecha');
    const date = new Date(dateString);
    return date.toLocaleDateString('es-MX', { year: 'numeric', month: 'short', day: 'numeric' });
}

function formatBytes(bytes) {
    if (!bytes || bytes <= 0) return '0 B';
    const sizes = ['B', 'KB', 'MB', 'GB', 'TB'];
    const i = Math.min(Math.floor(Math.log(bytes) / Math.log(1024)), sizes.length - 1);
    const value = bytes / (1024 ** i);
    return `${value.toFixed(i >= 3 ? 2 : 1)} ${sizes[i]}`;
}

onMounted(() => loadStudies());
</script>

<template>
    <div class="d-flex flex-column ga-4">
        <!-- Header -->
        <div class="d-flex align-center justify-space-between">
            <div class="d-flex align-center ga-2">
                <v-icon color="indigo">mdi-radiology-box-outline</v-icon>
                <span class="text-subtitle-1 font-weight-bold">Estudios de Imagen</span>
                <v-chip v-if="studies.length > 0" color="info" size="small" variant="tonal">{{ studies.length }}</v-chip>
            </div>
            <v-btn icon="mdi-refresh" variant="text" size="small" :loading="loading" @click="loadStudies" />
        </div>

        <!-- Pending Uploads -->
        <v-alert v-if="pendingUploads.length > 0" type="warning" variant="tonal" density="compact" rounded="lg">
            <template #title>Procesamiento en curso</template>
            <div v-for="upload in pendingUploads" :key="upload.upload_uuid" class="d-flex align-center ga-2 text-caption mb-1">
                <span class="text-truncate" style="max-width: 280px;">{{ upload.original_name || upload.upload_uuid }}</span>
                <v-chip
                    :color="getUploadStatusConfig(upload.status).color"
                    size="x-small"
                    variant="flat"
                >{{ getUploadStatusConfig(upload.status).label }}</v-chip>
                <span v-if="upload.error_message" class="text-error">{{ upload.error_message }}</span>
            </div>
        </v-alert>

        <!-- Error -->
        <v-alert v-if="error" type="error" variant="tonal" density="compact" rounded="lg">
            {{ error }}
        </v-alert>

        <!-- Studies Table -->
        <v-data-table
            :items="studies"
            :headers="headers"
            :loading="loading"
            density="comfortable"
            hover
        >
            <template #item.study_date="{ item }">
                <div class="d-flex align-center ga-2">
                    <v-icon size="small" color="grey">mdi-calendar</v-icon>
                    <span class="text-body-2">{{ formatDate(item.study_date) }}</span>
                </div>
            </template>

            <template #item.modalities="{ item }">
                <div class="d-flex ga-1 flex-wrap">
                    <v-chip
                        v-for="mod in item.modalities"
                        :key="mod"
                        :color="getModalityConfig(mod).color"
                        size="x-small"
                        variant="flat"
                    >{{ getModalityConfig(mod).label }}</v-chip>
                </div>
            </template>

            <template #item.number_of_instances="{ item }">
                <div class="text-body-2">
                    <div>{{ item.number_of_instances }} img</div>
                    <div class="text-caption text-medium-emphasis">{{ formatBytes(item.size_bytes) }}</div>
                </div>
            </template>

            <template #item.description="{ item }">
                <div style="max-width: 300px;">
                    <span class="text-body-2 text-truncate d-block" :title="item.description">
                        {{ item.description }}
                    </span>
                    <a
                        v-if="item.pacs_url"
                        :href="item.pacs_url"
                        target="_blank"
                        rel="noopener noreferrer"
                        class="text-caption text-info text-truncate d-block"
                        style="max-width: 300px;"
                        :title="item.pacs_host || 'PACS externo'"
                        @click.stop
                    >{{ item.pacs_host || 'PACS externo' }}</a>
                </div>
            </template>

            <template #item.actions="{ item }">
                <div class="d-flex ga-1">
                    <v-btn
                        v-if="item.pacs_url"
                        variant="flat"
                        color="indigo"
                        size="small"
                        prepend-icon="mdi-open-in-new"
                        :href="item.pacs_url"
                        target="_blank"
                        rel="noopener noreferrer"
                    >Abrir enlace</v-btn>
                    <v-btn
                        v-else
                        variant="outlined"
                        color="primary"
                        size="small"
                        prepend-icon="mdi-eye"
                        @click="viewStudy(item)"
                    >Ver</v-btn>
                    <v-btn
                        v-if="!item.pacs_url"
                        variant="tonal"
                        color="purple"
                        size="small"
                        prepend-icon="mdi-auto-fix"
                        @click="generateReport(item)"
                    >IA</v-btn>
                </div>
            </template>

            <template #no-data>
                <div v-if="!loading" class="text-center py-8">
                    <v-icon size="48" color="grey-lighten-1" class="mb-3">mdi-image-multiple-outline</v-icon>
                    <p class="text-body-2 text-medium-emphasis">No hay estudios de imagen disponibles</p>
                    <p class="text-caption text-medium-emphasis mt-1">Los estudios DICOM del paciente aparecer&aacute;n aqu&iacute;</p>
                </div>
            </template>
        </v-data-table>
    </div>
</template>
